<?php
declare(strict_types=1);
const STORAGE = __DIR__ . '/../storage';
const MAX_BYTES = 5 * 1024 * 1024;

date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

function db(): PDO {
    static $db;
    if ($db) return $db;
    if (!is_dir(STORAGE . '/photos')) mkdir(STORAGE . '/photos', 0750, true);
    $db = new PDO('sqlite:' . STORAGE . '/portal.db', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec("CREATE TABLE IF NOT EXISTS users(
        id INTEGER PRIMARY KEY, username TEXT UNIQUE COLLATE NOCASE NOT NULL, password TEXT NOT NULL,
        role TEXT NOT NULL, name TEXT NOT NULL, department TEXT DEFAULT '', designation TEXT DEFAULT '',
        email TEXT DEFAULT '', phone TEXT DEFAULT '', photo TEXT, status TEXT DEFAULT 'missing',
        consent_at TEXT, must_change INTEGER DEFAULT 1, active INTEGER DEFAULT 1,
        fails INTEGER DEFAULT 0, locked_until INTEGER DEFAULT 0)");
    $db->exec("CREATE TABLE IF NOT EXISTS activity(
        id INTEGER PRIMARY KEY, at TEXT, actor TEXT, action TEXT, target TEXT, detail TEXT, ip TEXT)");
    return $db;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }
function go(string $page, string $msg = ''): never {
    if ($msg !== '') $_SESSION['flash'] = $msg;
    header('Location: index.php?p=' . $page); exit;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function tok(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function me(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $u = q('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']])->fetch();
    // A password change or reset ends older sessions
    return ($u && hash_equals($_SESSION['ph'] ?? '', hash('sha256', $u['password']))) ? $u : null;
}
function sign_in(array $u): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $u['id'];
    $_SESSION['ph'] = hash('sha256', $u['password']);
}
function record(string $action, string $target = '', string $detail = '', ?string $actor = null): void {
    q('INSERT INTO activity(at,actor,action,target,detail,ip) VALUES(?,?,?,?,?,?)',
      [date('Y-m-d H:i:s'), $actor ?? (me()['username'] ?? 'system'), $action, $target, $detail, $_SERVER['REMOTE_ADDR'] ?? '']);
}
function temp_password(): string {
    $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; $p = '';
    for ($i = 0; $i < 10; $i++) $p .= $a[random_int(0, strlen($a) - 1)];
    return $p;
}
function valid_id(string $id): bool { return (bool)preg_match('/^[A-Za-z0-9_-]{2,30}$/', $id); }
function cell($v): string { $v = (string)$v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; } // stop Excel formulas
function send_csv(string $file, array $rows): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store');
    $o = fopen('php://output', 'w');
    foreach ($rows as $r) fputcsv($o, array_map('cell', $r), ',', '"', '');
    exit;
}
/** Validates, strips metadata, resizes and stores an image. Returns error text or null. */
function save_photo(array $user, array $f, string $status): ?string {
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) return 'Upload failed (the file may be larger than the server limit)';
    if ($f['size'] > MAX_BYTES) return 'File is larger than 5 MB';
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) return 'Only JPG or PNG images are allowed';
    [$w, $ht] = $info;
    if ($w < 200 || $ht < 200) return 'Photo must be at least 200 x 200 pixels';
    if ($w * $ht > 25000000) return 'Photo dimensions are too large (maximum 25 megapixels)';
    @ini_set('memory_limit', '256M');
    $src = @imagecreatefromstring(file_get_contents($f['tmp_name']));
    if (!$src) return 'The image is damaged';
    $scale = min(1, 1000 / max($w, $ht));
    $img = imagecreatetruecolor((int)round($w * $scale), (int)round($ht * $scale));
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    imagecopyresampled($img, $src, 0, 0, 0, 0, imagesx($img), imagesy($img), $w, $ht);
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { // phone rotation
        $o = @exif_read_data($f['tmp_name'])['Orientation'] ?? 1;
        $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($deg) $img = imagerotate($img, $deg, 0);
    }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!imagejpeg($img, STORAGE . "/photos/$name", 88)) return 'Could not save. Check folder permissions';
    if ($user['photo']) @unlink(STORAGE . '/photos/' . basename($user['photo']));
    q('UPDATE users SET photo=?, status=?, consent_at=? WHERE id=?', [$name, $status, date('Y-m-d H:i:s'), $user['id']]);
    return null;
}
