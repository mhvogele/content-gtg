# Browser-Vorschau ohne Server

Baut aus `editor/` zwei eigenständige HTML-Dateien, in denen `mock.js` die `api.php` im Browser nachahmt (localStorage; alle Tabs eines Browsers teilen die Daten).

- `python3 tools/preview/build.py` → `out/vorschau.html`: Editor + Sitemap, Anmeldung als `vogele` (Admin) oder `gtg`, Passwort beliebig.
- `python3 tools/preview/build_standalone.py` → `out/sitemap-builder.html`: nur der Sitemap-Builder, ohne Anmeldung und ohne Texteditor. Oben „Admin | Kunde“ zum Testen beider Rechte, „Zurücksetzen“ verwirft alle Testdaten.
