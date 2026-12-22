<?php
declare(strict_types=1);
require __DIR__ . '/../app/lib.php';
require __DIR__ . '/../app/views.php';

$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && !hash_equals(csrf(), post('csrf'))) {
    http_response_code(400);
    exit('Session expired or the upload was too large. Go back, reload the page and try again.');
}

// ---------- First run: create the admin account ----------
if (!q("SELECT COUNT(*) c FROM users WHERE role='admin'")->fetch()['c']) {
    $keyFile = STORAGE . '/setup_key.txt';
    if (!is_file($keyFile)) file_put_contents($keyFile, bin2hex(random_bytes(8)));
    $err = '';
    if ($isPost) {
        $id = post('username'); $pw = post('password');
        if (!hash_equals(trim(file_get_contents($keyFile)), post('key'))) $err = 'Wrong setup key';
        elseif (!valid_id($id)) $err = 'Admin ID: 2-30 letters, numbers, - or _';
        elseif (strlen($pw) < 10) $err = 'Password needs at least 10 characters';
        else {
            q("INSERT INTO users(username,password,role,name,must_change) VALUES(?,?,'admin','Administrator',0)",
              [$id, password_hash($pw, PASSWORD_DEFAULT)]);
            unlink($keyFile);
            record('admin created', $id, '', $id);
            go('login', 'Admin account created. Please sign in.');
        }
    }
    view_setup($err); exit;
}

$u = me();
if ($p === 'logout' && $isPost) { record('logout'); $_SESSION = []; session_destroy(); header('Location: index.php'); exit; }

if (!$u) {
    $err = '';
    if ($p === 'login' && $isPost) {
        $r = q('SELECT * FROM users WHERE username=?', [post('username')])->fetch();
        if ($r && $r['locked_until'] > time()) $err = 'Too many attempts. Try again in 15 minutes.';
        elseif ($r && $r['active'] && password_verify(post('password'), $r['password'])) {
            q('UPDATE users SET fails=0, locked_until=0 WHERE id=?', [$r['id']]);
            sign_in($r); record('login', '', '', $r['username']); go('home');
        } else {
            if ($r) {
                $n = $r['fails'] + 1;
                q('UPDATE users SET fails=?, locked_until=? WHERE id=?', [$n >= 5 ? 0 : $n, $n >= 5 ? time() + 900 : 0, $r['id']]);
            }
            record('failed login', post('username'), '', 'guest');
            $err = 'Wrong user ID or password';
        }
    }
    view_login($err); exit;
}

// ---------- Forced password change ----------
if ($u['must_change'] || $p === 'password') {
    $err = '';
    if ($isPost && $p === 'password') {
        $pw = post('password');
        if (!password_verify(post('current'), $u['password'])) $err = 'Current password is wrong';
        elseif (strlen($pw) < 8) $err = 'New password needs at least 8 characters';
        elseif ($pw !== post('confirm')) $err = 'New passwords do not match';
        elseif ($pw === post('current')) $err = 'Choose a different password';
        else {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            q('UPDATE users SET password=?, must_change=0 WHERE id=?', [$hash, $u['id']]);
            sign_in(['id' => $u['id'], 'password' => $hash]);
            record('password changed'); go('home', 'Password changed');
        }
    }
    view_password($u, $err); exit;
}

// ---------- Photos are only served through this check ----------
if ($p === 'photo') {
    $id = (int)($_GET['id'] ?? 0);
    if ($u['role'] !== 'admin' && $id !== (int)$u['id']) { http_response_code(403); exit; }
    $r = q('SELECT photo FROM users WHERE id=?', [$id])->fetch();
    $file = STORAGE . '/photos/' . basename((string)($r['photo'] ?? ''));
    if (empty($r['photo']) || !is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=60');
    readfile($file); exit;
}

// ---------- Employee ----------
if ($u['role'] !== 'admin') {
    if ($p === 'upload' && $isPost) {
        if (!post('consent')) go('home', 'Please tick the consent box');
        $err = save_photo($u, $_FILES['photo'] ?? [], 'pending');
        if (!$err) record('photo uploaded', $u['username']);
        go('home', $err ?? 'Photo submitted for approval');
    }
    view_employee($u); exit;
}

// ---------- Admin ----------
require __DIR__ . '/../app/admin.php';
handle_admin($p, $isPost, $u);
