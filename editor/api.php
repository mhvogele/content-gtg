<?php
/*
 * GTG Website-Texte – Speicher-API
 * Speichert Änderungen an den Textblöcken in data/edits.php und protokolliert
 * jede Änderung in data/history.php. Keine Datenbank nötig, nur PHP 7.4+.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Seiten, die in der Sitemap anfangs unter „Legal / Rechtliches“ stehen
const MAP_SYS = ['imprint', 'data-security', 'whistleblower', 'terms', 'cookies', '404'];
$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) fail(500, 'config.php fehlt – bitte config.sample.php nach config.php kopieren und Passwörter eintragen.');
$cfg = require $cfgFile;
$USERS = (array)($cfg['users'] ?? []);
// Admins sehen den Änderungsverlauf und können die Markierung von Änderungen ausschalten (Standard: vogele)
$ADMINS = array_map('strtolower', (array)($cfg['admins'] ?? ['vogele']));
foreach ($USERS as $u => $pw) if (strlen((string)$pw) < 10 || stripos((string)$pw, 'PASSWORT') !== false) fail(500, "In config.php ist für \"$u\" noch kein Passwort (mind. 10 Zeichen) eingetragen.");
if (!$USERS) fail(500, 'In config.php sind keine Benutzer eingetragen.');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$sessDir = __DIR__ . '/data/sessions';
if (!is_dir($sessDir)) @mkdir($sessDir, 0770, true);
if (is_dir($sessDir) && is_writable($sessDir)) session_save_path($sessDir);
ini_set('session.gc_maxlifetime', '43200');
ini_set('session.use_strict_mode', '1');
session_name('gtgtexte');
session_set_cookie_params(['lifetime' => 0, 'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
$action = (string)($_GET['action'] ?? 'state');

if ($action === 'login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Nur POST');
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $u = strtolower(trim((string)($in['user'] ?? '')));
    $p = (string)($in['pass'] ?? '');
    $ok = false;
    foreach ($USERS as $name => $pw) {
        $pw = (string)$pw;
        $match = str_starts_with($pw, '$2y$') || str_starts_with($pw, '$argon2') ? password_verify($p, $pw) : hash_equals($pw, $p);
        if (hash_equals(strtolower((string)$name), $u) && $match) $ok = true;
    }
    if (!$ok) { sleep(1); fail(401, 'Benutzername oder Passwort falsch.'); }
    session_regenerate_id(true);
    $_SESSION['user'] = $u;
    out(['ok' => true, 'user' => $u, 'admin' => in_array($u, $ADMINS, true)]);
}
if ($action === 'logout') { $_SESSION = []; session_destroy(); out(['ok' => true]); }
if (empty($_SESSION['user']) || !array_key_exists($_SESSION['user'], array_change_key_case($USERS))) fail(401, 'Bitte anmelden.');
$USER = (string)$_SESSION['user'];
session_write_close();
$IS_ADMIN = in_array(strtolower($USER), $ADMINS, true);
if ($action === 'me') out(['user' => $USER, 'admin' => $IS_ADMIN]);

$DATA = __DIR__ . '/data';
const MAX_UPLOAD = 25 * 1048576;
const FILE_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$GUARD = "<?php http_response_code(404); exit; ?>\n";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'state') { $e = readEdits(); $b = readGuarded("$DATA/base.php", []);
        out(['pages' => $b, 'edits' => objEdits($e), 'map' => loadMap($b, $e), 'et' => editsStamp(), 'now' => now(), 'user' => $USER, 'admin' => $IS_ADMIN]); }
    if ($action === 'sync') {
        // Live-Abgleich: meldet die eigene Position (Presence) und liefert Sitemap/Änderungen nur, wenn sie neuer sind
        $pres = touchPresence(['tab' => clip(preg_replace('/[^a-z0-9]/i', '', (string)($_GET['tab'] ?? '')), 16), 'view' => clip((string)($_GET['view'] ?? ''), 20),
            'page' => clip((string)($_GET['page'] ?? ''), 80), 'sel' => clip((string)($_GET['sel'] ?? ''), 80), 'ed' => clip((string)($_GET['ed'] ?? ''), 80)]);
        $et = editsStamp(); $res = ['presence' => $pres, 'et' => $et, 'now' => now()];
        $e = readEdits(); $map = loadMap(readGuarded("$DATA/base.php", []), $e);
        if ((int)($_GET['mv'] ?? -1) !== $map['v']) $res['map'] = $map;
        $res['mv'] = $map['v'];
        if ((string)($_GET['et'] ?? '') !== $et) $res['edits'] = objEdits($e);
        out($res);
    }
    if ($action === 'history' && !$IS_ADMIN) fail(403, 'Nur für Admins.');
    if ($action === 'history') out(['entries' => readHistory((int)($_GET['limit'] ?? 300))]);
    if ($action === 'file') {
        $fid = (string)($_GET['id'] ?? '');
        $e = readEdits(); $meta = null;
        foreach ($e['files'] as $list) foreach ($list as $f) if ($f['id'] === $fid) $meta = $f;
        foreach ((array)(readGuarded("$DATA/sitemap.php", [])['assets'] ?? []) as $f) if (($f['id'] ?? '') === $fid) $meta = $f;
        $path = "$DATA/files/" . basename($fid);
        if (!$meta || !preg_match('/^[a-f0-9]{24}$/', $fid) || !is_file($path)) fail(404, 'Datei nicht gefunden');
        $ext = strtolower(pathinfo($meta['name'], PATHINFO_EXTENSION));
        $img = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
        header_remove('Content-Type');
        header('Content-Type: ' . (FILE_TYPES[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        $fn = str_replace(['"', '\\', "\r", "\n"], '', $meta['name']);
        header(($img && !isset($_GET['download']) ? 'Content-Disposition: inline' : 'Content-Disposition: attachment') . '; filename="' . $fn . '"; filename*=UTF-8\'\'' . rawurlencode($meta['name']));
        readfile($path);
        exit;
    }
    fail(400, 'Unbekannte Aktion');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Nur GET und POST');

$in = in_array($action, ['upload', 'mapimg'], true) ? $_POST : json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) fail(400, 'Ungültige Anfrage');
$name = clip(trim((string)($in['by'] ?? '')), 60);
$by = $name !== '' ? "$name ($USER)" : $USER;

$lock = fopen("$DATA/.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX)) fail(500, 'Speicher ist gesperrt – bitte erneut versuchen.');
dailyBackup();
$edits = readEdits();
$base = readGuarded("$DATA/base.php", []);
$baseBlocks = [];
foreach ($base as $p) foreach ($p['blocks'] as $b) $baseBlocks[$b['id']] = ['page' => $p['id'], 'label' => $b['label'], 'text' => $b['text']];
$map = loadMap($base, $edits);
$pageIds = array_column($map['pages'], 'id');
$mapDirty = false;
if (in_array($action, ['map', 'mapimg'], true) && !$IS_ADMIN) fail(403, 'Nur der Admin kann die Sitemap ändern.');

switch ($action) {
    case 'save': {
        $id = (string)($in['id'] ?? '');
        $text = cleanHtml((string)($in['text'] ?? ''));
        $prevAt = (int)($in['baseAt'] ?? 0);
        if (isset($edits['added'][$id])) {
            $cur = $edits['added'][$id];
            if ($prevAt && $cur['at'] !== $prevAt) conflict($cur);
            $label = isset($in['label']) ? clip(trim((string)$in['label']), 120) : $cur['label'];
            $edits['added'][$id] = array_merge($cur, ['text' => $text, 'label' => $label ?: $cur['label'], 'at' => now(), 'by' => $by]);
            logIt('save', $id, $cur['page'], $label, $cur['text'], $text, $by);
            break;
        }
        if (!isset($baseBlocks[$id])) fail(404, 'Block nicht gefunden');
        $cur = $edits['blocks'][$id] ?? null;
        if ($prevAt !== ($cur['at'] ?? 0)) conflict($cur ?? ['text' => $baseBlocks[$id]['text'], 'at' => 0, 'by' => '']);
        $old = $cur['text'] ?? $baseBlocks[$id]['text'];
        if ($text === $baseBlocks[$id]['text']) unset($edits['blocks'][$id]);
        else $edits['blocks'][$id] = ['text' => $text, 'at' => now(), 'by' => $by];
        logIt($text === '' ? 'remove' : 'save', $id, $baseBlocks[$id]['page'], $baseBlocks[$id]['label'], $old, $text, $by);
        break;
    }
    case 'reset': {
        $id = (string)($in['id'] ?? '');
        if (!isset($baseBlocks[$id])) fail(404, 'Block nicht gefunden');
        $old = $edits['blocks'][$id]['text'] ?? $baseBlocks[$id]['text'];
        unset($edits['blocks'][$id]);
        logIt('reset', $id, $baseBlocks[$id]['page'], $baseBlocks[$id]['label'], $old, $baseBlocks[$id]['text'], $by);
        break;
    }
    case 'add': {
        $page = (string)($in['page'] ?? '');
        if (!in_array($page, $pageIds, true)) fail(404, 'Seite nicht gefunden');
        $label = clip(trim((string)($in['label'] ?? '')), 120) ?: 'Neuer Block';
        $text = cleanHtml((string)($in['text'] ?? ''));
        $id = $page . '-new-' . bin2hex(random_bytes(4));
        $edits['added'][$id] = ['page' => $page, 'label' => $label, 'text' => $text, 'at' => now(), 'by' => $by, 'created' => now()];
        logIt('add', $id, $page, $label, '', $text, $by);
        // In der Sitemap einsortieren: an gewünschter Stelle (nur Admin) oder vor dem Footer
        $pi = mapPageIdx($map, $page);
        $bl = $map['pages'][$pi]['blocks'];
        $idx = count($bl);
        foreach ($bl as $k => $mb) if (preg_match('/^Footer$/i', blockLabel($mb['id'], $mb))) { $idx = $k; break; }
        if ($IS_ADMIN && isset($in['index'])) $idx = max(0, min(count($bl), (int)$in['index']));
        $nb = ['id' => $id];
        if ($IS_ADMIN && isset($in['color'])) $nb['color'] = cleanColor((string)$in['color']);
        array_splice($bl, $idx, 0, [$nb]);
        $map['pages'][$pi]['blocks'] = $bl;
        $mapDirty = true;
        break;
    }
    case 'delete': {
        $id = (string)($in['id'] ?? '');
        if (!isset($edits['added'][$id])) fail(404, 'Nur selbst hinzugefügte Blöcke können gelöscht werden');
        $cur = $edits['added'][$id];
        unset($edits['added'][$id]);
        logIt('delete', $id, $cur['page'], $cur['label'], $cur['text'], '', $by);
        foreach ($map['pages'] as &$mp) $mp['blocks'] = array_values(array_filter($mp['blocks'], fn($b) => $b['id'] !== $id));
        unset($mp);
        $mapDirty = true;
        break;
    }
    case 'map': mapOps((array)($in['ops'] ?? []), $by); $mapDirty = true; break;
    case 'mapimg': {
        // Hintergrundbild der Sitemap (nur Bilder)
        $up = $_FILES['file'] ?? null;
        if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK) fail(400, 'Upload fehlgeschlagen.');
        $name = clip(preg_replace('/[\x00-\x1f\/\\\\]+/', '', basename((string)$up['name'])), 150) ?: 'bild.jpg';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) fail(400, 'Bitte ein Bild wählen (JPG, PNG, WebP, GIF).');
        if ($up['size'] > MAX_UPLOAD) fail(400, 'Bild ist größer als ' . round(MAX_UPLOAD / 1048576) . ' MB.');
        if (!is_dir("$DATA/files") && !mkdir("$DATA/files", 0770, true)) fail(500, 'Ordner data/files konnte nicht angelegt werden.');
        $fid = bin2hex(random_bytes(12));
        if (!move_uploaded_file($up['tmp_name'], "$DATA/files/$fid")) fail(500, 'Bild konnte nicht gespeichert werden.');
        $map['assets'][] = ['id' => $fid, 'name' => $name, 'size' => (int)$up['size'], 'at' => now(), 'by' => $by];
        $map['bg'] = array_merge($map['bg'], ['type' => 'image', 'image' => $fid]);
        logIt('map', 'sitemap', '', 'Sitemap', '', 'Hintergrundbild „' . $name . '“', $by);
        $mapDirty = true;
        break;
    }
    case 'upload': {
        $id = (string)($in['id'] ?? '');
        $blk = $baseBlocks[$id] ?? (isset($edits['added'][$id]) ? $edits['added'][$id] : null);
        if (!$blk) fail(404, 'Block nicht gefunden');
        $up = $_FILES['file'] ?? null;
        if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $err = $up['error'] ?? -1;
            fail(400, in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Datei zu groß für den Server (Limit: ' . ini_get('upload_max_filesize') . ').' : 'Upload fehlgeschlagen.');
        }
        $name = clip(preg_replace('/[\x00-\x1f\/\\\\]+/', '', basename((string)$up['name'])), 150) ?: 'datei';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(FILE_TYPES[$ext])) fail(400, 'Dateityp nicht erlaubt. Erlaubt: Bilder (JPG, PNG, GIF, WebP), PDF, Word (DOC, DOCX).');
        if ($up['size'] > MAX_UPLOAD) fail(400, 'Datei ist größer als ' . round(MAX_UPLOAD / 1048576) . ' MB.');
        if (!is_dir("$DATA/files") && !mkdir("$DATA/files", 0770, true)) fail(500, 'Ordner data/files konnte nicht angelegt werden.');
        $fid = bin2hex(random_bytes(12));
        if (!move_uploaded_file($up['tmp_name'], "$DATA/files/$fid")) fail(500, 'Datei konnte nicht gespeichert werden.');
        $edits['files'][$id][] = ['id' => $fid, 'name' => $name, 'size' => (int)$up['size'], 'at' => now(), 'by' => $by];
        logIt('attach', $id, $blk['page'], $blk['label'], '', $name, $by);
        break;
    }
    case 'unattach': {
        $id = (string)($in['id'] ?? ''); $fid = (string)($in['file'] ?? '');
        $list = $edits['files'][$id] ?? [];
        $keep = array_values(array_filter($list, fn($f) => $f['id'] !== $fid));
        if (count($keep) === count($list)) fail(404, 'Datei nicht gefunden');
        $gone = array_values(array_filter($list, fn($f) => $f['id'] === $fid))[0];
        if ($keep) $edits['files'][$id] = $keep; else unset($edits['files'][$id]);
        @rename("$DATA/files/$fid", "$DATA/files/$fid.deleted");
        $blk = $baseBlocks[$id] ?? ($edits['added'][$id] ?? ['page' => '', 'label' => $id]);
        logIt('unattach', $id, $blk['page'], $blk['label'], $gone['name'], '', $by);
        break;
    }
    default: fail(400, 'Unbekannte Aktion');
}
writeGuarded("$DATA/edits.php", objEdits($edits));
if ($mapDirty) { $map['v']++; $map['at'] = now(); $map['by'] = $by; $map = reconcileMap($map, $base, $edits); writeGuarded("$DATA/sitemap.php", $map); }
flock($lock, LOCK_UN);
out(['ok' => true, 'edits' => objEdits($edits), 'map' => $map, 'et' => editsStamp(), 'now' => now()] + (isset($newPage) ? ['page' => $newPage] : []));

/* ---------- Hilfsfunktionen ---------- */
/* Tägliche Sicherung: vor der ersten Änderung eines Tages wird der Stand nach
 * data/backups/JJJJ-MM-TT/ kopiert (Texte, Änderungen, Verlauf und die Liste der Anhänge).
 * Die Anhänge selbst werden nie gelöscht, nur umbenannt, und brauchen daher keine Kopie.
 * Es bleiben die letzten 60 Tagesstände; ältere werden entfernt. */
