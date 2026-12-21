<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
foreach (['config.php', 'secrets.php'] as $f) {
    // some hosts cache PHP files for a long time; always use the latest uploaded settings
    if (function_exists('opcache_invalidate') && is_file(__DIR__ . "/$f")) @opcache_invalidate(__DIR__ . "/$f", true);
}
$CFG = require __DIR__ . '/config.php';

// ---------- storage (SQLite in a folder the web server refuses to serve) ----------
function data_dir(): string {
    $d = APP_ROOT . '/data';
    if (!is_dir($d)) { mkdir($d, 0750, true); }
    if (!file_exists("$d/.htaccess")) {
        file_put_contents("$d/.htaccess", "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists("$d/index.html")) { file_put_contents("$d/index.html", ''); }
    return $d;
}

function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . data_dir() . '/velvetdrop.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL;');
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS users(
  id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL COLLATE NOCASE, name TEXT NOT NULL DEFAULT '',
  pass TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'customer', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS orders(
  id INTEGER PRIMARY KEY, number TEXT UNIQUE NOT NULL, user_id INTEGER NOT NULL REFERENCES users(id),
  status TEXT NOT NULL DEFAULT 'awaiting_payment', subtotal REAL NOT NULL, shipping REAL NOT NULL, total REAL NOT NULL,
  ship_name TEXT, ship_addr1 TEXT, ship_addr2 TEXT, ship_city TEXT, ship_state TEXT, ship_zip TEXT, ship_country TEXT, ship_phone TEXT,
  carrier TEXT, tracking TEXT, shipped_at TEXT, admin_note TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS order_items(
  id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  sku TEXT NOT NULL, name TEXT NOT NULL, price REAL NOT NULL, qty INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS conversations(
  id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE NOT NULL REFERENCES users(id),
  admin_unread INTEGER NOT NULL DEFAULT 0, cust_unread INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'open', updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS messages(
  id INTEGER PRIMARY KEY, conv_id INTEGER NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  sender TEXT NOT NULL, body TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS login_attempts(key TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS ix_orders_user ON orders(user_id);
CREATE INDEX IF NOT EXISTS ix_msg_conv ON messages(conv_id, id);
CREATE TABLE IF NOT EXISTS password_resets(
  id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT UNIQUE NOT NULL, expires_at INTEGER NOT NULL, used_at INTEGER);
CREATE TABLE IF NOT EXISTS favorites(user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, sku TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id, sku));
SQL);
    // later additions to the orders table
    $cols = array_column($pdo->query('PRAGMA table_info(orders)')->fetchAll(), 'name');
    foreach (['stripe_session' => 'TEXT', 'payment_ref' => 'TEXT', 'paid_at' => 'TEXT', 'discount' => 'REAL NOT NULL DEFAULT 0'] as $c => $t) {
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE orders ADD COLUMN $c $t");
    }
    $ucols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    foreach (['newsletter' => 'INTEGER NOT NULL DEFAULT 0', 'catalog_downloads' => 'INTEGER NOT NULL DEFAULT 0'] as $c => $t) {
        if (!in_array($c, $ucols, true)) $pdo->exec("ALTER TABLE users ADD COLUMN $c $t");
    }
    // proof of opt-in (Brevo requires active consent: an unticked box the member ticks themselves)
    if (!in_array('newsletter_at', $ucols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN newsletter_at TEXT');
        $pdo->exec('ALTER TABLE users ADD COLUMN newsletter_ip TEXT');
        $pdo->exec('UPDATE users SET newsletter=0'); // earlier sign-ups had no checkbox, so nobody counts as opted in
    }
    return $pdo;
}

// ---------- sessions ----------
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('vdsid');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function money(float $n): string { return '$' . number_format($n, 2); }
function cfg(string $k) { global $CFG; return $CFG[$k] ?? null; }
function redirect(string $to): never { header("Location: $to"); exit; }
function flash(?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) { http_response_code(400); exit('Your session expired. Go back, refresh the page and try again.'); }
}

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    static $u;
    if ($u === null) {
        $s = db()->prepare('SELECT id,email,name,role,created_at,newsletter FROM users WHERE id=?');
        $s->execute([$_SESSION['uid']]);
        $u = $s->fetch() ?: false;
    }
    return $u ?: null;
}
function login_user(int $id): void { session_regenerate_id(true); $_SESSION['uid'] = $id; }
function logout_user(): void { $_SESSION = []; session_regenerate_id(true); }

// 5 failed sign-ins per 15 minutes per IP + email
function throttled(string $email): bool {
    $k = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower($email));
    db()->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - 900]);
    $s = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE key=?'); $s->execute([$k]);
    return (int)$s->fetchColumn() >= 5;
}
// generic rate limit on the login_attempts table: $max actions per 15 minutes per IP + email + purpose
function rate_limited(string $purpose, string $email, int $max): bool {
    $k = hash('sha256', $purpose . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower(trim($email)));
    db()->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - 900]);
    $s = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE key=?'); $s->execute([$k]);
    if ((int)$s->fetchColumn() >= $max) return true;
    db()->prepare('INSERT INTO login_attempts(key,at) VALUES(?,?)')->execute([$k, time()]);
    return false;
}
function note_failed_login(string $email): void {
    $k = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower($email));
    db()->prepare('INSERT INTO login_attempts(key,at) VALUES(?,?)')->execute([$k, time()]);
}

