<?php
require __DIR__ . '/../inc/bootstrap.php';

$u = current_user();
if (!$u) redirect('/account/?mode=register&next=' . urlencode('/account/checkout.php'));

$err = null;
$cat = catalog();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cart = json_decode((string)($_POST['cart'] ?? '{}'), true) ?: [];
    $lines = [];
    foreach ($cart as $sku => $qty) {
        $sku = (string)$sku; $qty = max(0, min(20, (int)$qty));
        if ($qty && isset($cat[$sku]) && ($cat[$sku]['stock'] ?? 1) !== 0) $lines[] = ['p' => $cat[$sku], 'qty' => $qty];
    }
    $f = fn($k, $max = 120) => trim(mb_substr((string)($_POST[$k] ?? ''), 0, $max));
    $ship = ['name' => $f('name'), 'addr1' => $f('addr1'), 'addr2' => $f('addr2'), 'city' => $f('city', 80), 'state' => $f('state', 40), 'zip' => $f('zip', 20), 'country' => $f('country', 60) ?: 'United States', 'phone' => $f('phone', 30)];
    if (!$lines) $err = 'Your bag is empty, or its items are no longer available.';
    elseif (!$ship['name'] || !$ship['addr1'] || !$ship['city'] || !$ship['state'] || !$ship['zip']) $err = 'Please fill in your full shipping address.';
    else {
        // Bundle & save: 3+ different products get a percentage off each item (prices from the server catalog)
        $listAll = 0.0;
        foreach ($lines as $l) $listAll += round((float)$l['p']['price'], 2) * $l['qty'];
        $pct = order_discount_pct(count($lines), $listAll);
        $sub = 0.0; $list = 0.0;
        foreach ($lines as &$l) {
            $lp = empty($l['p']['deal']) ? $pct : 0;
            $l['unit'] = round((float)$l['p']['price'] * (100 - $lp) / 100, 2);
            $sub += $l['unit'] * $l['qty']; $list += round((float)$l['p']['price'], 2) * $l['qty'];
        }
        unset($l);
        $sub = round($sub, 2); $discount = round($list - $sub, 2);
        $shipping = $sub >= cfg('free_ship') ? 0.0 : (float)cfg('ship_flat');
        $pdo = db();
        $pdo->beginTransaction();
        $number = 'VD-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->prepare('INSERT INTO orders(number,user_id,subtotal,shipping,total,discount,ship_name,ship_addr1,ship_addr2,ship_city,ship_state,ship_zip,ship_country,ship_phone) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$number, $u['id'], $sub, $shipping, $sub + $shipping, $discount, ...array_values($ship)]);
        $oid = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO order_items(order_id,sku,name,price,qty) VALUES(?,?,?,?,?)');
        foreach ($lines as $l) $ins->execute([$oid, $l['p']['sku'], $l['p']['name'], $l['unit'], $l['qty']]);
        $pdo->commit();
        send_mail(cfg('mail_from'), "New order $number (" . money($sub + $shipping) . ')', "Order $number from {$u['email']}.\n\nOpen it: " . cfg('site_url') . "/admin/?tab=order&id=$oid");
        send_mail($u['email'], "We received your Velvet Drop order $number", "Thanks for your order!\n\nOrder: $number\nTotal: " . money($sub + $shipping) . "\n\nTrack it any time: " . cfg('site_url') . "/account/\n");
        if (stripe_enabled()) {
            $o = db()->query('SELECT * FROM orders WHERE id=' . $oid)->fetch();
            if ($url = stripe_checkout_url($o, $u['email'])) redirect($url);
            flash("Your order $number is saved, but the payment page couldn't open. Use Pay now below to try again.");
            redirect('/account/#o' . urlencode($number));
        }
        redirect('/account/checkout.php?placed=' . urlencode($number));
    }
}

page_start('Checkout');
if (isset($_GET['placed'])) {
    $paid = (stripe_enabled() && !empty($_GET['session_id'])) ? stripe_confirm_session((string)$_GET['session_id']) : null;
    echo '<div class="auth"><h1>' . ($paid ? 'Thank you, you\'re all set' : 'Order received') . '</h1><p>' . ($paid
        ? 'Payment received for order <b>' . h($_GET['placed']) . '</b>. It ships in plain packaging, and your tracking number will appear in your account as soon as it\'s on its way.'
        : 'Thanks! Your order <b>' . h($_GET['placed']) . '</b> is in. ' . (stripe_enabled() ? 'We\'re confirming your payment with the bank; your account will update shortly.' : 'We\'ll be in touch in your account messages about payment, and your tracking number will appear in your account as soon as it ships.'))
        . '</p><a class="btn" href="/account/">Go to my account</a></div>';
    echo '<script>try{localStorage.removeItem("vd-cart")}catch(e){}</script>';
    page_end(); exit;
}

$lastAddr = db()->prepare('SELECT ship_name name, ship_addr1 addr1, ship_addr2 addr2, ship_city city, ship_state state, ship_zip zip, ship_country country, ship_phone phone FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 1');
$lastAddr->execute([$u['id']]);
$a = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($lastAddr->fetch() ?: ['name' => $u['name']]);

