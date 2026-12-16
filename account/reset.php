<?php
// Forgot password: email a one-time link (valid 1 hour), then set a new password.
require __DIR__ . '/../inc/bootstrap.php';
header('Referrer-Policy: no-referrer'); // keep the token out of other sites' logs

const RESET_TTL = 3600;
$err = null;
$sent = false;
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');

// Look up an unused, unexpired reset by its token. Only the token's hash is stored.
function find_reset(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $s = db()->prepare('SELECT r.id, r.user_id, u.email, u.role FROM password_resets r JOIN users u ON u.id=r.user_id
                        WHERE r.token_hash=? AND r.used_at IS NULL AND r.expires_at > ?');
    $s->execute([hash('sha256', $token), time()]);
    return $s->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';

    if ($act === 'request') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Enter a valid email address.';
        } else {
            // Same answer whether or not the account exists, so the form can't be used to find customers.
            $sent = true;
            if (!rate_limited('reset', $email, 3)) {
                $s = db()->prepare('SELECT id FROM users WHERE email=?'); $s->execute([$email]);
                if ($uid = $s->fetchColumn()) {
                    db()->prepare('DELETE FROM password_resets WHERE user_id=? OR expires_at < ?')->execute([$uid, time()]);
                    $raw = bin2hex(random_bytes(32));
                    db()->prepare('INSERT INTO password_resets(user_id, token_hash, expires_at) VALUES(?,?,?)')
                        ->execute([$uid, hash('sha256', $raw), time() + RESET_TTL]);
                    send_mail($email, 'Reset your Velvet Drop password',
                        "Someone (hopefully you) asked to reset the password for your Velvet Drop account.\n\n"
                        . "Choose a new password here (the link works once and expires in 1 hour):\n"
                        . cfg('site_url') . '/account/reset.php?token=' . $raw . "\n\n"
                        . "If you didn't ask for this, you can ignore this email. Your password won't change.\n");
                }
            }
        }
    } elseif ($act === 'set') {
        $r = find_reset($token);
        $pass = (string)($_POST['password'] ?? '');
        if (!$r) $err = 'This reset link has expired or was already used. Request a new one below.';
        elseif (strlen($pass) < 8) $err = 'Use a password of at least 8 characters.';
        elseif ($pass !== (string)($_POST['confirm'] ?? '')) $err = 'The two passwords don\'t match.';
        else {
            db()->prepare('UPDATE users SET pass=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $r['user_id']]);
            db()->prepare('UPDATE password_resets SET used_at=? WHERE user_id=? AND used_at IS NULL')->execute([time(), $r['user_id']]);
            send_mail($r['email'], 'Your Velvet Drop password was changed',
                "Your Velvet Drop password was just changed. If this wasn't you, reply to this email right away.\n");
            login_user((int)$r['user_id']);
            flash('Your password has been updated and you\'re signed in.');
            redirect($r['role'] === 'admin' ? '/admin/' : '/account/');
        }
    }
}

// ---------- page ----------
$reset = $token !== '' ? find_reset($token) : null;
page_start('Reset password');
echo '<div class="auth">';

if ($reset) {
    echo '<h1>Choose a new password</h1><p class="muted">For ' . h($reset['email']) . '</p>';
    if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
    echo '<form method="post" class="card">' . csrf_field()
       . '<input type="hidden" name="action" value="set"><input type="hidden" name="token" value="' . h($token) . '">'
       . '<input type="email" name="email" value="' . h($reset['email']) . '" autocomplete="username" hidden>'
       . '<label for="password">New password</label><input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">'
       . '<label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" required minlength="8" autocomplete="new-password">'
       . '<button class="btn" style="width:100%">Save new password</button></form>';
} elseif ($sent) {
    echo '<h1>Check your email</h1>'
       . '<p class="flash" role="status">If an account exists for that email, we\'ve sent a link to reset your password. It expires in 1 hour.</p>'
       . '<p class="muted">Don\'t see it? Check your spam or junk folder, or <a href="/account/reset.php">try again</a>.</p>'
       . '<p><a href="/account/">Back to sign in</a></p>';
} else {
    echo '<h1>Forgot your password?</h1>';
    if ($token !== '' || $err) echo '<p class="err" role="alert">' . h($err ?: 'This reset link has expired or was already used. Request a new one below.') . '</p>';
    echo '<p class="muted">Enter the email you use for Velvet Drop and we\'ll send you a link to choose a new password.</p>'
       . '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="request">'
       . '<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email" value="' . h($_POST['email'] ?? '') . '">'
       . '<button class="btn" style="width:100%">Send reset link</button></form>'
       . '<p><a href="/account/">Back to sign in</a></p>';
}

echo '</div>';
page_end();