function attempt_login(string $email, string $pass, ?string $role = null): ?string {
    if (throttled($email)) return 'Too many attempts. Wait 15 minutes and try again.';
    $s = db()->prepare('SELECT id,pass,role FROM users WHERE email=?'); $s->execute([trim($email)]);
    $u = $s->fetch();
    if (!$u || !password_verify($pass, $u['pass']) || ($role && $u['role'] !== $role)) {
        note_failed_login($email); return 'Email or password is incorrect.';
    }
    if (password_needs_rehash($u['pass'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET pass=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    }
    login_user((int)$u['id']);
    return null;
}

// ---------- catalog (prices always come from the server, never the browser) ----------
function catalog(): array {
    static $c;
    if ($c !== null) return $c;
    $c = [];
    foreach ([APP_ROOT . '/products.json', APP_ROOT . '/sample-products.json'] as $f) {
        if (is_file($f) && ($j = json_decode((string)file_get_contents($f), true))) {
            foreach ($j as $p) if (!empty($p['sku'])) $c[(string)$p['sku']] = $p;
            if ($c) break;
        }
    }
    return $c;
}

// ---------- Bundle & save ----------
function bundle_pct(int $distinct): int {
    $pct = 0;
    foreach ((array)cfg('bundle_tiers') as $min => $p) if ($distinct >= (int)$min) $pct = max($pct, (int)$p);
    return $pct;
}

// Percent off for regular (non-deal) items: Bundle & save + Big order bonus.
// Free-shipping deal items are already discounted and get no extra percentage.
function order_discount_pct(int $distinct, float $listSubtotal): int {
    $big = (array)cfg('big_order');
    return bundle_pct($distinct) + ($listSubtotal >= (float)($big['min'] ?? INF) ? (int)($big['pct'] ?? 0) : 0);
}

// ---------- orders & tracking ----------
const STATUSES = [
    'awaiting_payment' => 'Awaiting payment',
    'processing'       => 'Processing',
    'shipped'          => 'Shipped',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
];
const CARRIERS = ['USPS', 'UPS', 'FedEx', 'DHL', 'Other'];

function tracking_url(?string $carrier, ?string $num): ?string {
    if (!$num) return null;
    $n = rawurlencode(trim($num));
    return match ($carrier) {
        'USPS'  => "https://tools.usps.com/go/TrackConfirmAction?tLabels=$n",
        'UPS'   => "https://www.ups.com/track?tracknum=$n",
        'FedEx' => "https://www.fedex.com/fedextrack/?trknbr=$n",
        'DHL'   => "https://www.dhl.com/us-en/home/tracking/tracking-express.html?tracking-id=$n",
        default => null,
    };
}

function send_mail(string $to, string $subject, string $body, ?string $html = null): void {
    if (function_exists('brevo_send') && brevo_send($to, $subject, $body, $html)) return;
    $from = cfg('mail_from');
    $head = "From: " . cfg('store_name') . " <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\n";
    if ($html === null) { @mail($to, $subject, $body, $head . "Content-Type: text/plain; charset=UTF-8"); return; }
    $b = 'vd' . bin2hex(random_bytes(8));
    $msg = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
         . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--";
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $head . "Content-Type: multipart/alternative; boundary=\"$b\"");
}
// where store alerts (new orders, payments, support messages) go; set on the admin Email tab
function notify_email(): string {
    $v = function_exists('setting') ? setting('notify_email') : null;
    return $v && filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : cfg('mail_from');
}

// ---------- Stripe (keys live in inc/secrets.php on the server, written from GitHub secrets) ----------
function secret(string $k): ?string {
    static $s;
    if ($s === null) { $f = __DIR__ . '/secrets.php'; $s = is_file($f) ? (array)(require $f) : []; }
    return isset($s[$k]) && $s[$k] !== '' ? (string)$s[$k] : null;
}
function stripe_enabled(): bool { return (bool)secret('stripe_secret_key'); }

function stripe_api(string $method, string $path, array $params = []): array {
    $ch = curl_init('https://api.stripe.com/v1/' . $path . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_USERPWD => secret('stripe_secret_key') . ':',
        CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
    ]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params)); }
    $res = json_decode((string)curl_exec($ch), true) ?: ['error' => ['message' => curl_error($ch) ?: 'No response from Stripe']];
    curl_close($ch);
    return $res;
}

