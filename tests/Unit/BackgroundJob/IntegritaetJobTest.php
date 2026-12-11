<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\BackgroundJob;

use OCA\ERechnung\BackgroundJob\IntegritaetJob;
use OCA\ERechnung\BackgroundJob\VerlaufAnkerJob;
use OCA\ERechnung\Notification\Melder;
use OCA\ERechnung\Service\VerlaufAnker;
use OCA\ERechnung\Sperre\SperreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Sicherheit-4 Nr. 100a / Sicherheit-5 Nr. 114b: Sperrprüfung und Aufheben des Kettenendes laufen in getrennten Jobs.
 * Stirbt die Sperrprüfung immer am selben Stück, wird das Kettenende trotzdem aufgehoben, und nach dem dritten
 * Versuch erfahren es die Admins. Runden gelten erst nach Erfolg als erledigt.
 */
class IntegritaetJobTest extends TestCase {
	/** @var array<string, int> */
	private array $werte = [];
	/** @var array<string, string> */
	private array $texte = [];
	private int $sperrLaeufe = 0;
	private bool $sperreStirbt = false;
	/** @var (\Closure(int): void)|null */
	private ?\Closure $sperrStand = null;
	/** @var list<array{string, array<string, mixed>}> */
	private array $meldungen = [];
	/** @var list<string> */
	private array $entfernt = [];

	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(fn (string $app, string $k, int $d = 0): int => $this->werte[$k] ?? $d);
		$config->method('setValueInt')->willReturnCallback(function (string $app, string $k, int $v): bool {
			$this->werte[$k] = $v;
			return true;
		});
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $k, string $d = ''): string => $this->texte[$k] ?? $d);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $k, string $v): bool {
			$this->texte[$k] = $v;
			return true;
		});
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $k): void {
			unset($this->werte[$k], $this->texte[$k]);
		});
		return $config;
	}

	private function zeit(): ITimeFactory {
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(2_000_000_000);
		return $zeit;
	}

	private function melder(): Melder {
		$melder = $this->createMock(Melder::class);
		$melder->method('anAdmins')->willReturnCallback(function (string $b, array $d): void {
			$this->meldungen[] = [$b, $d];
		});
		$melder->method('entferne')->willReturnCallback(function (string $typ, string $id, ?string $b = null): void {
			$this->entfernt[] = (string)$b;
		});
		return $melder;
	}

	private function sperrJob(): IntegritaetJob {
		$sperre = $this->createMock(SperreService::class);
		$sperre->method('integritaet')->willReturnCallback(function (int $nach): array {
			$this->sperrLaeufe++;
			if ($this->sperrStand !== null) {
				($this->sperrStand)($nach);
			}
			if ($this->sperreStirbt) {
				throw new \RuntimeException('Speicher erschöpft');
			}
			return ['geprueft' => 0, 'abweichend' => 0, 'letzte_id' => $nach];
		});
		return new IntegritaetJob($this->zeit(), $sperre, $this->config(), $this->melder(), new NullLogger());
	}

	private function ankerJob(VerlaufAnker $anker): VerlaufAnkerJob {
		return new VerlaufAnkerJob($this->zeit(), $anker, $this->config(), $this->melder(), new NullLogger());
	}

	private static function lauf(TimedJob $j): bool {
		try {
			(new \ReflectionMethod($j, 'run'))->invoke($j, null);
			return true;
		} catch (\RuntimeException) {
			return false;
		}
	}

	/** Sicherheit-5 Nr. 114b, Angriff: eine Datei, an der die Sperrprüfung jedes Mal stirbt. */
	public function testHaengendeSperrpruefungHaeltAnkerNichtAufUndWirdGemeldet(): void {
		$this->sperreStirbt = true;
		$sperr = $this->sperrJob();
		$anker = $this->createMock(VerlaufAnker::class);
		$anker->expects(self::once())->method('alle')->willReturn(0);
		$ankerJob = $this->ankerJob($anker);
		self::assertFalse(self::lauf($sperr));
		self::assertTrue(self::lauf($ankerJob), 'Kettenende trotzdem aufgehoben');
		self::assertFalse(self::lauf($sperr));
		self::assertSame([], $this->meldungen, 'zwei Fehlversuche: noch keine Meldung');
		self::assertFalse(self::lauf($sperr));
		self::assertSame([['integritaet_haengt', ['stand' => 0, 'versuche' => 2]]], $this->meldungen);
		self::assertFalse(self::lauf($sperr));
		self::assertCount(1, $this->meldungen, 'nur einmal je Stück');
		self::assertArrayNotHasKey('integritaet_runde', $this->werte, 'Runde nicht erledigt');
		$this->sperreStirbt = false;
		self::assertTrue(self::lauf($sperr));
		self::assertSame(0, $this->werte['integritaet_versuche']);
		self::assertSame(['integritaet_haengt'], $this->entfernt, 'Meldung nach Erfolg weg');
		self::assertSame(2_000_000_000, $this->werte['integritaet_runde']);
	}

	public function testSperrRundeNurEinmalJeWoche(): void {
		$j = $this->sperrJob();
		self::lauf($j);
		self::lauf($j);
		self::assertSame(1, $this->sperrLaeufe, 'zweiter Lauf in derselben Woche prüft nichts');
	}

	/**
	 * Sicherheit-6 Nr. 146: Während die App aus war, griffen keine Sperren. Nach dem Wiedereinschalten (neuer Job, neue
	 * ID) läuft sofort eine volle Runde, auch mitten in der Woche und von vorn.
	 */
	public function testNachWiedereinschaltenSofortVolleRunde(): void {
		$j = $this->sperrJob();
		$j->setId('41');
		self::lauf($j);
		self::lauf($j);
		self::assertSame(1, $this->sperrLaeufe);
		$this->werte['integritaet_stand'] = 500;
		$neu = $this->sperrJob();
		$neu->setId('42');
		$stand = -1;
		$this->sperrStand = static function (int $nach) use (&$stand): void {
			$stand = $nach;
		};
		self::lauf($neu);
		self::assertSame(2, $this->sperrLaeufe, 'neue Runde trotz gleicher Woche');
		self::assertSame(0, $stand, 'von vorn');
		self::lauf($neu);
		self::assertSame(2, $this->sperrLaeufe, 'danach wieder wöchentlich');
	}

	public function testAbsturzBeimAnkerSetztKeineRundeUndWirdGemeldet(): void {
		$anker = $this->createMock(VerlaufAnker::class);
		$anker->method('alle')->willThrowException(new \RuntimeException('Speicher'));
		$j = $this->ankerJob($anker);
		self::assertFalse(self::lauf($j));
		self::assertArrayNotHasKey('verlauf_anker_runde', $this->werte, 'Runde nicht als erledigt gesetzt');
		self::lauf($j);
		self::assertSame([], $this->meldungen);
		self::lauf($j);
		self::assertSame([['verlauf_anker_fehler', ['versuche' => 2]]], $this->meldungen);
	}

	public function testAnkerRundeNachErfolg(): void {
		$anker = $this->createMock(VerlaufAnker::class);
		$anker->expects(self::once())->method('alle')->willReturn(0);
		$j = $this->ankerJob($anker);
		self::lauf($j);
		self::lauf($j);
		self::assertSame(2_000_000_000, $this->werte['verlauf_anker_runde']);
		self::assertSame(0, $this->werte['verlauf_anker_versuche']);
	}
}
