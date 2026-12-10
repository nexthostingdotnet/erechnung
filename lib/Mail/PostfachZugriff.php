<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Mail;

/**
 * Angemeldeter Zugriff auf ein Postfach (eigener IMAP-Client: ImapZugriff). Mails werden nie gelöscht:
 * nach dem Abruf nur verschoben (MOVE) oder als gelesen + Schlagwort $ERechnung markiert.
 * Alle Methoden werfen MailFehler.
 */
interface PostfachZugriff {
	/** Schlagwort, das abgerufene Mails bekommen. */
	public const SCHLAGWORT = '$ERechnung';

	/** @return list<string> auswählbare Ordner (UTF-8) */
	public function ordnerListe(): array;

	/** Ordner zum Abruf öffnen (SELECT); Rückgabe UIDVALIDITY. Ordner fehlt → MailFehler('ordner_fehlt'). */
	public function waehle(string $ordner): int;

	/** @return list<int> UIDs ab $ab (einschließlich), aufsteigend */
	public function uidsAb(int $ab): array;

	/**
	 * @param list<int> $uids
	 * @return array<int, int> UID => Größe in Bytes (verschwundene Mails fehlen)
	 */
	public function groessen(array $uids): array;

	/** Nur die Kopfzeilen Message-ID, From, Subject, Date (für Mails über der Größenbremse). */
	public function kopf(int $uid): string;

	/** Ganze Mail ohne \Seen zu setzen (BODY.PEEK[]); null, wenn größer als $max oder nicht mehr da. */
	public function holen(int $uid, int $max): ?string;

	public function kannVerschieben(): bool;

	/** UID MOVE in den Zielordner; Ziel fehlt → MailFehler('ordner_fehlt'). */
	public function verschieben(int $uid, string $ziel): void;

	/** \Seen und Schlagwort setzen. */
	public function markieren(int $uid): void;

	/** LOGOUT und Verbindung schließen (wirft nie). */
	public function abmelden(): void;
}
