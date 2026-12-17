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

Sperren prüfen (alle müssen 403 oder 404 liefern, die letzte Zeile 301 auf https):

```sh
for p in config.php data/ data/base.php data/edits.php data/history.php data/files/ data/sessions/ README.md .user.ini; do
  printf '%-20s ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' "https://ihre-domain.de/gtg-texte/$p"; done
curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' http://ihre-domain.de/gtg-texte/
```

## Sicherheit

- Ohne Anmeldung liefert die Seite keine Texte aus und nimmt keine Änderungen an. Falsche Passwörter werden verzögert beantwortet.
- Die Anmeldung gilt bis zum Schließen des Browsers oder bis **Abmelden** (Session-Cookie, nur für diesen Ordner, HttpOnly, SameSite=Strict).
- Beim ersten Anmelden erscheint eine kurze Anleitung; über **?** in der Kopfzeile lässt sie sich jederzeit wieder öffnen.
- Im Änderungsprotokoll steht der angemeldete Benutzer (`gtg` oder `vogele`).
- `vogele` ist Admin (in `config.php` über `admins` änderbar): Nur Admins sehen den kompletten Änderungsverlauf und können „Änderungen markieren“ ausschalten. Für alle anderen sind Änderungen immer markiert.
- Gespeicherte Texte werden auf dem Server bereinigt (nur Absätze, Überschriften, Listen, Fett/Kursiv/Unterstrichen). Anhänge sind nur nach Anmeldung abrufbar; erlaubt sind nur Bilder, PDF und Word.
- Alles in `data/` (Texte, Änderungen, Verlauf, Sicherungen, Anmelde-Sitzungen und Anhänge) liegt als `.php`-Datei mit Sperrkopf vor und ist zusätzlich per `.htaccess` gesperrt. Ein direkter Aufruf liefert immer 404, auch auf Servern ohne `.htaccess` (z. B. reines nginx). Anhänge und Sitzungen aus älteren Versionen werden beim ersten Aufruf nach dem Update automatisch umgestellt.
- Der Editor läuft nur über HTTPS: `.htaccess` leitet `http://` auf `https://` um (mit HSTS), und die API lehnt unverschlüsselte Aufrufe ab. Meldet ein Server HTTPS nicht korrekt, lässt sich das in `config.php` mit `'require_https' => false` abschalten.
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
- Links in der Navigation führt „Sitemap ↗“ zur Sitemap in Octopus.
- **Export ▾ → Word** lädt alle Texte als HTML-Datei, die sich direkt in Word öffnen lässt.
- **Export ▾ → PDF** öffnet den Druckdialog mit allen Texten (Deckblatt, eine Seite pro Website-Seite); dort „Als PDF speichern“ wählen.
- Wenn zwei Personen denselben Block gleichzeitig bearbeiten, warnt der Editor den Zweiten, statt still zu überschreiben.

Text in `[eckigen Klammern]` wird gelb als offener Punkt markiert.

**Upload-Limit:** Die beiliegende `.user.ini` setzt das PHP-Limit auf 25 MB. Greift sie nicht (manche Server ignorieren sie), in Plesk unter „PHP-Einstellungen“ `upload_max_filesize` = 25M und `post_max_size` = 30M setzen.

## Dateien

| Datei | Zweck |
|---|---|
| `index.html` | Editor-Oberfläche |
| `api.php` | Laden und Speichern |
| `config.sample.php` | Vorlage: nach `config.php` kopieren, Passwörter eintragen (config.php nicht einchecken) |
| `data/base.php` | Ausgangstexte |
| `data/edits.php` | Änderungen (entsteht beim ersten Speichern) |
| `data/history.php` | Protokoll aller Änderungen |
| `data/sessions/` | Anmelde-Sitzungen, geschützt als `.php` (entsteht automatisch) |
| `data/files/` | Hochgeladene Anhänge, geschützt als `.php` (entsteht automatisch) |
| `.user.ini` | Upload-Limit 25 MB |
| `commissioner-latin.woff2` | Schrift (Commissioner, OFL) |
| `vogele-v.svg`, `vogele-v-schwarz.svg` | VOGELE-V weiß (Oberfläche) und schwarz (Favicon, PDF) |

**Sicherung:** Der Ordner `data/` enthält alles. Ihn herunterzuladen genügt als Backup. Zusätzlich legt der Editor automatisch einmal am Tag, vor der ersten Änderung, eine Kopie von Texten, Änderungen und Verlauf in `data/backups/JJJJ-MM-TT/` an (die letzten 60 Tage bleiben). Ein Cronjob ist dafür nicht nötig. Zum Zurückspielen `edits.php` und `history.php` aus dem gewünschten Tagesordner nach `data/` kopieren.
