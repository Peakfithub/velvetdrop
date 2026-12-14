<?php
require __DIR__ . '/../inc/bootstrap.php';

$err = null;
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $next = (isset($_POST['next']) && str_starts_with((string)$_POST['next'], '/') && !str_starts_with((string)$_POST['next'], '//')) ? $_POST['next'] : '/account/';
    if ($act === 'login') {
        $err = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        if (!$err) redirect($next);
    } elseif ($act === 'register') {
        $email = trim((string)($_POST['email'] ?? ''));
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 80));
        $pass = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
        elseif (strlen($pass) < 8) $err = 'Use a password of at least 8 characters.';
        elseif (empty($_POST['adult'])) $err = 'You must confirm you are 18 or older.';
        else {
            try {
                db()->prepare('INSERT INTO users(email,name,pass) VALUES(?,?,?)')->execute([$email, $name, password_hash($pass, PASSWORD_DEFAULT)]);
                login_user((int)db()->lastInsertId());
                flash('Welcome to Velvet Drop! Your account is ready.');
                redirect($next);
            } catch (PDOException $e) { $err = 'An account with that email already exists. Sign in instead.'; }
        }
    } elseif ($act === 'pay' && $u && stripe_enabled()) {
        $s = db()->prepare("SELECT * FROM orders WHERE number=? AND user_id=? AND status='awaiting_payment' AND paid_at IS NULL");
        $s->execute([(string)($_POST['order'] ?? ''), $u['id']]);
        if ($o = $s->fetch()) {
            if ($url = stripe_checkout_url($o, $u['email'])) redirect($url);
            $err = 'The payment page could not be opened. Please try again in a minute, or message us below.';
        }
    } elseif ($act === 'password' && $u) {
        $s = db()->prepare('SELECT pass FROM users WHERE id=?'); $s->execute([$u['id']]);
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$s->fetchColumn())) $err = 'Current password is incorrect.';
        elseif (strlen((string)($_POST['new'] ?? '')) < 8) $err = 'Use a new password of at least 8 characters.';
        else {
            db()->prepare('UPDATE users SET pass=? WHERE id=?')->execute([password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $u['id']]);
            flash('Password updated.'); redirect('/account/?tab=account');
        }
    }
}

// ---------- signed out: sign in / create account ----------
if (!$u) {
    $mode = ($_GET['mode'] ?? '') === 'register' || (($_POST['action'] ?? '') === 'register') ? 'register' : 'login';
    $back = isset($_GET['tab']) ? '/account/?tab=' . rawurlencode((string)$_GET['tab']) : '/account/';
    $next = h($_GET['next'] ?? $_POST['next'] ?? $back);
    page_start($mode === 'login' ? 'Sign in' : 'Create account');
    echo '<div class="auth"><h1>' . ($mode === 'login' ? 'Welcome back' : 'Create your account') . '</h1>';
    echo '<p class="muted">' . ($mode === 'login' ? 'Sign in to see your orders, tracking and support messages.' : 'Track your orders and chat with our team, all in one private place.') . '</p>';
    if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="' . $mode . '"><input type="hidden" name="next" value="' . $next . '">';
    if ($mode === 'register') echo '<label for="name">Name</label><input id="name" name="name" autocomplete="name" value="' . h($_POST['name'] ?? '') . '">';
    echo '<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email" value="' . h($_POST['email'] ?? '') . '">'
       . '<label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="' . ($mode === 'login' ? 'current-password' : 'new-password') . '"' . ($mode === 'register' ? ' minlength="8"' : '') . '>';
    if ($mode === 'register') echo '<label style="display:flex;gap:10px;align-items:center;font-weight:400"><input type="checkbox" name="adult" value="1" required style="width:auto"> <span>I am 18 or older and agree to the <a href="/terms.html" target="_blank">Terms of Use</a> and <a href="/privacy.html" target="_blank">Privacy Policy</a></span></label>';
    echo '<button class="btn" style="width:100%">' . ($mode === 'login' ? 'Sign in' : 'Create account') . '</button></form>';
    echo $mode === 'login'
        ? '<p>New here? <a href="?mode=register&amp;next=' . urlencode($_GET['next'] ?? $back) . '">Create an account</a></p>'
        : '<p>Already have an account? <a href="?next=' . urlencode($_GET['next'] ?? $back) . '">Sign in</a></p>';
    echo '</div>';
    page_end(); exit;
}

