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

// Guard-Kopf für Dateien, die nicht direkt abrufbar sein dürfen: Wird eine solche .php-Datei
// direkt aufgerufen, antwortet der Server mit 404 und liest den Rest gar nicht erst ein.
// So sind Sitzungen und Anhänge auch ohne .htaccess (z. B. reines nginx) geschützt.
const BIN_GUARD = "<?php http_response_code(404); exit; __halt_compiler();\n";
/* Sitzungen als data/sessions/sess_<id>.php mit Guard-Kopf (statt PHP-Standarddateien ohne Schutz). */
final class GuardedSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private string $dir;
    public function __construct(string $dir) { $this->dir = $dir; }
    private function path(string $id): string { return $this->dir . '/sess_' . preg_replace('/[^A-Za-z0-9,-]/', '', $id) . '.php'; }
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    #[\ReturnTypeWillChange]
    public function read($id) { $raw = @file_get_contents($this->path($id)); return $raw === false ? '' : (string)substr($raw, strlen(BIN_GUARD)); }
    public function write($id, $data): bool {
        $f = $this->path($id);
        if ($data === '' && !is_file($f)) return true; // keine leeren Sitzungen für Besucher ohne Anmeldung anlegen
        return @file_put_contents("$f.tmp", BIN_GUARD . $data) !== false && @rename("$f.tmp", $f);
    }
    public function destroy($id): bool { @unlink($this->path($id)); return true; }
    public function validateId($id): bool { return is_file($this->path($id)); }
    public function updateTimestamp($id, $data): bool { $f = $this->path($id); return !is_file($f) || @touch($f); }
    #[\ReturnTypeWillChange]
    public function gc($max) { $n = 0; foreach (glob($this->dir . '/sess_*') ?: [] as $f) if (filemtime($f) < time() - $max && @unlink($f)) $n++; return $n; }
}


$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) fail(500, 'config.php fehlt – bitte config.sample.php nach config.php kopieren und Passwörter eintragen.');
$cfg = require $cfgFile;
$USERS = (array)($cfg['users'] ?? []);
// Admins sehen den Änderungsverlauf und können die Markierung von Änderungen ausschalten (Standard: vogele)
$ADMINS = array_map('strtolower', (array)($cfg['admins'] ?? ['vogele']));
foreach ($USERS as $u => $pw) if (strlen((string)$pw) < 10 || stripos((string)$pw, 'PASSWORT') !== false) fail(500, "In config.php ist für \"$u\" noch kein Passwort (mind. 10 Zeichen) eingetragen.");
if (!$USERS) fail(500, 'In config.php sind keine Benutzer eingetragen.');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
// Nur über HTTPS (lokal zum Testen auch über http://localhost)
$local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$https && !$local && ($cfg['require_https'] ?? true)) fail(403, 'Der Editor ist nur über https:// erreichbar.');
if ($https) header('Strict-Transport-Security: max-age=31536000');

