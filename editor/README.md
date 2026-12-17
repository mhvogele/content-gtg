# GTG Website-Texte – Editor zum Selbst-Hosten

Ein kleiner Web-Editor für die Texte der neuen GTG-Website. GTG meldet sich an, korrigiert Texte, ergänzt neue Blöcke und speichert. Alle sehen sofort denselben Stand. Jede Änderung wird mit Name und Zeitpunkt protokolliert und lässt sich zurücknehmen.

Inhalt beim Packen: aktueller Stand des Claude-Editors „GTG Website-Texte“ (Entwurf plus alle gespeicherten Änderungen, 11.12.2026).

## Voraussetzungen

- Webspace mit **PHP 7.4 oder neuer** (z. B. Plesk bei ratiokontakt). Keine Datenbank nötig.
- HTTPS (Let's Encrypt in Plesk reicht).

## Installation (ca. 5 Minuten)

1. Ordner `content-editor/` per FTP oder Plesk-Dateimanager hochladen, z. B. als `https://ihre-domain.de/gtg-texte/`.
   Am besten auf einer eigenen (Sub-)Domain oder einem Pfad, der **nicht** Teil der öffentlichen GTG-Website ist.
2. `config.sample.php` nach `config.php` kopieren und dort die Passwörter für die zwei festen Benutzer eintragen:
   - `vogele` – für Vogele
   - `gtg` – für GTG
3. Dem Ordner `data/` Schreibrechte für PHP geben (in Plesk meist schon so; sonst 775 bzw. 770).
4. GTG den Link `https://ihre-domain.de/gtg-texte/` plus Benutzername `gtg` und Passwort schicken
   (Passwort am besten auf einem zweiten Weg, z. B. per Telefon oder SMS).

Prüfen: Link öffnen, anmelden, einen Block bearbeiten, speichern, Seite neu laden. Der Text muss bleiben.

## Sicherheit

- Ohne Anmeldung liefert die Seite keine Texte aus und nimmt keine Änderungen an. Falsche Passwörter werden verzögert beantwortet.
- Die Anmeldung gilt bis zum Schließen des Browsers oder bis **Abmelden** (Session-Cookie, nur für diesen Ordner, HttpOnly, SameSite=Strict).
- Beim ersten Anmelden erscheint eine kurze Anleitung; über **?** in der Kopfzeile lässt sie sich jederzeit wieder öffnen.
- Im Änderungsprotokoll steht der angemeldete Benutzer (`gtg` oder `vogele`).
- `vogele` ist Admin (in `config.php` über `admins` änderbar): Nur Admins sehen den kompletten Änderungsverlauf und können „Änderungen markieren“ ausschalten. Für alle anderen sind Änderungen immer markiert.
- Gespeicherte Texte werden auf dem Server bereinigt (nur Absätze, Überschriften, Listen, Fett/Kursiv/Unterstrichen). Anhänge sind nur nach Anmeldung abrufbar; erlaubt sind nur Bilder, PDF und Word.
- Die Daten in `data/` sind als `.php`-Dateien mit Sperrkopf gespeichert und zusätzlich per `.htaccess` gesperrt. Sie sind also auch auf nginx-Servern nicht direkt abrufbar.
- Seiten sind auf `noindex` gesetzt; `robots.txt` sperrt Suchmaschinen.
- Zugang entziehen: Passwort in `config.php` ändern. Statt Klartext kann dort auch ein Hash stehen (`php -r 'echo password_hash("geheim", PASSWORD_DEFAULT);'`).
- Für zusätzlichen Schutz kann man in Plesk für den Ordner einen Passwortschutz („Passwortgeschützte Verzeichnisse“) aktivieren.

## Bedienung

- Links eine Seite wählen, bei einem Block **Bearbeiten**, Text direkt im Editor ändern, **Speichern** (oder Strg/⌘ + Enter).
- Werkzeugleiste: **Fett**, *Kursiv*, Unterstrichen, Kicker (kleine Zeile über der Headline), Headline, Zwischenüberschrift, Absatz, Aufzählung, Rückgängig/Wiederholen (Strg+Z / Strg+Y). Eingefügter Text aus Word oder E-Mails wird als reiner Text übernommen, damit keine fremden Formate hineinkommen.
- **+ Datei anhängen** an jedem Block: Bilder (JPG, PNG, GIF, WebP), PDF und Word (DOC, DOCX), bis 25 MB pro Datei. Bilder erscheinen als Vorschau, Dokumente als Download.
- **↶ / Strg+Z** (außerhalb des Textfelds) nimmt die zuletzt gespeicherten Änderungen dieser Sitzung Schritt für Schritt zurück. Unter **Änderungen** lässt sich bei jedem Eintrag der Stand davor wiederherstellen.
- **+ Neuen Block hinzufügen** am Seitenende legt einen zusätzlichen Block an.
- **Block entfernen** blendet einen Block aus; **Wiederherstellen** holt ihn zurück.
- **Änderungen** zeigt alle Änderungen mit Vorher/Nachher.
- Text, der vom Originaltext abweicht, ist gelb unterlegt, neue Blöcke haben links einen gelben Strich. Admins können das über „Änderungen markieren“ unter dem Seitentitel abschalten.
- Oben schaltet **Texte | Sitemap** zwischen Editor und Sitemap um. „Sitemap“ in der Seitenleiste und „In der Sitemap zeigen“ auf jeder Seite springen direkt zur passenden Karte.

### Sitemap

- Alle Seiten als Baum mit ihren Blöcken. Ziehen mit der Maus verschiebt die Ansicht, Mausrad scrollt, Strg/⌘ + Mausrad zoomt. Unten: Zoom, **Einpassen**, **Nur Seiten** (Blöcke ausblenden), **Ansicht teilen** (kopiert einen Link genau auf die gewählte Seite oder den gewählten Block).
- Klick auf eine Seite oder einen Block öffnet rechts die Details. **Seite bearbeiten** bzw. Doppelklick führt in den Texteditor. Den Text eines Blocks kann jeder direkt in der Sitemap bearbeiten und Dateien anhängen (gleicher Editor, gleiches Protokoll).
- **Nur Admins** (`admins` in `config.php`, Standard `vogele`) dürfen die Struktur ändern; der Server prüft das:
  - Seiten an der Kopfzeile ziehen: auf eine Seite = darunter einhängen, an den linken/rechten Rand einer Seite = daneben einreihen, auf „Legal / Rechtliches“ = in diesen Bereich.
  - Blöcke innerhalb einer Seite und zwischen Seiten ziehen.
  - **+ Seite**, **+ Unterseite**, **+ Block**, Seiten- und Blocknamen ändern, Farben aus einer entsättigten Palette für Kopfzeilen und Blöcke.
  - Selbst angelegte, leere Seiten lassen sich löschen; Seiten mit vorbereiteten Texten nur verschieben.
  - **Hintergrund**: Raum (dunkel), Hell, Farbe (Palette oder eigene Farbe), eigenes Bild (mit Abdunkeln), Karten hell oder dunkel. Gilt für alle Nutzer.
- Die Sitemap bestimmt Reihenfolge und Verschachtelung auch in der Seitenleiste des Editors und im Word/PDF-Export.
- **Gemeinsam arbeiten:** Die Ansicht gleicht sich alle paar Sekunden ab (Sitemap alle 4 s, Texte alle 12 s). Oben stehen Kürzel aller, die gerade angemeldet sind; ein Klick springt dorthin, wo die Person gerade ist. In der Sitemap zeigen Kürzel an Seiten und Blöcken, wer wo ist und wer gerade schreibt; im Editor steht „… schreibt gerade“ am Block.
- **Export ▾ → Word** lädt alle Texte als HTML-Datei, die sich direkt in Word öffnen lässt.
- **Export ▾ → PDF** öffnet den Druckdialog mit allen Texten (Deckblatt, eine Seite pro Website-Seite); dort „Als PDF speichern“ wählen.
- Wenn zwei Personen denselben Block gleichzeitig bearbeiten, warnt der Editor den Zweiten, statt still zu überschreiben.

Text in `[eckigen Klammern]` wird gelb als offener Punkt markiert.

**Upload-Limit:** Die beiliegende `.user.ini` setzt das PHP-Limit auf 25 MB. Greift sie nicht (manche Server ignorieren sie), in Plesk unter „PHP-Einstellungen“ `upload_max_filesize` = 25M und `post_max_size` = 30M setzen.

## Dateien

| Datei | Zweck |
|---|---|
| `index.html` | Editor-Oberfläche |
| `sitemap.js`, `sitemap.css` | Sitemap-Ansicht |
| `api.php` | Laden und Speichern |
| `config.sample.php` | Vorlage: nach `config.php` kopieren, Passwörter eintragen (config.php nicht einchecken) |
| `data/base.php` | Ausgangstexte |
| `data/edits.php` | Änderungen (entsteht beim ersten Speichern) |
| `data/history.php` | Protokoll aller Änderungen |
| `data/sitemap.php` | Struktur der Sitemap: Seiten, Reihenfolge, Blockzuordnung, Farben, Hintergrund (entsteht bei der ersten Änderung) |
| `data/presence.php` | Wer gerade online ist (nur die letzten Sekunden) |
| `data/sessions/` | Anmelde-Sitzungen (entsteht automatisch) |
| `data/files/` | Hochgeladene Anhänge (entsteht automatisch) |
| `.user.ini` | Upload-Limit 25 MB |
| `commissioner-latin.woff2` | Schrift (Commissioner, OFL) |
| `vogele-v.svg`, `vogele-v-schwarz.svg` | VOGELE-V weiß (Oberfläche) und schwarz (Favicon, PDF) |

**Sicherung:** Der Ordner `data/` enthält alles. Ihn herunterzuladen genügt als Backup. Zusätzlich legt der Editor automatisch einmal am Tag, vor der ersten Änderung, eine Kopie von Texten, Änderungen, Verlauf und Sitemap in `data/backups/JJJJ-MM-TT/` an (die letzten 60 Tage bleiben). Ein Cronjob ist dafür nicht nötig. Zum Zurückspielen `edits.php` und `history.php` aus dem gewünschten Tagesordner nach `data/` kopieren.
