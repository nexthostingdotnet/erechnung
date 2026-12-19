<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# E-Invoice Inbox

Read incoming e-invoices (XRechnung, ZUGFeRD/Factur-X, Peppol UBL) as a readable invoice

[![Licence: AGPL-3.0-or-later](https://img.shields.io/badge/licence-AGPL--3.0--or--later-blue)](LICENSE)
[![GitHub release](https://img.shields.io/github/v/release/nexthostingdotnet/erechnung)](https://github.com/nexthostingdotnet/erechnung/releases)
[![Nextcloud 34–35](https://img.shields.io/badge/Nextcloud-34%E2%80%9335-0082c9)](https://apps.nextcloud.com/apps/erechnung)

- App Store: https://apps.nextcloud.com/apps/erechnung
- Website: https://nexthosting.net/en/apps/e-invoicing
- Licence: AGPL-3.0-or-later
- Nextcloud: 34–35
- The free version sends nothing to us ([what the licence check sends](#what-the-licence-check-sends)).

App for Nextcloud by Nexthosting (nexthosting.net).

## Free and Plus

The free features work without any connection to Nexthosting. Plus is a paid subscription and is unlocked
with a key (Administration settings → E-Invoice Inbox → Plus). A 30-day trial can be started there as well.

### What the licence check sends

Without a key and without a trial this app sends nothing to us. With a key or trial it checks once a day with
lizenz.nexthosting.net (server in Germany) and sends only the key, a non-reversible identifier of this Nextcloud,
the address of this Nextcloud (host and path, in plain text, shown in your customer account), the app and Nextcloud
versions and a random number. The web server log keeps the IP address shortened for at most 7 days; the licence
database stores only a checksum of the shortened network (at most 30 days, for trials 12 months). When the trial starts it additionally sends a hash of the
address only. The licence check never sends: content, files, user names, email addresses, user counts. If our server cannot be reached,
Plus keeps working for 14 days. If Plus ends, all data stays readable and exportable.

With Plus and the check service switched on, the app sends each invoice XML to be checked to the check service of Nexthosting (server in Germany). It is checked in memory and deleted right away; invoice files are not stored. An administrator has to agree to this first (data processing on behalf, Art. 28 GDPR). In the free trial the check service is only available when the licence server offers it for trials; then an administrator concludes the data processing agreement in the app (text from the licence server, confirmation of the email address), and up to 20 checks a day are possible. With Plus the agreement can be concluded the same way.

### Maintained content (Plus)

With Plus the quick check uses the **official EN 16931 code lists** (document type, currency, payment means, VAT category and exemption reason, unit, country), fetched from lizenz.nexthosting.net once a day. The requests use the same fields as the licence check plus the package name and the version the app already has. Each package is signed by Nexthosting; the app checks the signature, that the package is meant for this app, this Nextcloud and this key, and its form before it uses it, and keeps the last good package. If our server cannot be reached the stored package keeps working; if Plus ends the app goes back to its built-in content. Nothing you created (channels, classes, findings) is changed or removed. `occ erechnung:lizenz:inhalte` shows the state.

### Diagnostic report and anonymous usage statistics

Both are in the administration settings of the app (Nextcloud administrators only).

- **Diagnostic report:** a text report for support with versions, settings, background jobs and recent errors of this
  app. Names, email and web addresses, paths, contents, passwords and keys are removed. It is only shown in the
  browser to copy or download; nothing is sent automatically.
- **Anonymous usage statistics:** off by default; nothing is sent unless an administrator switches it on. "Show
  example" shows the exact data. When on, at most once a week: a random identifier created only for this (not
  derived from this Nextcloud, its address or a key; renewable), app and version, main versions of Nextcloud and PHP,
  database type, default language, Plus yes/no, the number of users and of objects of the app only as a rough range
  (for example 11-50) and which functions are set up (yes/no). Our server does not store the IP address and deletes
  the data after 13 months. Switching off stops the sending at once and deletes the identifier.

## Mail import limits

Each mailbox collects at most 500 mails and 1000 MB per day (UTC). Further mails stay in the mailbox and are
collected the next day; the administrators get one notification per mailbox and day. The limits can be changed
(0 = no limit):

```
occ config:app:set erechnung mail_tagesgrenze_anzahl --value=500 --type=integer
occ config:app:set erechnung mail_tagesgrenze_mb --value=1000 --type=integer
```

A mail that could not be processed (for example because the storage is full) stays untouched in the mailbox. It is
counted at the mailbox, reported to the administrators and collected again with “Try again”.

## Uninstall (Deinstallation)

Disabling or removing the app keeps all data. Nextcloud runs the app's uninstall steps already when the app is
disabled (also when Nextcloud disables it itself during an upgrade), so these steps only remove background jobs and
notifications. Tables, history (Verlauf), lock entries (Sperren) and settings stay.

**Locks only protect files while the app is enabled.** The protection is part of the running app. While the app is
disabled (also when Nextcloud disables it during an upgrade), locked invoice files can be changed, moved and deleted
like any other file. When the app is enabled again, the locks apply again, and the next background job run checks
all locked files at once (not only after a week). Missing or changed files are reported to the administrators and
marked in the list of locks in the admin settings. If the licence key was removed when the app was disabled by hand,
Plus stays off until the key is entered again.

To delete the data on purpose:

```
occ erechnung:entfernen --bestaetigen   # final ZIP per archive, then delete data and disable the app
occ app:remove erechnung                # remove the app files
```

The command first writes `erechnung-abschluss-YYYY-MM-DD.zip` into every archive folder (invoices as CSV, invoices,
history, locks, reports, suppliers, exports and roles as JSON, plus the history anchor file; never mailbox
passwords). Only if this worked for every archive it drops the tables, removes the app's migration entries, deletes
the history anchor files in the app data and deletes the app settings except the
licence keys (`lizenz*`, these belong to the licence package and its own uninstall step). The invoice files themselves stay where they are and are no longer locked. Without
`--bestaetigen` the command changes nothing.

## Development

```
npm ci && npm run build        # frontend
composer install               # PHP tools (psalm, php-cs-fixer, phpunit in vendor-bin/)
composer test:unit && composer psalm && composer cs:check
npm run lint && npm run typecheck && npm test
```

Support: support@nexthosting.net