// ---------- signed in: member dashboard ----------
$orders = db()->prepare('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC'); $orders->execute([$u['id']]);
$orders = $orders->fetchAll();
$items = db()->prepare('SELECT * FROM order_items WHERE order_id=?');
$conv = conversation_for((int)$u['id']);
$steps = ['awaiting_payment', 'processing', 'shipped', 'delivered'];

$tab = in_array($_GET['tab'] ?? '', ['orders', 'tracking', 'support', 'account'], true) ? $_GET['tab'] : 'orders';
$shipped = array_values(array_filter($orders, fn($o) => $o['tracking']));
$waiting = array_values(array_filter($orders, fn($o) => !$o['tracking'] && in_array($o['status'], ['awaiting_payment', 'processing'], true)));
$inTransit = count(array_filter($shipped, fn($o) => $o['status'] === 'shipped'));

page_start('My account');
echo '<h1>Hi' . ($u['name'] ? ', ' . h($u['name']) : '') . '</h1><p class="muted">Your orders, tracking and support, all in one private place.</p>';
if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
$tabs = [
    'orders'   => 'My orders',
    'tracking' => 'Track my orders' . ($inTransit ? ' <b class="pill">' . $inTransit . '</b>' : ''),
    'support'  => 'Support chat' . ((int)$conv['cust_unread'] ? ' <b class="pill">' . (int)$conv['cust_unread'] . '</b>' : ''),
    'account'  => 'Account',
];
echo '<nav class="tabs" aria-label="Account sections">';
foreach ($tabs as $k => $v) echo '<a href="?tab=' . $k . '"' . ($tab === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>';
echo '</nav>';

$timeline = function (array $o) use ($steps) {
    if ($o['status'] === 'cancelled') return '';
    $pos = array_search($o['status'], $steps, true);
    $out = '<div class="steps" aria-hidden="true">';
    foreach ($steps as $i => $s) $out .= '<i class="' . ($pos !== false && $i <= $pos ? 'on' : '') . '"></i>';
    return $out . '</div><div class="steplabels small muted"><span>Ordered</span><span>Packing</span><span>Shipped</span><span>Delivered</span></div>';
};

// ---------- My orders ----------
if ($tab === 'orders') {
    if (!$orders) echo '<div class="card"><p>No orders yet.</p><a class="btn" href="/#deals">Shop today\'s deals</a></div>';
    foreach ($orders as $o) {
        $items->execute([$o['id']]);
        echo '<article class="card" id="o' . h($o['number']) . '"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><h3>Order ' . h($o['number']) . '</h3><span class="st ' . h($o['status']) . '">' . h(STATUSES[$o['status']] ?? $o['status']) . '</span></div>';
        echo '<div class="muted small">Placed ' . h(date('M j, Y', strtotime($o['created_at'] . ' UTC'))) . ' · ' . money((float)$o['total']) . '</div>' . $timeline($o);
        if ($o['tracking']) {
            echo '<div class="track"><span>' . h($o['carrier'] ?: 'Carrier') . '</span><b>' . h($o['tracking']) . '</b><a class="btn sm" href="?tab=tracking#t' . h($o['number']) . '">See tracking</a></div>';
        } elseif ($o['status'] === 'awaiting_payment' && stripe_enabled()) {
            echo '<form method="post" class="track">' . csrf_field() . '<input type="hidden" name="action" value="pay"><input type="hidden" name="order" value="' . h($o['number']) . '"><span>This order hasn\'t been paid yet.</span><button class="btn sm">Pay now</button></form>';
        } elseif ($o['status'] === 'awaiting_payment') {
            echo '<p class="small muted">We\'ve received your order. You\'ll get a tracking number as soon as it ships.</p>';
        } elseif ($o['paid_at'] && $o['status'] === 'processing') {
            echo '<p class="small muted">Paid. We\'re packing your order now; your tracking number will appear when it ships.</p>';
        }
        echo '<table class="small" style="margin-top:10px">';
        foreach ($items->fetchAll() as $it) echo '<tr><td>' . h($it['name']) . ' × ' . (int)$it['qty'] . '</td><td style="text-align:right">' . money($it['price'] * $it['qty']) . '</td></tr>';
        echo '<tr><td class="muted">Shipping</td><td style="text-align:right">' . money((float)$o['shipping']) . '</td></tr></table></article>';
    }
}

// ---------- Track my orders ----------
if ($tab === 'tracking') {
    echo '<h2>Track my orders</h2>';
    if (!$shipped && !$waiting) echo '<div class="card"><p>You have no shipped orders yet. Tracking numbers appear here as soon as an order is on its way.</p><a class="btn ghost" href="?tab=orders">See my orders</a></div>';
    foreach ($shipped as $o) {
        $url = tracking_url($o['carrier'], $o['tracking']);
        echo '<article class="card tracker" id="t' . h($o['number']) . '"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><h3>Order ' . h($o['number']) . '</h3><span class="st ' . h($o['status']) . '">' . h(STATUSES[$o['status']]) . '</span></div>'
           . '<div class="muted small">' . ($o['shipped_at'] ? 'Shipped ' . h(date('M j, Y', strtotime($o['shipped_at'] . ' UTC'))) . ' · ' : '') . 'Plain, unmarked package</div>' . $timeline($o)
           . '<div class="tnum"><span class="small muted">' . h($o['carrier'] ?: 'Carrier') . ' tracking number</span><b data-nt>' . h($o['tracking']) . '</b></div>'
           . '<div style="display:flex;gap:10px;flex-wrap:wrap">' . ($url ? '<a class="btn" href="' . h($url) . '" target="_blank" rel="noopener">Track package on ' . h($o['carrier']) . '</a>' : '')
           . '<button class="btn ghost" type="button" data-copy="' . h($o['tracking']) . '">Copy number</button></div></article>';
    }
    if ($waiting) {
        echo '<h3 style="margin-top:28px">Not shipped yet</h3><div class="card"><table class="small">';
        foreach ($waiting as $o) echo '<tr><td>Order ' . h($o['number']) . '</td><td><span class="st ' . h($o['status']) . '">' . h(STATUSES[$o['status']]) . '</span></td><td class="muted">Tracking appears here when it ships</td></tr>';
        echo '</table></div>';
    }
    echo '<p class="small muted">Questions about a delivery? <a href="?tab=support">Message our team</a>.</p>';
}

// ---------- Support chat ----------
if ($tab === 'support') {
    echo '<div class="card chat" id="chat" data-api="/api/chat.php" data-csrf="' . csrf_token() . '" data-me="customer">'
       . '<div class="msgs" id="msgs" aria-live="polite"><p class="muted small">Questions about an order or a product? Send us a message and our team will reply here.</p></div>'
       . '<form class="send" id="send"><textarea id="body" required maxlength="4000" placeholder="Type a message…" aria-label="Message"></textarea><button class="btn">Send</button></form></div>';
    echo '<script src="/assets/chat.js"></script>';
}

// ---------- Account ----------
if ($tab === 'account') {
    echo '<div class="card auth" style="margin:0"><h3>Account</h3><p class="small muted">' . h($u['email']) . '</p><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="password">'
       . '<label for="cur">Current password</label><input id="cur" type="password" name="current" required autocomplete="current-password">'
       . '<label for="new">New password</label><input id="new" type="password" name="new" minlength="8" required autocomplete="new-password">'
       . '<button class="btn ghost">Change password</button></form></div>';
}
?>
<script>
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-copy]'); if (!b) return;
  try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Copied'; }
  catch (err) { const r = document.createRange(); r.selectNodeContents(b.closest('.tracker').querySelector('.tnum b')); getSelection().removeAllRanges(); getSelection().addRange(r); b.textContent = 'Number selected'; }
  setTimeout(() => b.textContent = 'Copy number', 2000);
});
</script>
<?php
page_end();
