# Changelog

## 0.4.2 – 2026-12-20

- Settings: the inboxes come first. A short line at the top shows the licence status (free version, trial until …, Plus active) with a link to the Plus section, which now sits at the end of the page.
- After starting the trial or entering a key, "New inbox", seats and the other Plus settings update at once, without reloading the page.
- Plus page: in the free trial the check against EN 16931, XRechnung and Peppol is no longer shown as active. It is marked as limited (local quick check only).
- Unlimited seats are shown as "Seats in use: 1 (unlimited)" instead of "1 of 0", in the overview and in the inbox assistant.
- Empty inbox: two clear ways, "Open invoice from Files" (free) and "Set up inbox". The second one leads straight to the inboxes in the settings.
- Invoice list: switches to the card view whenever the content area is too narrow (for example 1024 px with the navigation open), so amount, check and status stay visible.
- Export: the end of the period is labelled as the end date ("to"), not as a recipient.
- Invoice view on phones: labels such as "Invoice date" no longer break apart; the key facts sit in two columns.
- Inbox assistant: the role field shows the role name (for example "Clerk") instead of an internal value.

## 0.4.1 – 2026-12-19

- Check service: a data processing agreement is now concluded in the app. An administrator reads the full text (German or English, the German version is binding), can download it first, enters the details of the controller (name, country, email for data protection notices, optional address, data protection officer and EU representative, role), checks an overview with "Change details" and concludes with the Nextcloud password. The text comes from the licence server; the app keeps a signed record and offers the agreement as a file at any time.
- The check service only starts after the email address has been confirmed with the link in the confirmation email. The email can be sent again; the agreement can be ended at any time (the check service is switched off right away).
- In the free trial the agreement is required. With Plus it stays optional unless the licence server requires it.
- Without a valid agreement where it is required, no invoice leaves the Nextcloud (local quick check only).
- Texts: "invoice files are not stored" instead of "nothing is stored".

## 0.4.0 – 2026-12-19

- Start page (administrators only): after a few days of real use the app may show one quiet card offering the free 30-day trial of Plus, and later one asking for an honest rating in the Nextcloud App Store. At most one card per page view, each with "Later" and "Don't show again". No notification, no pop-up. They can be switched off on the Plus page ("Hints in this app (trial, rating)").
- Plus hints at locked functions: administrators get a link straight to the trial button of the Plus page; other users are asked to contact their administrator.
- Plus page: a line "In the trial: …" says what the trial includes, and a link "What has changed?" leads to the list of maintained content changes (CHANGELOG-INHALTE.md).
- README and App Store description: store link, website, licence and supported Nextcloud versions at the top.
- Check service in the free trial: only if the licence server offers it for trials (off for now). Then an administrator agrees to the linked data processing agreement (checkbox, not pre-ticked, plus password) and up to 20 checks a day are possible. Without that offer the trial keeps the local quick check.

## 0.3.2 – 2026-12-18

- Plus page: the result of an action (for example starting the trial) appears right below the status, no longer at the bottom of the page.
- Plus page: a free trial can be paused at most 5 times. The dialog for removing the key says so, and after the 5th time the page explains why the trial cannot be continued again.

## 0.3.1 – 2026-12-18

- Plus page: if you remove the key of a running free trial, you can continue the trial on the same Nextcloud until its original end date (button "Continue free trial"). The confirmation dialog says so.
- Plus page: when the free trial has already been used, the page says so and shows "Buy Plus" instead of the trial button.
- Plus page: the links "Buy Plus" and "Prices and plans" open the right shop page. The message after too many attempts no longer says "wait a minute".

## 0.3.0 – 2026-12-11

- Plus: the quick check also checks codes against the official EN 16931 code lists (document type, currency, payment means, VAT category and exemption reason, unit, country), kept up to date by Nexthosting. Unknown codes are shown as findings. Without Plus or without a connection the quick check works as before.
- The Plus page lists the maintained content packages with their state and has an "Update now" button; the box "What this app sends to us" names the extra values sent for content packages and timestamps.

## 0.2.0 – 2026-12-11

- New: diagnostic report under Administration settings → E-Invoice Inbox → Plus. It collects versions, settings and counts for support, never invoice contents, names or keys, and is only shown to you. Nothing is sent automatically.
- New: anonymous usage statistics, off by default. When an administrator switches them on, the app sends version numbers and rounded counts once a week (no invoices, no names, no IP address stored).
- The history shows the source in words (folder, upload, email) and display names instead of user IDs, also for agreements and lifted locks. Filing patterns use English placeholders such as {supplier} and {year}; existing patterns keep working. Dates in search results follow the user's language.

## 0.1.1 – 2026-12-11

- Security review 6 and 7: a strict check before parsing rejects malformed markup and limits attributes, namespace declarations and nesting, so crafted XML files cannot block the server. Files that stop processing twice are moved to "Not recognised" and reported. Mails that could not be processed are reported and can be retried; daily limit per mailbox (500 mails, 1000 MB by default). A check report is marked as outdated when the file changed afterwards, and status changes are refused for changed files. A new IBAN counts as known only after approval or payment. Locks only apply while the app is enabled; after enabling it again a full integrity check runs at once.

## 0.1.0 – 2026-12-10

- Detects e-invoices by content (XRechnung UBL/CII, Peppol BIS, EN 16931, ZUGFeRD/Factur-X PDF) and shows them as a readable invoice in Files, with raw data, PDF tab and print view. No contact to our servers.
- Plus: invoice inbox with inbox and archive folders, automatic filing by supplier and date, duplicate detection.
- Plus: status with roles (editor, approver, accounting, reader), four-eyes rule, history with a verifiable chain.
- Plus: mail retrieval (IMAP), export as CSV and as a package for DATEV.
- Plus: lock against changes and deletion until the end of the retention period, integrity check.
- Plus: check against EN 16931 and XRechnung with the official KoSIT validator via the Nexthosting check service (invoice processed in memory only, nothing stored).
- Settings can be delegated ("Administration privileges"); deleting an inbox, lifting a lock and switching on the check service stay with full administrators.
- `occ erechnung:entfernen --bestaetigen` writes a final ZIP per archive and then deletes all app data; disabling or uninstalling keeps data.
- Translations: German, Polish, French, Italian, Spanish, Dutch, Danish.