echo '<h1>Checkout</h1>';
if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
echo '<form method="post" class="grid2" id="co">' . csrf_field() . '<input type="hidden" name="cart" id="cart">'
   . '<section class="card"><h3>Shipping address</h3><p class="small muted">Every order ships in plain packaging with no product names on the outside.</p>'
   . '<label for="name">Full name</label><input id="name" name="name" required autocomplete="name" value="' . h($a['name'] ?? '') . '">'
   . '<label for="addr1">Address</label><input id="addr1" name="addr1" required autocomplete="address-line1" value="' . h($a['addr1'] ?? '') . '">'
   . '<label for="addr2">Apartment, suite (optional)</label><input id="addr2" name="addr2" autocomplete="address-line2" value="' . h($a['addr2'] ?? '') . '">'
   . '<div class="row"><div><label for="city">City</label><input id="city" name="city" required autocomplete="address-level2" value="' . h($a['city'] ?? '') . '"></div>'
   . '<div><label for="state">State</label><input id="state" name="state" required autocomplete="address-level1" value="' . h($a['state'] ?? '') . '"></div>'
   . '<div><label for="zip">ZIP</label><input id="zip" name="zip" required autocomplete="postal-code" value="' . h($a['zip'] ?? '') . '"></div></div>'
   . '<div class="row"><div><label for="country">Country</label><input id="country" name="country" autocomplete="country-name" value="' . h($a['country'] ?? 'United States') . '"></div>'
   . '<div><label for="phone">Phone (optional)</label><input id="phone" name="phone" type="tel" autocomplete="tel" value="' . h($a['phone'] ?? '') . '"></div></div></section>'
   . '<aside class="card"><h3>Your bag</h3><table id="sum" class="small"></table><button class="btn" style="width:100%" id="place">' . (stripe_enabled() ? 'Continue to secure payment' : 'Place order') . '</button>'
   . '<p class="small muted">By placing your order you agree to our <a href="/terms.html" target="_blank">Terms of Use</a>, including the <a href="/terms.html#returns" target="_blank">returns policy</a>.</p>'
   . '<p class="small muted">' . (stripe_enabled() ? 'You\'ll pay on Stripe\'s secure page. All payments are processed by Pinservs LLC, so that\'s the name you\'ll see when you pay. We never see or store your card details.' : 'Payment isn\'t taken online yet. After you place your order, we\'ll message you in your account with how to pay.') . '</p></aside></form>';
?>
<script>
(async () => {
  const FREE = <?= (float)cfg('free_ship') ?>, FLAT = <?= (float)cfg('ship_flat') ?>, TIERS = <?= json_encode(cfg('bundle_tiers')) ?>, BIG = <?= json_encode(cfg('big_order')) ?>;
  let cart = {}; try { cart = JSON.parse(localStorage.getItem('vd-cart') || '{}') || {}; } catch (e) {}
  const P = await fetch('/api/prices.php?skus=' + encodeURIComponent(Object.keys(cart).join(','))).then(r => r.json()).catch(() => ({}));
  const m = n => n.toLocaleString('en-US', {style: 'currency', currency: 'USD'});
  const rows = Object.entries(cart).filter(([k, q]) => P[k] && q > 0);
  const bpct = Object.entries(TIERS).reduce((a, [n, p]) => rows.length >= +n ? Math.max(a, p) : a, 0);
  const listAll = rows.reduce((a, [k, q]) => a + P[k].price * q, 0), bonus = listAll >= BIG.min ? BIG.pct : 0, pct = bpct + bonus;
  const unit = k => P[k].deal ? P[k].price : Math.round(P[k].price * (100 - pct)) / 100;
  const list = rows.reduce((a, [k, q]) => a + P[k].price * q, 0);
  const sub = rows.reduce((a, [k, q]) => a + unit(k) * q, 0), save = list - sub, ship = sub >= FREE || !sub ? 0 : FLAT;
  const t = document.getElementById('sum');
  t.innerHTML = rows.map(([k, q]) => '<tr><td></td><td style="text-align:right">' + m(P[k].price * q) + '</td></tr>').join('')
    + (save > 0.004 ? '<tr><td class="muted">' + (bonus && bpct ? 'Bundle & save + Big order bonus (' + pct + '% off)' : bonus ? 'Big order bonus (' + pct + '% off)' : 'Bundle & save (' + pct + '% off)') + '</td><td style="text-align:right;color:var(--ok)">−' + m(save) + '</td></tr>' : '')
    + '<tr><td class="muted">Shipping</td><td style="text-align:right">' + (ship ? m(ship) : 'Free') + '</td></tr><tr><td><b>Total</b></td><td style="text-align:right"><b>' + m(sub + ship) + '</b></td></tr>';
  rows.forEach(([k, q], i) => t.rows[i].cells[0].textContent = P[k].name + ' × ' + q);
  if (!rows.length) { t.innerHTML = '<tr><td>Your bag is empty. <a href="/">Keep shopping</a></td></tr>'; document.getElementById('place').disabled = true; }
  document.getElementById('cart').value = JSON.stringify(Object.fromEntries(rows));
})();
</script>
<?php page_end();
