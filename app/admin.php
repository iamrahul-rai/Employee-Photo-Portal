<?php
declare(strict_types=1);

function add_employee(array $d): array {
    $pw = temp_password();
    q("INSERT INTO users(username,password,role,name,department,designation,email,phone) VALUES(?,?,'employee',?,?,?,?,?)",
      [$d['employee_id'], password_hash($pw, PASSWORD_DEFAULT), $d['name'], $d['department'] ?? '',
       $d['designation'] ?? '', $d['email'] ?? '', $d['phone'] ?? '']);
    return [$d['employee_id'], $d['name'], $pw];
}

function import_csv(string $path): array {
    $fh = fopen($path, 'r');
    $head = fgetcsv($fh, null, ',', '"', '') ?: [];
    $head = array_map(fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$x))), $head);
    if (!in_array('employee_id', $head, true) || !in_array('name', $head, true))
        return [[], ['The first row must contain employee_id and name']];
    $made = []; $skipped = []; $line = 1;
    db()->beginTransaction();
    while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
        $line++;
        if ($row === [null]) continue;
        $d = array_combine($head, array_map(fn($x) => trim((string)$x), array_slice(array_pad($row, count($head), ''), 0, count($head))));
        if (!valid_id($d['employee_id']) || $d['name'] === '') { $skipped[] = "Row $line: bad employee_id or empty name"; continue; }
        if (q('SELECT 1 FROM users WHERE username=?', [$d['employee_id']])->fetch()) { $skipped[] = "Row $line: {$d['employee_id']} already exists"; continue; }
        $made[] = add_employee($d);
    }
    db()->commit();
    return [$made, $skipped];
}

function handle_admin(string $p, bool $isPost, array $u): void {
    set_time_limit(600);

    if ($p === 'import' && $isPost) {
        $f = $_FILES['csv'] ?? [];
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) go('bulk', 'Choose a CSV file');
        [$made, $skipped] = import_csv($f['tmp_name']);
        record('bulk import', '', count($made) . ' added, ' . count($skipped) . ' skipped');
        if ($made) $_SESSION['creds'] = array_merge($_SESSION['creds'] ?? [], $made);
        $_SESSION['skipped'] = $skipped;
        go('bulk', count($made) . ' employees added, ' . count($skipped) . ' rows skipped');
    }
    if ($p === 'bulkphoto' && $isPost) { // one photo per request, so 200 or 2000 files both work
        header('Content-Type: application/json');
        $f = $_FILES['photo'] ?? [];
        $id = pathinfo((string)($f['name'] ?? ''), PATHINFO_FILENAME);
        $r = q("SELECT * FROM users WHERE username=? AND role='employee'", [$id])->fetch();
        if (post('consent') !== '1') $err = 'Consent not confirmed';
        elseif (!$r) $err = 'No employee with ID "' . $id . '"';
        else $err = save_photo($r, $f, 'approved');
        if (!$err) record('photo uploaded (bulk)', $r['username']);
        echo json_encode(['ok' => !$err, 'error' => $err]); exit;
    }
    if ($p === 'creds' && $isPost) {
        if (empty($_SESSION['creds'])) go('bulk', 'No new logins to download');
        $rows = array_merge([['employee_id', 'name', 'temporary_password']], $_SESSION['creds']);
        unset($_SESSION['creds']);
        record('login list downloaded');
        send_csv('employee-logins.csv', $rows);
    }
    if ($p === 'add' && $isPost) {
        $d = [];
        foreach (['employee_id','name','department','designation','email','phone'] as $k) $d[$k] = post($k);
        if (!valid_id($d['employee_id']) || $d['name'] === '') go('bulk', 'Enter a valid employee ID and name');
        if (q('SELECT 1 FROM users WHERE username=?', [$d['employee_id']])->fetch()) go('bulk', 'That ID already exists');
        $_SESSION['creds'][] = add_employee($d);
        record('employee added', $d['employee_id']);
        go('bulk', 'Employee added. Download the login list below.');
    }
    if ($p === 'act' && $isPost) {
        $r = q("SELECT * FROM users WHERE id=? AND role='employee'", [(int)post('id')])->fetch();
        if (!$r) go('home', 'Employee not found');
        $do = post('do'); $msg = 'Done';
        if (($do === 'approve' || $do === 'reject') && $r['photo']) {
            q('UPDATE users SET status=? WHERE id=?', [$do === 'approve' ? 'approved' : 'rejected', $r['id']]);
            record("photo {$do}d", $r['username']); $msg = "{$r['username']}: photo {$do}d";
        } elseif ($do === 'reset') {
            $pw = temp_password();
            q('UPDATE users SET password=?, must_change=1, fails=0, locked_until=0 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $r['id']]);
            $_SESSION['creds'][] = [$r['username'], $r['name'], $pw];
            record('password reset', $r['username']); go('bulk', 'Password reset. Download the login list below.');
        } elseif ($do === 'toggle') {
            q('UPDATE users SET active=1-active WHERE id=?', [$r['id']]);
            record($r['active'] ? 'account disabled' : 'account enabled', $r['username']);
        } elseif ($do === 'delete') {
            if ($r['photo']) @unlink(STORAGE . '/photos/' . basename($r['photo']));
            q('DELETE FROM users WHERE id=?', [$r['id']]);
            record('employee deleted', $r['username']); $msg = "{$r['username']} deleted";
        }
        go('home', $msg);
    }
    if ($p === 'export' && $isPost) {
        $rows = [['employee_id','name','department','designation','email','phone','photo_status','consent_at','active']];
        foreach (q("SELECT * FROM users WHERE role='employee' ORDER BY username") as $r)
            $rows[] = [$r['username'],$r['name'],$r['department'],$r['designation'],$r['email'],$r['phone'],$r['status'],$r['consent_at'],$r['active']];
        record('data exported');
        send_csv('employees.csv', $rows);
    }
    if ($p === 'zip' && $isPost) {
        if (!class_exists('ZipArchive')) go('home', 'Turn on the PHP "zip" extension to use this');
        $tmp = tempnam(STORAGE, 'zip'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE); $n = 0;
        foreach (q("SELECT username,photo FROM users WHERE status='approved' AND photo IS NOT NULL") as $r) {
            $file = STORAGE . '/photos/' . basename($r['photo']);
            if (is_file($file)) { $z->addFile($file, $r['username'] . '.jpg'); $n++; }
        }
        $z->close();
        if (!$n) { @unlink($tmp); go('home', 'No approved photos yet'); }
        record('photos downloaded', '', "$n files");
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="approved-photos.zip"');
        readfile($tmp); unlink($tmp); exit;
    }
    if ($p === 'bulk') view_bulk($u);
    elseif ($p === 'activity') view_activity($u);
    else view_admin($u);
}