$sessDir = __DIR__ . '/data/sessions';
if (!is_dir($sessDir)) @mkdir($sessDir, 0770, true);
if (is_dir($sessDir) && is_writable($sessDir)) session_set_save_handler(new GuardedSessions($sessDir), true);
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
if (!is_file("$DATA/.guarded-v2")) {
    $ml = fopen("$DATA/.lock", 'c');
    if ($ml && flock($ml, LOCK_EX)) { migrateFiles(); @touch("$DATA/.guarded-v2"); flock($ml, LOCK_UN); }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'state') out(['pages' => readGuarded("$DATA/base.php", []), 'edits' => objEdits(readEdits()), 'now' => now(), 'user' => $USER, 'admin' => $IS_ADMIN]);
    if ($action === 'history' && !$IS_ADMIN) fail(403, 'Nur für Admins.');
    if ($action === 'history') out(['entries' => readHistory((int)($_GET['limit'] ?? 300))]);
    if ($action === 'file') {
        $fid = (string)($_GET['id'] ?? '');
        $e = readEdits(); $meta = null;
        foreach ($e['files'] as $list) foreach ($list as $f) if ($f['id'] === $fid) $meta = $f;
        if (!$meta || !preg_match('/^[a-f0-9]{24}$/', $fid)) fail(404, 'Datei nicht gefunden');
        $path = "$DATA/files/$fid.php"; $skip = strlen(BIN_GUARD);
        if (!is_file($path)) { $path = "$DATA/files/$fid"; $skip = 0; } // alte Ablage ohne Guard
        if (!is_file($path)) fail(404, 'Datei nicht gefunden');
        $ext = strtolower(pathinfo($meta['name'], PATHINFO_EXTENSION));
        $img = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
        header_remove('Content-Type');
        header('Content-Type: ' . (FILE_TYPES[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . (filesize($path) - $skip));
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        $fn = str_replace(['"', '\\', "\r", "\n"], '', $meta['name']);
        header(($img && !isset($_GET['download']) ? 'Content-Disposition: inline' : 'Content-Disposition: attachment') . '; filename="' . $fn . '"; filename*=UTF-8\'\'' . rawurlencode($meta['name']));
        $fh = fopen($path, 'rb'); fseek($fh, $skip); fpassthru($fh); fclose($fh);
        exit;
    }
    fail(400, 'Unbekannte Aktion');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Nur GET und POST');

$in = $action === 'upload' ? $_POST : json_decode((string)file_get_contents('php://input'), true);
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
$pageIds = array_column($base, 'id');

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
        break;
    }
    case 'delete': {
        $id = (string)($in['id'] ?? '');
        if (!isset($edits['added'][$id])) fail(404, 'Nur selbst hinzugefügte Blöcke können gelöscht werden');
        $cur = $edits['added'][$id];
        unset($edits['added'][$id]);
        logIt('delete', $id, $cur['page'], $cur['label'], $cur['text'], '', $by);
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
        if (!is_uploaded_file($up['tmp_name']) || !writeBinGuarded("$DATA/files/$fid.php", $up['tmp_name'])) fail(500, 'Datei konnte nicht gespeichert werden.');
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
        @rename("$DATA/files/$fid.php", "$DATA/files/$fid.deleted.php");
        $blk = $baseBlocks[$id] ?? ($edits['added'][$id] ?? ['page' => '', 'label' => $id]);
        logIt('unattach', $id, $blk['page'], $blk['label'], $gone['name'], '', $by);
        break;
    }
    default: fail(400, 'Unbekannte Aktion');
}
writeGuarded("$DATA/edits.php", objEdits($edits));
flock($lock, LOCK_UN);
out(['ok' => true, 'edits' => objEdits($edits), 'now' => now()]);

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
    foreach (['base.php', 'edits.php', 'history.php'] as $f) if (is_file("$DATA/$f")) @copy("$DATA/$f", "$dir/$f");
    $all = glob("$DATA/backups/*", GLOB_ONLYDIR) ?: [];
    sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - 60)) as $old) {
        foreach (glob("$old/*") ?: [] as $f) @unlink($f);
        @rmdir($old);
    }
}
/* Anhänge mit Guard-Kopf speichern: data/files/<id>.php */
function writeBinGuarded(string $dest, string $src): bool {
    $in = @fopen($src, 'rb'); if (!$in) return false;
    $tmp = "$dest.tmp"; $out = @fopen($tmp, 'wb');
    if (!$out) { fclose($in); return false; }
    $ok = fwrite($out, BIN_GUARD) !== false && stream_copy_to_stream($in, $out) !== false;
    fclose($in); fclose($out);
    if (!$ok || !rename($tmp, $dest)) { @unlink($tmp); return false; }
    return true;
}
/* Einmalige Umstellung: Anhänge aus der alten Ablage (ohne Guard) in geschützte .php-Dateien
 * überführen und alte Sitzungsdateien ohne Guard entfernen. */
function migrateFiles(): void {
    global $DATA;
    foreach (glob("$DATA/files/*") ?: [] as $f) {
        if (!preg_match('/^([a-f0-9]{24})(\.deleted)?$/', basename($f), $m)) continue;
        if (writeBinGuarded("$DATA/files/{$m[1]}" . ($m[2] ?? '') . '.php', $f)) @unlink($f);
    }
    foreach (glob("$DATA/sessions/sess_*") ?: [] as $f) if (substr($f, -4) !== '.php') @unlink($f);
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