// Sends the shopper to Stripe's hosted payment page for an order. Returns the URL or null.
function stripe_checkout_url(array $o, string $email): ?string {
    $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$o['id']]);
    $p = [
        'mode' => 'payment',
        'customer_email' => $email,
        'client_reference_id' => $o['number'],
        'metadata[order_id]' => $o['id'],
        'payment_intent_data[metadata][order_number]' => $o['number'],
        'success_url' => cfg('site_url') . '/account/checkout.php?placed=' . rawurlencode($o['number']) . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => cfg('site_url') . '/account/?unpaid=' . rawurlencode($o['number']) . '#o' . rawurlencode($o['number']),
    ];
    $i = 0;
    foreach ($it->fetchAll() as $l) {
        $p["line_items[$i][quantity]"] = $l['qty'];
        $p["line_items[$i][price_data][currency]"] = strtolower(cfg('currency'));
        $p["line_items[$i][price_data][unit_amount]"] = (int)round($l['price'] * 100);
        $p["line_items[$i][price_data][product_data][name]"] = $l['name'];
        $i++;
    }
    if ((float)$o['shipping'] > 0) {
        $p["line_items[$i][quantity]"] = 1;
        $p["line_items[$i][price_data][currency]"] = strtolower(cfg('currency'));
        $p["line_items[$i][price_data][unit_amount]"] = (int)round($o['shipping'] * 100);
        $p["line_items[$i][price_data][product_data][name]"] = 'Discreet shipping';
    }
    $s = stripe_api('POST', 'checkout/sessions', $p);
    if (empty($s['url'])) { error_log('Stripe checkout error: ' . ($s['error']['message'] ?? 'unknown')); return null; }
    db()->prepare('UPDATE orders SET stripe_session=? WHERE id=?')->execute([$s['id'], $o['id']]);
    return $s['url'];
}

// Marks an order paid once Stripe confirms it (called from the webhook and the thank-you page).
function stripe_confirm_session(string $sessionId): ?array {
    $s = stripe_api('GET', 'checkout/sessions/' . rawurlencode($sessionId));
    if (($s['payment_status'] ?? '') !== 'paid') return null;
    $q = db()->prepare('SELECT o.*, u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.stripe_session=?'); $q->execute([$sessionId]);
    $o = $q->fetch();
    if (!$o) return null;
    if (!$o['paid_at']) {
        db()->prepare("UPDATE orders SET paid_at=CURRENT_TIMESTAMP, payment_ref=?, status=CASE WHEN status='awaiting_payment' THEN 'processing' ELSE status END, updated_at=CURRENT_TIMESTAMP WHERE id=?")
            ->execute([$s['payment_intent'] ?? $sessionId, $o['id']]);
        $o = array_merge($o, ['paid_at' => gmdate('Y-m-d H:i:s')]);
        mail_admin_paid($o);
        mail_order_confirmed($o);
    }
    return $o;
}

