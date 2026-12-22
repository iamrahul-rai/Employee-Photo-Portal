<?php
declare(strict_types=1);

function top(string $title, ?array $u = null): void {
    $flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($title)?> - Employee Photo Portal</title><link rel="stylesheet" href="style.css"></head><body>
<header><b>Employee Photo Portal</b>
<?php if ($u): ?><nav>
<?php if ($u['role'] === 'admin' && !$u['must_change']): ?><a href="index.php">Employees</a><a href="index.php?p=bulk">Add / Bulk upload</a><a href="index.php?p=activity">Activity</a><?php endif ?>
<a href="index.php?p=password">Password</a>
<form method="post" action="index.php?p=logout"><?=tok()?><button class="link">Logout (<?=h($u['username'])?>)</button></form></nav><?php endif ?>
</header><main><?php if ($flash): ?><p class="flash"><?=h($flash)?></p><?php endif ?>
<?php }
function bottom(): void { echo '</main></body></html>'; }
function err(string $e): void { if ($e) echo '<p class="flash bad">' . h($e) . '</p>'; }

function view_setup(string $e): void { top('Setup'); ?>
<form class="card narrow" method="post"><?=tok()?><h1>Create admin account</h1><?php err($e) ?>
<p>Open the file <code>storage/setup_key.txt</code> on your server and copy the key.</p>
<label>Setup key<input name="key" required></label>
<label>Admin user ID<input name="username" value="admin" required></label>
<label>Password (10+ characters)<input type="password" name="password" required autocomplete="new-password"></label>
<button>Create admin</button></form><?php bottom(); }

function view_login(string $e): void { top('Sign in'); ?>
<form class="card narrow" method="post" action="index.php?p=login"><?=tok()?><h1>Sign in</h1><?php err($e) ?>
<label>User ID<input name="username" required autofocus autocomplete="username"></label>
<label>Password<input type="password" name="password" required autocomplete="current-password"></label>
<button>Sign in</button></form><?php bottom(); }

function view_password(array $u, string $e): void { top('Password', $u); ?>
<form class="card narrow" method="post" action="index.php?p=password"><?=tok()?><h1>Change password</h1><?php err($e) ?>
<label>Current password<input type="password" name="current" required></label>
<label>New password (8+ characters)<input type="password" name="password" required></label>
<label>Repeat new password<input type="password" name="confirm" required></label>
<button>Save</button></form><?php bottom(); }

function log_table(array $rows): void { ?>
<div class="scroll"><table><tr><th>Time</th><th>User</th><th>Action</th><th>Employee</th><th>Detail</th></tr>
<?php foreach ($rows as $a): ?><tr><td><?=h($a['at'])?></td><td><?=h($a['actor'])?></td><td><?=h($a['action'])?></td><td><?=h($a['target'])?></td><td><?=h($a['detail'])?></td></tr><?php endforeach ?>
</table></div><?php }

function view_employee(array $u): void { top('My photo', $u); ?>
<section class="card"><h1><?=h($u['name'])?></h1>
<p><?=h(implode(' · ', array_filter([$u['username'], $u['department'], $u['designation'], $u['email'], $u['phone']])))?></p>
<?php if ($u['photo']): ?><img class="big" src="index.php?p=photo&amp;id=<?=(int)$u['id']?>" alt="Your photo"><?php endif ?>
<p>Status: <span class="tag <?=h($u['status'])?>"><?=h($u['status'])?></span></p>
<form method="post" action="index.php?p=upload" enctype="multipart/form-data"><?=tok()?>
<label>Photo (JPG or PNG, max 5 MB, clear front face)<input type="file" name="photo" accept="image/jpeg,image/png" required></label>
<label class="check"><input type="checkbox" name="consent" value="1" required> I agree to my employer storing this photo for employee identification and records.</label>
<button>Submit photo</button></form></section>
<h2>My activity</h2><?php log_table(q('SELECT * FROM activity WHERE actor=? OR target=? ORDER BY id DESC LIMIT 20', [$u['username'], $u['username']])->fetchAll()); bottom(); }

