<?php
// One-time creation of the first admin account. Needs the setup code; disabled once any admin exists.
require __DIR__ . '/../inc/bootstrap.php';

$hasAdmin = (int)db()->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn() > 0;
if ($hasAdmin) { flash('Admin setup is already complete. Sign in below.'); redirect('/admin/'); }

$codeFile = __DIR__ . '/../inc/setup-code.hash';
$codeHash = is_file($codeFile) ? trim((string)file_get_contents($codeFile)) : (string)cfg('setup_code_hash');
$codeId = strtoupper(substr(hash('sha256', $codeHash), 0, 6));

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // accept the code with or without dashes, spaces or lower case
    $code = implode('-', str_split(preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_POST['code'] ?? ''))), 5));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if (throttled('setup')) $err = 'Too many attempts. Wait 15 minutes and try again.';
    elseif (!password_verify($code, $codeHash)) { note_failed_login('setup'); $err = 'That setup code is not correct.'; }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
    elseif (strlen($pass) < 12) $err = 'Use an admin password of at least 12 characters.';
    elseif ($pass !== ($_POST['password2'] ?? '')) $err = 'The two passwords do not match.';
    else {
        $s = db()->prepare('SELECT id FROM users WHERE email=?'); $s->execute([$email]);
        if ($id = $s->fetchColumn()) {
            db()->prepare("UPDATE users SET role='admin', pass=?, name=? WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT), trim((string)($_POST['name'] ?? '')), $id]);
        } else {
            db()->prepare("INSERT INTO users(email,name,pass,role) VALUES(?,?,?,'admin')")->execute([$email, trim((string)($_POST['name'] ?? '')), password_hash($pass, PASSWORD_DEFAULT)]);
            $id = db()->lastInsertId();
        }
        login_user((int)$id);
        flash('Your admin account is ready. This setup page is now switched off.');
        redirect('/admin/');
    }
}

page_start('Admin setup', 'admin');
echo '<div class="auth"><h1>Create your admin login</h1><p class="muted">Enter the one-time setup code, then choose the email and password you will use to sign in to the admin dashboard.</p>';
if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
echo '<form method="post" class="card">' . csrf_field()
   . '<label for="code">Setup code</label><input id="code" name="code" required autocomplete="off" placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXX">'
   . '<label for="name">Your name</label><input id="name" name="name" autocomplete="name">'
   . '<label for="email">Admin email</label><input id="email" name="email" type="email" required autocomplete="email">'
   . '<label for="pw">Password (12+ characters)</label><input id="pw" name="password" type="password" minlength="12" required autocomplete="new-password">'
   . '<label for="pw2">Repeat password</label><input id="pw2" name="password2" type="password" minlength="12" required autocomplete="new-password">'
   . '<button class="btn" style="width:100%">Create admin account</button><p class="small muted">Code ID ' . $codeId . '</p></form></div>';
page_end();
