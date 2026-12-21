<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\AppInfo;

use OCA\ERechnung\Diagnose\AppDiagnose;
use OCA\ERechnung\Event\BelegGeaendert;
use OCA\ERechnung\Listener\BelegListener;
use OCA\ERechnung\Listener\EingangListener;
use OCA\ERechnung\Listener\MetadatenListener;
use OCA\ERechnung\Listener\NutzerGeloescht;
use OCA\ERechnung\Listener\SkripteLaden;
use OCA\ERechnung\Listener\SperreListener;
use OCA\ERechnung\Lizenz\DiagnoseQuelle;
use OCA\ERechnung\Lizenz\FunktionenQuelle;
use OCA\ERechnung\Lizenz\HinweisQuelle;
use OCA\ERechnung\Lizenz\InhaltQuelle;
use OCA\ERechnung\Lizenz\Notifier;
use OCA\ERechnung\Lizenz\PlusMiddleware;
use OCA\ERechnung\Notification\Notifier as EingangNotifier;
use OCA\ERechnung\Plus\Funktionen;
use OCA\ERechnung\Plus\GepflegteInhalte;
use OCA\ERechnung\Plus\Hinweise;
use OCA\ERechnung\Search\BelegSuche;
use OCA\ERechnung\SetupChecks\BesitzerCheck;
use OCA\ERechnung\SetupChecks\CronCheck;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\BeforeFileSystemSetupEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\FilesMetadata\Event\MetadataBackgroundEvent;
use OCP\FilesMetadata\Event\MetadataLiveEvent;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/** @psalm-api */
class Application extends App implements IBootstrap {
	public const APP_ID = 'erechnung';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		// Lizenzpaket (lib/Lizenz, erzeugt aus pakete/lizenz): Plus-Funktionen der App und Benachrichtigungen
		$context->registerServiceAlias(FunktionenQuelle::class, Funktionen::class);
		$context->registerServiceAlias(HinweisQuelle::class, Hinweise::class);
		$context->registerServiceAlias(DiagnoseQuelle::class, AppDiagnose::class);
		// gepflegte Codelisten und Regelstand vom Lizenzserver (SCHNITTSTELLE 3.15)
		$context->registerServiceAlias(InhaltQuelle::class, GepflegteInhalte::class);
		$context->registerNotifierService(Notifier::class);
		// #[Plus(…)] an Controller-Methoden serverseitig durchsetzen (403 plus_noetig)
		$context->registerMiddleware(PlusMiddleware::class);

		// Gratis: Erkennung in Dateien (Metadaten) und Ansicht in der Dateien-App
		$context->registerEventListener(MetadataLiveEvent::class, MetadatenListener::class);
		$context->registerEventListener(MetadataBackgroundEvent::class, MetadatenListener::class);
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, SkripteLaden::class);

		// Plus: Eingang, Sperre, Benachrichtigungen
		$context->registerEventListener(NodeCreatedEvent::class, EingangListener::class);
		$context->registerEventListener(NodeWrittenEvent::class, EingangListener::class);
		$context->registerEventListener(BeforeFileSystemSetupEvent::class, SperreListener::class);
		$context->registerEventListener(BeforeNodeDeletedEvent::class, SperreListener::class);
		$context->registerEventListener(BeforeNodeRenamedEvent::class, SperreListener::class);
		$context->registerEventListener(BelegGeaendert::class, BelegListener::class);
		$context->registerEventListener(UserDeletedEvent::class, NutzerGeloescht::class);
		$context->registerEventListener(GroupDeletedEvent::class, NutzerGeloescht::class);
		$context->registerNotifierService(EingangNotifier::class);
		$context->registerSearchProvider(BelegSuche::class);
		$context->registerSetupCheck(CronCheck::class);
		$context->registerSetupCheck(BesitzerCheck::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
