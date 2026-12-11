<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Search;

use OCA\ERechnung\AppInfo\Application;
use OCA\ERechnung\Db\Ablage;
use OCA\ERechnung\Db\Beleg;
use OCA\ERechnung\Db\BelegMapper;
use OCA\ERechnung\Service\Rechte;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * Suche nach Belegen (Lieferant, Nummer) – nur in Ablagen, in denen der Nutzer eine Rolle hat.
 *
 * @psalm-api
 */
class BelegSuche implements IProvider {
	public function __construct(
		private BelegMapper $belege,
		private Rechte $rechte,
		private IL10N $l,
		private IURLGenerator $url,
		private IDateTimeFormatter $datumFormat,
	) {
	}

	/** Rechnungsdatum „JJJJ-MM-TT“ in der Schreibweise des Nutzers; Unlesbares bleibt, wie es ist. */
	private function datum(?string $tag): string {
		if ($tag === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $tag, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return $tag ?? '';
		}
		return $this->datumFormat->formatDate(gmmktime(12, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]), 'medium', new \DateTimeZone('UTC'));
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l->t('E-invoices');
	}

	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 40;
	}

	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim($query->getTerm());
		$ablagen = array_values(array_filter(array_map(static fn (Ablage $a): int => $a->getId(), $this->rechte->ablagenFuer($user->getUID())), static fn (int $id): bool => $id > 0));
		// Admins ohne Rolle: nur über die App, nicht über die globale Suche
		$ablagen = array_values(array_intersect($ablagen, array_keys($this->rechte->rollen($user->getUID()))));
		if ($term === '' || mb_strlen($term) < 2 || $ablagen === []) {
			return SearchResult::complete($this->getName(), []);
		}
		$treffer = $this->belege->liste($ablagen, ['suche' => mb_substr($term, 0, 100)], max(1, min(20, $query->getLimit())));
		$icon = $this->url->imagePath(Application::APP_ID, 'app-dark.svg');
		return SearchResult::complete($this->getName(), array_map(fn (Beleg $b): SearchResultEntry => new SearchResultEntry(
			'',
			trim(($b->getLieferantName() ?? '') . ' ' . ($b->getRechnungsnr() ?? '')),
			trim($this->datum($b->getRechnungsdatum()) . ' · ' . (Beleg::geld($b->getBrutto()) ?? '') . ' ' . ($b->getWaehrung() ?? '')),
			$this->url->linkToRouteAbsolute('erechnung.page.index') . '#/beleg/' . $b->getId(),
			$icon,
		), $treffer));
	}
}