// ---------- chat ----------
function conversation_for(int $uid): array {
    $s = db()->prepare('SELECT * FROM conversations WHERE user_id=?'); $s->execute([$uid]);
    if ($c = $s->fetch()) return $c;
    db()->prepare('INSERT INTO conversations(user_id) VALUES(?)')->execute([$uid]);
    return conversation_for($uid);
}
function post_message(int $convId, string $sender, string $body): void {
    $body = trim(mb_substr($body, 0, 4000));
    if ($body === '') return;
    db()->prepare('INSERT INTO messages(conv_id,sender,body) VALUES(?,?,?)')->execute([$convId, $sender, $body]);
    $col = $sender === 'admin' ? 'cust_unread' : 'admin_unread';
    db()->prepare("UPDATE conversations SET $col=$col+1, status='open', updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$convId]);
}

// ---------- page shell ----------
function page_start(string $title, string $area = 'account'): void {
    $u = current_user();
    $nav = '';
    if ($area === 'admin' && $u && $u['role'] === 'admin') {
        $unread = (int)db()->query('SELECT COALESCE(SUM(admin_unread),0) FROM conversations')->fetchColumn();
        $tab = $_GET['tab'] ?? 'orders';
        $items = ['orders' => 'Orders', 'chat' => 'Support chat' . ($unread ? " <b class=\"pill\">$unread</b>" : ''), 'customers' => 'Customers', 'newsletter' => 'Email & newsletter'];
        foreach ($items as $k => $v) $nav .= '<a href="?tab=' . $k . '"' . ($tab === $k || ($k === 'orders' && $tab === 'order') ? ' aria-current="page"' : '') . ">$v</a>";
        $nav .= '<a href="logout.php">Sign out</a>';
    } elseif ($u) {
        $nav = '<a href="/">Shop</a><a href="/account/">My account</a><a href="/account/logout.php">Sign out</a><span class="lang-switch"></span>';
    } else {
        $nav = '<a href="/">Shop</a><span class="lang-switch"></span>';
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . h($title) . ' · ' . h(cfg('store_name')) . '</title><meta name="robots" content="noindex">'
       . '<link rel="icon" href="/logo/velvet-drop-icon.svg" type="image/svg+xml">'
       . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=Manrope:wght@400;600;800&display=swap" rel="stylesheet">'
       . '<link rel="stylesheet" href="/assets/app.css">' . ($area === 'admin' ? '' : '<script src="/assets/i18n.js" defer></script>') . '</head><body class="' . h($area) . '">'
       . '<header><div class="wrap"><a class="logo" href="' . ($area === 'admin' ? '/admin/' : '/') . '"><img src="/logo/velvet-drop-logo-dark.svg" alt="Velvet Drop"></a>'
       . ($area === 'admin' ? '<span class="tag">Admin</span>' : '') . '<nav>' . $nav . '</nav></div></header><main class="wrap">';
    if ($m = flash()) echo '<p class="flash" role="status">' . h($m) . '</p>';
}
function page_end(): void {
    echo '</main><footer class="wrap">© ' . date('Y') . ' ' . h(cfg('store_name')) . ' · Adults 18+ only · All payments are securely processed by Pinservs LLC. · <a href="/about.html">About us</a> · <a href="/shipping-returns.html">Shipping &amp; Returns</a> · <a href="/contact.html">Contact</a> · <a href="/privacy.html">Privacy Policy</a> · <a href="/terms.html">Terms of Use</a></footer></body></html>';
}

require_once __DIR__ . '/brevo.php';
require_once __DIR__ . '/mail.php';
