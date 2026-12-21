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
                $news = !empty($_POST['newsletter']) ? 1 : 0;
                db()->prepare('INSERT INTO users(email,name,pass,newsletter,newsletter_at,newsletter_ip) VALUES(?,?,?,?,?,?)')->execute([$email, $name, password_hash($pass, PASSWORD_DEFAULT), $news, $news ? gmdate('c') : null, $news ? ($_SERVER['REMOTE_ADDR'] ?? '') : null]);
                login_user((int)db()->lastInsertId());
                if ($news) brevo_subscribe($email, $name);
                mail_welcome(['email' => $email, 'name' => $name], (bool)$news);
                mail_admin_new_member(['email' => $email, 'name' => $name], (bool)$news);
                flash('Welcome to Velvet Drop! Your account is ready' . ($news ? ', and you\'re on our newsletter for members-only deals.' : '.'));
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
    } elseif ($act === 'unfav' && $u) {
        db()->prepare('DELETE FROM favorites WHERE user_id=? AND sku=?')->execute([$u['id'], (string)($_POST['sku'] ?? '')]);
        redirect('/account/?tab=favorites');
    } elseif ($act === 'newsletter' && $u) {
        $on = !empty($_POST['on']) ? 1 : 0;
        if ($on) db()->prepare('UPDATE users SET newsletter=1, newsletter_at=?, newsletter_ip=? WHERE id=?')->execute([gmdate('c'), $_SERVER['REMOTE_ADDR'] ?? '', $u['id']]);
        else db()->prepare('UPDATE users SET newsletter=0 WHERE id=?')->execute([$u['id']]);
        $on ? brevo_subscribe($u['email'], (string)$u['name']) : brevo_unsubscribe($u['email']);
        if ($on) mail_newsletter_on($u);
        flash($on ? 'You\'re subscribed to the Velvet Drop newsletter.' : 'You\'ve been unsubscribed from the newsletter.');
        redirect('/account/?tab=account');
    } elseif ($act === 'name' && $u) {
        $nm = trim(preg_replace('/\s+/u', ' ', mb_substr((string)($_POST['name'] ?? ''), 0, 80)));
        db()->prepare('UPDATE users SET name=? WHERE id=?')->execute([$nm, $u['id']]);
        if ((int)($u['newsletter'] ?? 0)) brevo_subscribe($u['email'], $nm);
        flash('Your name has been updated.'); redirect('/account/?tab=account');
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
    $forCatalog = str_contains((string)($_GET['next'] ?? $_POST['next'] ?? ''), 'catalog');
    echo '<div class="auth"><h1>' . ($mode === 'login' ? 'Welcome back' : 'Create your account') . '</h1>';
    if ($forCatalog || $mode === 'register') echo '<div class="card" style="border-color:#e8336d;margin:0 0 14px"><b>📖 Free members\' catalog</b><p class="small" style="margin:6px 0 0">Only registered members can download our catalog. '
        . ($mode === 'login' ? 'Sign in, or <a href="?mode=register&amp;next=' . urlencode('/account/catalog.php') . '">create a free account</a>, and the download starts right away.' : 'Create your free account to download it, and tick the box to get our newsletter with members-only deals.') . ' <b>Get discount from retail price online.</b></p></div>';
    echo '<p class="muted">' . ($mode === 'login' ? 'Sign in to see your orders, tracking and support messages.' : 'Track your orders and chat with our team, all in one private place.') . '</p>';
    if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="' . $mode . '"><input type="hidden" name="next" value="' . $next . '">';
    if ($mode === 'register') echo '<label for="name">Name</label><input id="name" name="name" autocomplete="name" value="' . h($_POST['name'] ?? '') . '">';
    echo '<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email" value="' . h($_POST['email'] ?? '') . '">'
       . '<label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="' . ($mode === 'login' ? 'current-password' : 'new-password') . '"' . ($mode === 'register' ? ' minlength="8"' : '') . '>';
    if ($mode === 'register') echo '<label style="display:flex;gap:10px;align-items:center;font-weight:400"><input type="checkbox" name="adult" value="1" required style="width:auto"> <span>I am 18 or older and agree to the <a href="/terms.html" target="_blank">Terms of Use</a> and <a href="/privacy.html" target="_blank">Privacy Policy</a></span></label>'
        . '<label style="display:flex;gap:10px;align-items:center;font-weight:400"><input type="checkbox" name="newsletter" value="1" style="width:auto"' . (!empty($_POST['newsletter']) ? ' checked' : '') . '> <span>Yes, send me the Velvet Drop newsletter with new arrivals and members-only deals. Unsubscribe any time.</span></label>';
    echo '<button class="btn" style="width:100%">' . ($mode === 'login' ? 'Sign in' : 'Create account') . '</button>';
    if ($mode === 'login') echo '<p class="small" style="text-align:center;margin:12px 0 0"><a href="/account/reset.php">Forgot password?</a></p>';
    echo '</form>';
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

$tab = in_array($_GET['tab'] ?? '', ['orders', 'tracking', 'favorites', 'support', 'account'], true) ? $_GET['tab'] : 'orders';
$shipped = array_values(array_filter($orders, fn($o) => $o['tracking']));
$waiting = array_values(array_filter($orders, fn($o) => !$o['tracking'] && in_array($o['status'], ['awaiting_payment', 'processing'], true)));
$fs = db()->prepare('SELECT sku FROM favorites WHERE user_id=? ORDER BY created_at DESC'); $fs->execute([$u['id']]);
$favSkus = $fs->fetchAll(PDO::FETCH_COLUMN);
$favCount = count($favSkus);
$inTransit = count(array_filter($shipped, fn($o) => $o['status'] === 'shipped'));

page_start('My account');
echo '<h1>Hi' . ($u['name'] ? ', ' . h($u['name']) : '') . '</h1><p class="muted">Your orders, tracking and support, all in one private place.</p>';
if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
$tabs = [
    'orders'   => 'My orders',
    'tracking' => 'Track my orders' . ($inTransit ? ' <b class="pill">' . $inTransit . '</b>' : ''),
    'favorites' => 'Favorite fire' . ($favCount ? ' <b class="pill">' . $favCount . '</b>' : ''),
    'support'  => 'Support chat' . ((int)$conv['cust_unread'] ? ' <b class="pill">' . (int)$conv['cust_unread'] . '</b>' : ''),
    'account'  => 'Account',
];
if (is_file(__DIR__ . '/../members/velvet-drop-catalog.pdf')) echo '<div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;border-color:#e8336d"><div style="flex:1;min-width:220px"><b>📖 Your members\' catalog</b><p class="small muted" style="margin:4px 0 0">Our hand-picked favorites with photos and suggested retail prices. Get discount from retail price online.</p></div><a class="btn" href="/account/catalog.php">Download catalog (PDF)</a></div>';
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
        if ((float)($o['discount'] ?? 0) > 0) echo '<tr><td class="muted">Bundle savings (included)</td><td style="text-align:right;color:var(--ok)">−' . money((float)$o['discount']) . '</td></tr>';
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

// ---------- Favorite fire ----------
if ($tab === 'favorites') {
    $cat = catalog();
    echo '<h2><span data-nt>🔥</span> Favorite fire</h2><p class="muted">Products you saved with the 🔥 button. Tap 🔥 on any product in the store to add it here.</p>';
    $items = array_values(array_filter(array_map(fn($k) => $cat[$k] ?? null, $favSkus)));
    if (!$items) echo '<div class="card"><p>No favorites yet. Tap the 🔥 on any product to save it here.</p><a class="btn" href="/#shop">Browse the store</a></div>';
    else {
        echo '<div class="favgrid">';
        foreach ($items as $p) {
            $img = $p['images'][0] ?? '';
            echo '<article class="card favcard"><div class="fimg">' . ($img ? '<img src="' . h($img) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</div>'
               . '<div><div class="small muted" data-nt>' . h($p['brand'] ?: $p['cat']) . '</div><div class="fname" data-nt>' . h($p['name']) . '</div>'
               . '<div><b>' . money((float)$p['price']) . '</b>' . (!empty($p['compare']) ? ' <s class="muted">' . money((float)$p['compare']) . '</s>' : '') . (($p['stock'] ?? 1) === 0 ? ' <span class="st cancelled">Sold out</span>' : '') . '</div>'
               . '<form method="post" style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="action" value="unfav"><input type="hidden" name="sku" value="' . h($p['sku']) . '">'
               . '<a class="btn sm" href="/#fav">Shop it</a><button class="btn ghost sm">Remove</button></form></div></article>';
        }
        echo '</div>';
    }
    // bring in anything saved on this device before signing in
    echo '<script>document.addEventListener("submit",e=>{const f=e.target;if(f.querySelector("[name=action][value=unfav]")){try{const k=f.querySelector("[name=sku]").value;["vd-favs","vd-favs-pending"].forEach(n=>localStorage.setItem(n,JSON.stringify(JSON.parse(localStorage.getItem(n)||"[]").filter(x=>x!==k))))}catch(err){}}});'
       . '(async()=>{let l=[];try{l=JSON.parse(localStorage.getItem("vd-favs-pending")||"[]")}catch(e){}const have=' . json_encode($favSkus) . ';const miss=l.filter(k=>!have.includes(k));if(!miss.length)return;const fd=new FormData();fd.append("csrf",' . json_encode(csrf_token()) . ');fd.append("action","merge");miss.forEach(k=>fd.append("sku[]",k));const r=await fetch("/api/favorites.php",{method:"POST",body:fd,credentials:"same-origin"}).then(r=>r.json()).catch(()=>null);try{localStorage.setItem("vd-favs-pending","[]");localStorage.setItem("vd-favs",JSON.stringify(r&&r.skus||have))}catch(e){}if(r&&r.skus&&r.skus.length>have.length)location.reload()})()</script>';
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
    echo '<div class="card auth" style="margin:0"><h3>Account</h3><p class="small muted">' . h($u['email']) . '</p>'
       . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="name">'
       . '<label for="nm">Your name</label><input id="nm" name="name" maxlength="80" autocomplete="name" value="' . h((string)$u['name']) . '">'
       . '<button class="btn ghost">Save name</button></form>'
       . '<h3 style="margin-top:22px">Password</h3><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="password">'
       . '<label for="cur">Current password</label><input id="cur" type="password" name="current" required autocomplete="current-password">'
       . '<label for="new">New password</label><input id="new" type="password" name="new" minlength="8" required autocomplete="new-password">'
       . '<button class="btn ghost">Change password</button></form>'
       . '<h3 style="margin-top:22px">Newsletter</h3><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="newsletter">'
       . '<p class="small muted">' . ((int)($u['newsletter'] ?? 0) ? 'You\'re subscribed to new arrivals and members-only deals.' : 'You\'re not subscribed right now.') . '</p>'
       . ((int)($u['newsletter'] ?? 0) ? '<button class="btn ghost">Unsubscribe</button>' : '<input type="hidden" name="on" value="1"><button class="btn">Subscribe</button>') . '</form></div>';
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