function dailyBackup(): void {
    global $DATA, $GUARD;
    $dir = "$DATA/backups/" . date('Y-m-d');
    if (is_dir($dir)) return;
    if (!@mkdir($dir, 0770, true)) return;
    foreach (['base.php', 'edits.php', 'history.php', 'sitemap.php'] as $f) if (is_file("$DATA/$f")) @copy("$DATA/$f", "$dir/$f");
    $all = glob("$DATA/backups/*", GLOB_ONLYDIR) ?: [];
    sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - 60)) as $old) {
        foreach (glob("$old/*") ?: [] as $f) @unlink($f);
        @rmdir($old);
    }
}

function now(): int { return (int)round(microtime(true) * 1000); }
function clip(string $s, int $n): string { return mb_substr($s, 0, $n); }
function out(array $d): void { echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function fail(int $code, string $msg): void { http_response_code($code); out(['error' => $msg]); }
function conflict(array $cur): void { http_response_code(409); out(['error' => 'conflict', 'current' => $cur]); }
function readGuarded(string $f, $default) {
    if (!is_file($f)) return $default;
    $raw = (string)file_get_contents($f);
    $pos = strpos($raw, "\n");
    $d = json_decode($pos === false ? '' : substr($raw, $pos + 1), true);
    return $d === null ? $default : $d;
}
function writeGuarded(string $f, $data): void {
    global $GUARD;
    $tmp = $f . '.tmp';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($tmp, $GUARD . $json) === false || !rename($tmp, $f)) fail(500, 'Speichern fehlgeschlagen – ist der Ordner data/ beschreibbar?');
}
function objEdits(array $e): array { return ['blocks' => (object)$e['blocks'], 'added' => (object)$e['added'], 'files' => (object)$e['files']]; }
function cleanHtml(string $h): string {
    $h = str_replace("\r", '', $h);
    $h = preg_replace('#<(script|style|iframe|object|embed|template)\b.*?</\1\s*>#is', '', $h);
    $h = strip_tags($h, '<p><h2><h3><h6><strong><b><em><i><u><ul><ol><li><br>');
    $h = preg_replace('#<(/?)(p|h2|h3|h6|strong|b|em|i|u|ul|ol|li|br)\b[^>]*>#i', '<$1$2>', $h);
    $h = trim($h);
    if (trim(html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') return '';
    return clip($h, 200000);
}
function readEdits(): array {
    global $DATA;
    $e = readGuarded("$DATA/edits.php", []);
    $e['blocks'] = (array)($e['blocks'] ?? []);
    $e['added'] = (array)($e['added'] ?? []);
    $e['files'] = (array)($e['files'] ?? []);
    return $e;
}
function logIt(string $what, string $id, string $page, string $label, string $old, string $new, string $by): void {
    global $DATA, $GUARD;
    $f = "$DATA/history.php";
    $line = json_encode(['at' => now(), 'by' => $by, 'action' => $what, 'id' => $id, 'page' => $page, 'label' => $label, 'old' => $old, 'new' => $new], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    if (!is_file($f)) file_put_contents($f, $GUARD);
    if (file_put_contents($f, $line, FILE_APPEND) === false) fail(500, 'Protokoll konnte nicht geschrieben werden – ist der Ordner data/ beschreibbar?');
}
function readHistory(int $limit): array {
    global $DATA;
    $f = "$DATA/history.php";
    if (!is_file($f)) return [];
    $lines = file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    array_shift($lines);
    $out = [];
    foreach (array_reverse(array_slice($lines, -max(1, min($limit, 2000)))) as $l) { $d = json_decode($l, true); if ($d) $out[] = $d; }
    return $out;
}

/* ---------- Sitemap ----------
 * data/sitemap.php hält die Struktur für Sitemap und Editor: Reihenfolge und Verschachtelung der Seiten,
 * welche Blöcke auf welcher Seite stehen, Farben, Titel und den Hintergrund. Die Texte selbst bleiben in
 * base.php/edits.php. Fehlt die Datei, wird sie aus base.php erzeugt. */
function loadMap(array $base, array $edits): array {
    global $DATA;
    $m = readGuarded("$DATA/sitemap.php", null);
    if (!is_array($m) || !isset($m['pages'])) {
        $m = ['v' => 0, 'at' => 0, 'by' => '', 'pages' => []];
        foreach ($base as $p) $m['pages'][] = ['id' => $p['id'], 'title' => $p['title'], 'parent' => $p['parent'] ?? null,
            'section' => in_array($p['id'], MAP_SYS, true) ? 'footer' : 'main', 'blocks' => array_map(fn($b) => ['id' => $b['id']], $p['blocks'])];
        // Blaupause ohne Startinhalte: mit einer leeren Startseite beginnen
        if (!$m['pages']) $m['pages'][] = ['id' => 'home', 'title' => 'Startseite', 'parent' => null, 'section' => 'main', 'blocks' => [], 'created' => true];
    }
    $m += ['bg' => [], 'assets' => []];
    $m['bg'] += ['type' => 'room', 'color' => '#3a3d40', 'image' => '', 'dim' => 0.35, 'cards' => 'light'];
    return reconcileMap($m, $base, $edits);
}
/* Hält Sitemap und Texte stimmig: jede Seite und jeder Block kommt genau einmal vor */
function reconcileMap(array $m, array $base, array $edits): array {
    $valid = []; $home = [];
    foreach ($base as $p) foreach ($p['blocks'] as $b) { $valid[$b['id']] = true; $home[$b['id']] = $p['id']; }
    foreach ($edits['added'] as $id => $a) { $valid[$id] = true; $home[$id] = $a['page']; }
    $ids = []; $pages = [];
    foreach ($m['pages'] as $p) { if (!isset($p['id']) || isset($ids[$p['id']])) continue; $ids[$p['id']] = true; $pages[] = $p; }
    foreach ($base as $bp) if (!isset($ids[$bp['id']])) { $ids[$bp['id']] = true; $pages[] = ['id' => $bp['id'], 'title' => $bp['title'], 'parent' => null, 'section' => 'main', 'blocks' => []]; }
    $seen = [];
    foreach ($pages as &$p) {
        $p['parent'] = isset($p['parent']) && isset($ids[$p['parent']]) && $p['parent'] !== $p['id'] ? $p['parent'] : null;
        $p['section'] = ($p['section'] ?? 'main') === 'footer' ? 'footer' : 'main';
        $p['blocks'] = array_values(array_filter((array)($p['blocks'] ?? []), function ($b) use (&$seen, $valid) {
            if (!isset($b['id'], $valid[$b['id']]) || isset($seen[$b['id']])) return false; return $seen[$b['id']] = true; }));
    }
    unset($p);
    // Zyklen aufbrechen
    $byId = []; foreach ($pages as $k => $p) $byId[$p['id']] = $k;
    foreach ($pages as $k => $p) { $c = $p['parent']; $n = 0; while ($c !== null && $n++ < 200) { if ($c === $p['id']) { $pages[$k]['parent'] = null; break; } $c = $pages[$byId[$c]]['parent']; } }
    // Unterseiten erben den Bereich (Hauptnavigation / Footer) der obersten Seite
    foreach ($pages as $k => $p) { $c = $p; $n = 0; while ($c['parent'] !== null && $n++ < 200) $c = $pages[$byId[$c['parent']]]; $pages[$k]['section'] = $c['section']; }
    foreach ($valid as $id => $_) if (!isset($seen[$id])) { $k = $byId[$home[$id]] ?? 0; if ($pages) $pages[$k]['blocks'][] = ['id' => $id]; }
    $m['pages'] = $pages;
    $m['v'] = (int)($m['v'] ?? 0);
    return $m;
}
function mapPageIdx(array $m, string $id): int { foreach ($m['pages'] as $k => $p) if ($p['id'] === $id) return $k; fail(404, 'Seite nicht gefunden – die Sitemap wurde inzwischen geändert.'); return -1; }
function cleanColor(string $c): string { return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : ''; }
function blockLabel(string $id, array $mb = []): string {
    global $edits, $baseBlocks;
    if (!empty($mb['label'])) return $mb['label'];
    return $edits['added'][$id]['label'] ?? $baseBlocks[$id]['label'] ?? $id;
}
function pageTitle(string $id): string { global $map; foreach ($map['pages'] as $p) if ($p['id'] === $id) return $p['title']; return $id; }
function descendants(array $m, string $id): array { $out = [$id]; foreach ($m['pages'] as $p) if ($p['parent'] === $id) $out = array_merge($out, descendants($m, $p['id'])); return $out; }
/* Seite an Position $index unter ihren Geschwistern einfügen */
function placePage(array &$m, array $page, int $index): void {
    $sib = array_keys(array_filter($m['pages'], fn($p) => $p['parent'] === $page['parent'] && $p['section'] === $page['section']));
    if ($index < count($sib)) $at = $sib[max(0, $index)];
    elseif ($sib) $at = end($sib) + 1;
    else { $at = count($m['pages']); if ($page['parent'] !== null) foreach ($m['pages'] as $k => $p) if ($p['id'] === $page['parent']) $at = $k + 1; }
    array_splice($m['pages'], $at, 0, [$page]);
}
function mapOps(array $ops, string $by): void {
    global $map, $edits, $baseBlocks, $newPage;
    $basePages = []; foreach ($baseBlocks as $b) $basePages[$b['page']] = true;
    foreach (array_slice($ops, 0, 50) as $op) {
        $t = (string)($op['op'] ?? ''); $id = (string)($op['id'] ?? '');
        switch ($t) {
            case 'page.add': {
                $title = clip(trim((string)($op['title'] ?? '')), 120) ?: 'Neue Seite';
                $parent = ($op['parent'] ?? null) !== null ? (string)$op['parent'] : null;
                if ($parent !== null) mapPageIdx($map, $parent);
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: 'seite')), '-') ?: 'seite';
                $newPage = substr($slug, 0, 40) . '-' . bin2hex(random_bytes(3));
                $pg = ['id' => $newPage, 'title' => $title, 'parent' => $parent, 'section' => ($op['section'] ?? '') === 'footer' ? 'footer' : 'main', 'blocks' => [], 'created' => true];
                if (!empty($op['color'])) $pg['color'] = cleanColor((string)$op['color']);
                if ($parent !== null) $pg['section'] = $map['pages'][mapPageIdx($map, $parent)]['section'];
                placePage($map, $pg, (int)($op['index'] ?? 9999));
                logIt('map', $newPage, $newPage, $title, '', 'Seite „' . $title . '“ angelegt' . ($parent ? ' unter „' . pageTitle($parent) . '“' : ''), $by);
                break;
            }
            case 'page.move': {
                $k = mapPageIdx($map, $id); $pg = $map['pages'][$k];
                $parent = ($op['parent'] ?? null) !== null ? (string)$op['parent'] : null;
                if ($parent !== null && in_array($parent, descendants($map, $id), true)) fail(400, 'Eine Seite kann nicht unter sich selbst verschoben werden.');
                if ($parent !== null) mapPageIdx($map, $parent);
                $old = $pg['parent'];
                array_splice($map['pages'], $k, 1);
                $pg['parent'] = $parent;
                $pg['section'] = $parent !== null ? $map['pages'][mapPageIdx($map, $parent)]['section'] : (($op['section'] ?? $pg['section']) === 'footer' ? 'footer' : 'main');
                placePage($map, $pg, (int)($op['index'] ?? 9999));
                logIt('map', $id, $id, $pg['title'], $old ? 'unter „' . pageTitle($old) . '“' : 'oberste Ebene',
                    'Seite „' . $pg['title'] . '“ verschoben ' . ($parent ? 'unter „' . pageTitle($parent) . '“' : ($pg['section'] === 'footer' ? 'nach „Legal / Rechtliches“' : 'auf die oberste Ebene')), $by);
                break;
            }
            case 'page.update': {
                $k = mapPageIdx($map, $id); $old = $map['pages'][$k]['title'];
                if (isset($op['title'])) $map['pages'][$k]['title'] = clip(trim((string)$op['title']), 120) ?: $old;
                if (array_key_exists('color', $op)) $map['pages'][$k]['color'] = cleanColor((string)$op['color']);
                if (isset($op['title']) && $map['pages'][$k]['title'] !== $old) logIt('map', $id, $id, $old, $old, 'Seite umbenannt in „' . $map['pages'][$k]['title'] . '“', $by);
                break;
            }
            case 'page.delete': {
                $k = mapPageIdx($map, $id); $pg = $map['pages'][$k];
                if (isset($basePages[$id])) fail(400, 'Diese Seite enthält vorbereitete Texte und kann nicht gelöscht werden. Verschieben geht.');
                foreach ($map['pages'] as $p) if ($p['parent'] === $id) fail(400, 'Bitte zuerst die Unterseiten verschieben oder löschen.');
                foreach ($pg['blocks'] as $b) {
                    if (isset($baseBlocks[$b['id']]) || trim(strip_tags((string)($edits['added'][$b['id']]['text'] ?? ''))) !== '' || !empty($edits['files'][$b['id']]))
                        fail(400, 'Auf der Seite stehen noch Blöcke mit Text oder Anhängen. Bitte zuerst verschieben oder löschen.');
                }
                foreach ($pg['blocks'] as $b) unset($edits['added'][$b['id']]);
                array_splice($map['pages'], $k, 1);
                logIt('map', $id, $id, $pg['title'], $pg['title'], 'Seite „' . $pg['title'] . '“ gelöscht', $by);
                break;
            }
            case 'block.move': {
                $to = mapPageIdx($map, (string)($op['page'] ?? '')); $from = null; $mb = null;
                foreach ($map['pages'] as $k => $p) foreach ($p['blocks'] as $j => $b) if ($b['id'] === $id) { $from = $k; $mb = $b; array_splice($map['pages'][$k]['blocks'], $j, 1); break 2; }
                if ($mb === null) fail(404, 'Block nicht gefunden – die Sitemap wurde inzwischen geändert.');
                $bl = $map['pages'][$to]['blocks'];
                array_splice($bl, max(0, min(count($bl), (int)($op['index'] ?? 9999))), 0, [$mb]);
                $map['pages'][$to]['blocks'] = $bl;
                if (isset($edits['added'][$id])) $edits['added'][$id]['page'] = $map['pages'][$to]['id'];
                if ($from !== $to) logIt('map', $id, $map['pages'][$to]['id'], blockLabel($id, $mb), 'auf „' . $map['pages'][$from]['title'] . '“', 'Block verschoben auf „' . $map['pages'][$to]['title'] . '“', $by);
                break;
            }
            case 'block.update': {
                $hit = false;
                foreach ($map['pages'] as $k => $p) foreach ($p['blocks'] as $j => $b) if ($b['id'] === $id) {
                    $hit = true; $old = blockLabel($id, $b);
                    if (array_key_exists('color', $op)) $map['pages'][$k]['blocks'][$j]['color'] = cleanColor((string)$op['color']);
                    if (isset($op['label'])) {
                        $lab = clip(trim((string)$op['label']), 120) ?: $old;
                        if (isset($edits['added'][$id])) { $edits['added'][$id]['label'] = $lab; unset($map['pages'][$k]['blocks'][$j]['label']); }
                        elseif ($lab === ($baseBlocks[$id]['label'] ?? '')) unset($map['pages'][$k]['blocks'][$j]['label']);
                        else $map['pages'][$k]['blocks'][$j]['label'] = $lab;
                        if ($lab !== $old) logIt('map', $id, $p['id'], $old, $old, 'Block umbenannt in „' . $lab . '“', $by);
                    }
                }
                if (!$hit) fail(404, 'Block nicht gefunden – die Sitemap wurde inzwischen geändert.');
                break;
            }
            case 'bg': {
                $bg = $map['bg'];
                if (isset($op['type']) && in_array($op['type'], ['room', 'light', 'color', 'image'], true)) $bg['type'] = $op['type'];
                if (isset($op['color']) && cleanColor((string)$op['color'])) $bg['color'] = cleanColor((string)$op['color']);
                if (isset($op['dim'])) $bg['dim'] = max(0, min(0.9, round((float)$op['dim'], 2)));
                if (isset($op['cards']) && in_array($op['cards'], ['light', 'dark'], true)) $bg['cards'] = $op['cards'];
                if (isset($op['image'])) { $ok = false; foreach ($map['assets'] as $a) if ($a['id'] === $op['image']) $ok = true; if ($ok) $bg['image'] = (string)$op['image']; }
                $map['bg'] = $bg;
                break;
            }
            default: fail(400, 'Unbekannte Sitemap-Aktion');
        }
    }
}
function editsStamp(): string { global $DATA; $f = "$DATA/edits.php"; clearstatcache(); return is_file($f) ? substr(md5_file($f), 0, 12) : '0'; }
/* Wer ist gerade online, wo und was wird bearbeitet (für gleichzeitiges Arbeiten) */
function touchPresence(array $me): array {
    global $DATA, $USER, $GUARD;
    $f = "$DATA/presence.php";
    $h = fopen("$DATA/.presence.lock", 'c');
    if ($h) flock($h, LOCK_EX);
    $all = readGuarded($f, []);
    $t = now(); $keep = [];
    foreach ((array)$all as $k => $p) if (is_array($p) && $t - (int)($p['at'] ?? 0) < 25000) $keep[$k] = $p;
    if ($me['tab'] !== '') $keep[$me['tab']] = $me + ['user' => $USER, 'at' => $t];
    file_put_contents("$f.tmp", $GUARD . json_encode((object)$keep, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false && rename("$f.tmp", $f);
    if ($h) { flock($h, LOCK_UN); fclose($h); }
    return array_values(array_filter($keep, fn($p) => $p['tab'] !== $me['tab']));
}
