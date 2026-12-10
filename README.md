<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# E-Invoice Inbox

Read incoming e-invoices (XRechnung, ZUGFeRD/Factur-X, Peppol UBL) as a readable invoice

App for Nextcloud by Nexthosting (nexthosting.net). Licence: AGPL-3.0-or-later.

## Free and Plus

The free features work without any connection to Nexthosting. Plus is a paid subscription and is unlocked
with a key (Administration settings → E-Invoice Inbox → Plus). A 30-day trial can be started there as well.

### What the licence check sends

Without a key and without a trial this app sends nothing to us. With a key or trial it checks once a day with
lizenz.nexthosting.net (server in Germany) and sends only the key, a non-reversible identifier of this Nextcloud,
the address of this Nextcloud (host and path, in plain text, shown in your customer account), the app and Nextcloud
versions and a random number. The web server log keeps the IP address shortened for at most 7 days; the licence
database stores only a checksum of the shortened network (at most 30 days, for trials 12 months). When the trial starts it additionally sends a hash of the
address only. Never sent: content, files, user names, email addresses, user counts. If our server cannot be reached,
Plus keeps working for 14 days. If Plus ends, all data stays readable and exportable.

With Plus and the check service switched on, the app sends each invoice XML to be checked to the check service of Nexthosting (server in Germany). It is checked in memory and deleted right away; nothing is stored. An administrator has to agree to this first (data processing on behalf, Art. 28 GDPR).

## Uninstall (Deinstallation)

Disabling or removing the app keeps all data. Nextcloud runs the app's uninstall steps already when the app is
disabled (also when Nextcloud disables it itself during an upgrade), so these steps only remove background jobs and
notifications. Tables, history (Verlauf), locks (Sperren) and settings stay, and the app works again as before
when it is enabled again.

To delete the data on purpose:

```
occ erechnung:entfernen --bestaetigen   # final ZIP per archive, then delete data and disable the app
occ app:remove erechnung                # remove the app files
```

The command first writes `erechnung-abschluss-YYYY-MM-DD.zip` into every archive folder (invoices as CSV, invoices,
history, locks, reports, suppliers, exports and roles as JSON; never mailbox passwords). Only if this worked for
every archive it drops the tables, removes the app's migration entries and deletes the app settings except the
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