function view_admin(array $u): void {
    top('Employees', $u);
    $s = is_string($_GET['s'] ?? null) ? trim($_GET['s']) : '';
    $st = is_string($_GET['st'] ?? null) ? $_GET['st'] : '';
    $where = "role='employee'"; $a = [];
    if ($s !== '') { $where .= ' AND (username LIKE ? OR name LIKE ? OR department LIKE ?)'; array_push($a, "%$s%", "%$s%", "%$s%"); }
    if ($st !== '') { $where .= ' AND status=?'; $a[] = $st; }
    $total = (int)q("SELECT COUNT(*) c FROM users WHERE $where", $a)->fetch()['c'];
    $pages = max(1, (int)ceil($total / 50)); $pg = min($pages, max(1, (int)($_GET['pg'] ?? 1)));
    $c = q("SELECT status, COUNT(*) c FROM users WHERE role='employee' GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR); ?>
<div class="stats"><div><b><?=array_sum($c)?></b>Employees</div><?php foreach (['approved','pending','rejected','missing'] as $k): ?><div><b><?=(int)($c[$k] ?? 0)?></b><?=ucfirst($k)?></div><?php endforeach ?></div>
<div class="bar"><form><input name="s" value="<?=h($s)?>" placeholder="Search ID, name, department">
<select name="st"><option value="">All statuses</option><?php foreach (['approved','pending','rejected','missing'] as $k): ?><option <?=$st===$k?'selected':''?>><?=$k?></option><?php endforeach ?></select><button>Search</button></form>
<form method="post" action="index.php?p=export"><?=tok()?><button>Export data (CSV)</button></form>
<form method="post" action="index.php?p=zip"><?=tok()?><button>Download approved photos (ZIP)</button></form></div>
<div class="scroll"><table><tr><th>Photo</th><th>ID</th><th>Name</th><th>Department</th><th>Contact</th><th>Status</th><th>Actions</th></tr>
<?php foreach (q("SELECT * FROM users WHERE $where ORDER BY username LIMIT 50 OFFSET " . (($pg-1)*50), $a) as $r): ?>
<tr><td><?php if ($r['photo']): ?><a href="index.php?p=photo&amp;id=<?=(int)$r['id']?>" target="_blank"><img loading="lazy" width="48" height="48" src="index.php?p=photo&amp;id=<?=(int)$r['id']?>" alt=""></a><?php endif ?></td>
<td><?=h($r['username'])?></td><td><?=h($r['name'])?><br><small><?=h($r['designation'])?></small></td><td><?=h($r['department'])?></td>
<td><small><?=h($r['email'])?><br><?=h($r['phone'])?></small></td>
<td><span class="tag <?=h($r['status'])?>"><?=h($r['status'])?></span><?=$r['active'] ? '' : ' <span class="tag rejected">disabled</span>'?></td>
<td><form method="post" action="index.php?p=act" class="acts"><?=tok()?><input type="hidden" name="id" value="<?=(int)$r['id']?>">
<?php if ($r['photo']): ?><button name="do" value="approve">Approve</button><button name="do" value="reject">Reject</button><?php endif ?>
<button name="do" value="reset">Reset password</button><button name="do" value="toggle"><?=$r['active']?'Disable':'Enable'?></button>
<button name="do" value="delete" class="danger" onclick="return confirm('Delete this employee and photo permanently?')">Delete</button></form></td></tr>
<?php endforeach ?></table></div>
<p>Page <?=$pg?> of <?=$pages?>
<?php $link = fn($n) => 'index.php?' . http_build_query(['s'=>$s,'st'=>$st,'pg'=>$n]); ?>
<?php if ($pg > 1): ?><a href="<?=h($link($pg-1))?>">Previous</a><?php endif ?> <?php if ($pg < $pages): ?><a href="<?=h($link($pg+1))?>">Next</a><?php endif ?></p>
<?php bottom(); }

function view_bulk(array $u): void { top('Bulk upload', $u); $skipped = $_SESSION['skipped'] ?? []; unset($_SESSION['skipped']); ?>
<section class="card"><h2>Step 1: Import employee data (CSV)</h2>
<p>Columns: <code>employee_id,name,department,designation,email,phone</code>. A login is created for every row.</p>
<form method="post" action="index.php?p=import" enctype="multipart/form-data"><?=tok()?><input type="file" name="csv" accept=".csv" required><button>Import</button></form>
<?php if ($skipped): ?><details open><summary>Skipped rows</summary><ul><?php foreach ($skipped as $x): ?><li><?=h($x)?></li><?php endforeach ?></ul></details><?php endif ?>
<?php if (!empty($_SESSION['creds'])): ?><form method="post" action="index.php?p=creds" class="flash"><?=tok()?>
<b><?=count($_SESSION['creds'])?> new login(s) waiting.</b> Download now: passwords are shown only once and are lost when you log out.
<button>Download login list</button></form><?php endif ?></section>
<section class="card"><h2>Step 2: Upload photos (200+ at once)</h2>
<p>Name each file with the employee ID, for example <code>EMP001.jpg</code>. Then select all files together.</p>
<input type="file" id="files" multiple accept="image/jpeg,image/png">
<label class="check"><input type="checkbox" id="consent"> I confirm these employees have consented to their photos being stored.</label>
<button id="start" data-csrf="<?=h(csrf())?>">Upload all</button>
<progress id="bar" value="0" max="1"></progress><p id="state"></p><ul id="errors"></ul></section>
<section class="card"><h2>Add one employee</h2><form method="post" action="index.php?p=add" class="grid"><?=tok()?>
<?php foreach (['employee_id'=>'Employee ID','name'=>'Name','department'=>'Department','designation'=>'Designation','email'=>'Email','phone'=>'Phone'] as $k=>$l): ?>
<label><?=$l?><input name="<?=$k?>" <?=in_array($k,['employee_id','name'])?'required':''?>></label><?php endforeach ?><button>Add</button></form></section>
<script src="bulk.js"></script><?php bottom(); }

function view_activity(array $u): void { top('Activity', $u);
    $pg = max(1, (int)($_GET['pg'] ?? 1));
    $rows = q('SELECT * FROM activity ORDER BY id DESC LIMIT 100 OFFSET ' . (($pg-1)*100))->fetchAll(); ?>
<h1>Activity log</h1><?php log_table($rows) ?>
<p><?php if ($pg > 1): ?><a href="index.php?p=activity&amp;pg=<?=$pg-1?>">Newer</a> <?php endif ?><?php if (count($rows) === 100): ?><a href="index.php?p=activity&amp;pg=<?=$pg+1?>">Older</a><?php endif ?></p>
<?php bottom(); }
