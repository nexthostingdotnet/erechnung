# Changelog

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
