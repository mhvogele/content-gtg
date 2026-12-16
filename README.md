# GTG Website – Inhalte

Inhalte für die neue Website der GTG Group: alle englischen Seitentexte und der Web-Editor, mit dem GTG die Texte selbst korrigiert.

Die aktuelle One-Page-Seite (gtg.eu) liegt im Repo `mhvogele/gtg-landingpage`.

## Inhalt

| Ordner | Was |
|---|---|
| `texts/content.json` | Alle Seiten und Textblöcke, als HTML wie im Editor gespeichert, 22 Seiten nach Sitemap |
| `texts/pages/*.html` | Dieselben Texte als HTML, eine Datei pro Seite (im Browser lesbar, für Diffs) |
| `editor/` | WYSIWYG-Editor „GTG Website-Texte“ (PHP) zum Selbst-Hosten, kein Markdown (Anleitung: `editor/README.md`) |
| `tools/export_texts.py` | Erzeugt `texts/` aus `editor/data/base.php`, optional plus `edits.php` vom Server |

Seiten: Home, What we do, Products & Applications, Automotive, Glazing, Industrial, How we work, Technology, Engineering, What's ahead, Innovation, Who we are, Standorte (Gundelfingen, Dunavarsány, Hannover, Location XYZ), Career, Job page (Template), Imprint, Data Security, Whistleblower System, Terms & Conditions.

## Stand

Texte = Stand des Editors vom 11.12.2026 (Entwurf plus alle gespeicherten Änderungen). Es gibt seitdem keine neueren Änderungen im Editor.

## Änderungen von GTG übernehmen

Sobald GTG im gehosteten Editor arbeitet, liegt der neueste Stand auf dem Server in `data/edits.php`.

1. `data/edits.php` vom Server herunterladen (nicht einchecken, steht in `.gitignore`).
2. `python3 tools/export_texts.py /pfad/zu/edits.php`
3. Diff in `texts/` prüfen und committen.

## Sicherheit

`editor/config.php` (Benutzer und Passwörter) wird nie eingecheckt. Vorlage: `editor/config.sample.php`. Laufzeitdaten des Editors (`edits.php`, `history.php`, `sessions/`, `files/`) sind ebenfalls ausgeschlossen.
