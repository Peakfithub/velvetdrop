<?php
require __DIR__ . '/../inc/bootstrap.php';

$u = current_user();
$err = null;

// ---------- sign in ----------
if (!$u || $u['role'] !== 'admin') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $err = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''), 'admin');
        if (!$err) redirect('/admin/');
    }
    $hasAdmin = (int)db()->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn() > 0;
    page_start('Admin sign in', 'admin');
    echo '<div class="auth"><h1>Admin sign in</h1>';
    if (!$hasAdmin) echo '<p class="flash">No admin account exists yet. <a href="setup.php" style="color:inherit">Create one with your setup code</a>.</p>';
    if ($err) echo '<p class="err" role="alert">' . h($err) . '</p>';
    echo '<form method="post" class="card">' . csrf_field()
       . '<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="username">'
       . '<label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password">'
       . '<button class="btn" style="width:100%">Sign in</button>'
       . '<p class="small" style="text-align:center;margin:12px 0 0"><a href="/account/reset.php">Forgot password?</a></p></form></div>';
    page_end(); exit;
}

// ---------- newsletter export (CSV) ----------
if (($_GET['export'] ?? '') === 'newsletter') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="velvetdrop-newsletter-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'name', 'joined', 'opted_in_at', 'opt_in_ip', 'catalog_downloads']);
    foreach (db()->query("SELECT email, name, created_at, newsletter_at, newsletter_ip, catalog_downloads FROM users WHERE newsletter=1 AND role!='admin' ORDER BY id") as $r) fputcsv($out, [$r['email'], $r['name'], $r['created_at'], $r['newsletter_at'], $r['newsletter_ip'], $r['catalog_downloads']]);
    exit;
}

// ---------- actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    if ($act === 'update_order') {
        $id = (int)$_POST['id'];
        $s = db()->prepare('SELECT o.*, u.email, u.name FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?'); $s->execute([$id]);
        $o = $s->fetch();
        if ($o) {
            $status = array_key_exists($_POST['status'] ?? '', STATUSES) ? $_POST['status'] : $o['status'];
            $carrier = in_array($_POST['carrier'] ?? '', CARRIERS, true) ? $_POST['carrier'] : null;
            $tracking = trim(mb_substr((string)($_POST['tracking'] ?? ''), 0, 60)) ?: null;
            if ($tracking && in_array($status, ['awaiting_payment', 'processing'], true)) $status = 'shipped';
            $shippedAt = $o['shipped_at'] ?: (in_array($status, ['shipped', 'delivered'], true) ? gmdate('Y-m-d H:i:s') : null);
            db()->prepare('UPDATE orders SET status=?, carrier=?, tracking=?, shipped_at=?, admin_note=?, updated_at=CURRENT_TIMESTAMP WHERE id=?')
                ->execute([$status, $carrier, $tracking, $shippedAt, trim((string)($_POST['admin_note'] ?? '')), $id]);
            $newTracking = $tracking && $tracking !== $o['tracking'];
            if ($newTracking && !empty($_POST['notify'])) {
                $url = tracking_url($carrier, $tracking);
                $msg = "Good news! Your order {$o['number']} has shipped in discreet packaging.\n\nCarrier: " . ($carrier ?: 'see tracking') . "\nTracking number: $tracking\n" . ($url ? "Track it: $url\n" : '');
                post_message((int)conversation_for((int)$o['user_id'])['id'], 'admin', $msg);
                mail_shipped($o, (string)$carrier, (string)$tracking, $url ?: null);
            }
            flash('Order ' . $o['number'] . ' saved' . ($newTracking && !empty($_POST['notify']) ? ' and the customer was notified.' : '.'));
        }
        redirect('?tab=order&id=' . $id);
    }
    if ($act === 'brevo_list') {
        $id = (int)($_POST['list'] ?? 0);
        if (($_POST['list'] ?? '') === 'new') {
            $folders = brevo_api('GET', 'contacts/folders?limit=1');
            $folder = (int)($folders['data']['folders'][0]['id'] ?? 0);
            if (!$folder) { $f = brevo_api('POST', 'contacts/folders', ['name' => 'Velvet Drop']); $folder = (int)($f['data']['id'] ?? 0); }
            $r = brevo_api('POST', 'contacts/lists', ['name' => 'Velvet Drop members', 'folderId' => $folder]);
            $id = (int)($r['data']['id'] ?? 0);
            if (!$id) { flash('Brevo could not create the list: ' . ($r['error'] ?: 'HTTP ' . $r['code'])); redirect('?tab=newsletter'); }
        }
        if ($id) { setting('brevo_list_id', (string)$id); $res = brevo_sync(); flash('List saved. ' . $res['msg']); }
        redirect('?tab=newsletter');
    }
    if ($act === 'notify_email') {
        $e = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) { flash('Enter a valid email address.'); redirect('?tab=newsletter'); }
        setting('notify_email', $e); flash('Store alerts will go to ' . $e . '.'); redirect('?tab=newsletter');
    }
    if ($act === 'test_email') {
        $to = notify_email();
        $ok = brevo_send($to, 'Velvet Drop test email', "This is a test email from your Velvet Drop store.\n\nIf you can read this, order, shipping and password emails are working.\n\nAdmin: " . cfg('site_url') . "/admin/");
        if (!$ok) send_mail($to, 'Velvet Drop test email (sent by your web host)', "This test went through your web host's mailer because Brevo isn't ready yet.");
        flash($ok ? "Test email sent through Brevo to $to. Check your inbox (and spam folder)." : "Brevo couldn't send yet, so the test went through your web host to $to instead. " . (setting('brevo_last_error') ?: ''));
        redirect('?tab=newsletter');
    }
    if ($act === 'sample_emails') {
        $n = mail_samples(notify_email());
        flash("Sent $n sample emails to " . notify_email() . ' (subjects start with [Sample]). Check your inbox and spam folder.');
        redirect('?tab=newsletter');
    }
    if ($act === 'brevo_sync') { $res = brevo_sync(); flash($res['msg']); redirect('?tab=newsletter'); }
    if ($act === 'conv_status') {
        db()->prepare('UPDATE conversations SET status=? WHERE id=?')->execute([($_POST['status'] ?? '') === 'closed' ? 'closed' : 'open', (int)$_POST['conv']]);
        redirect('?tab=chat&conv=' . (int)$_POST['conv']);
    }
}

$tab = $_GET['tab'] ?? 'orders';
page_start('Admin', 'admin');

// ---------- orders ----------
if ($tab === 'orders') {
    $st = db()->query("SELECT
        (SELECT COUNT(*) FROM orders WHERE status IN ('awaiting_payment','processing')) toship,
        (SELECT COUNT(*) FROM orders WHERE status='shipped') transit,
        (SELECT COALESCE(SUM(total),0) FROM orders WHERE status!='cancelled' AND created_at>=date('now','-30 day')) rev30,
        (SELECT COUNT(*) FROM users WHERE role='customer') customers,
        (SELECT COALESCE(SUM(admin_unread),0) FROM conversations) unread")->fetch();
    echo '<h1>Orders</h1><div class="stats">'
       . '<div><b>' . (int)$st['toship'] . '</b>Need shipping</div><div><b>' . (int)$st['transit'] . '</b>In transit</div>'
       . '<div><b>' . money((float)$st['rev30']) . '</b>Sales, last 30 days</div><div><b>' . (int)$st['customers'] . '</b>Customers</div>'
       . '<div><b>' . (int)$st['unread'] . '</b><a href="?tab=chat">Unread messages</a></div></div>';
    $f = $_GET['status'] ?? '';
    $qs = trim((string)($_GET['q'] ?? ''));
    echo '<div class="tabs"><a href="?tab=orders"' . ($f === '' ? ' aria-current="page"' : '') . '>All</a>';
    foreach (STATUSES as $k => $v) echo '<a href="?tab=orders&amp;status=' . $k . '"' . ($f === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>';
    echo '</div><form class="card" style="display:flex;gap:10px;padding:12px" method="get"><input type="hidden" name="tab" value="orders"><input type="hidden" name="status" value="' . h($f) . '"><input name="q" value="' . h($qs) . '" placeholder="Search order #, email, name or tracking"><button class="btn sm">Search</button></form>';
    $sql = 'SELECT o.*, u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE 1';
    $args = [];
    if (isset(STATUSES[$f])) { $sql .= ' AND o.status=?'; $args[] = $f; }
    if ($qs !== '') { $sql .= ' AND (o.number LIKE ? OR u.email LIKE ? OR o.ship_name LIKE ? OR o.tracking LIKE ?)'; array_push($args, "%$qs%", "%$qs%", "%$qs%", "%$qs%"); }
    $s = db()->prepare($sql . ' ORDER BY o.id DESC LIMIT 200'); $s->execute($args);
    $rows = $s->fetchAll();
    echo '<div class="card scroll"><table class="stack"><thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Total</th><th>Paid</th><th>Status</th><th>Tracking</th></tr></thead><tbody>';
    foreach ($rows as $o) echo '<tr><td><a href="?tab=order&amp;id=' . (int)$o['id'] . '">' . h($o['number']) . '</a></td><td>' . h(date('M j', strtotime($o['created_at'] . ' UTC'))) . '</td><td>' . h($o['ship_name'] ?: $o['email']) . '</td><td>' . money((float)$o['total']) . '</td><td>' . ($o['paid_at'] ? '✓' : '—') . '</td><td><span class="st ' . h($o['status']) . '">' . h(STATUSES[$o['status']]) . '</span></td><td>' . ($o['tracking'] ? h($o['carrier'] . ' ' . $o['tracking']) : '<a href="?tab=order&amp;id=' . (int)$o['id'] . '#ship">Add tracking</a>') . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="7" class="muted">No orders yet. They appear here as soon as a customer checks out.</td></tr>';
    echo '</tbody></table></div>';
}

// ---------- single order ----------
if ($tab === 'order') {
    $s = db()->prepare('SELECT o.*, u.email, u.name FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?'); $s->execute([(int)($_GET['id'] ?? 0)]);
    $o = $s->fetch();
    if (!$o) { echo '<p>Order not found. <a href="?tab=orders">Back to orders</a></p>'; page_end(); exit; }
    $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$o['id']]);
    $conv = conversation_for((int)$o['user_id']);
    echo '<p><a href="?tab=orders">← All orders</a></p><h1>Order ' . h($o['number']) . ' <span class="st ' . h($o['status']) . '" style="font-family:Manrope;font-size:15px;vertical-align:middle">' . h(STATUSES[$o['status']]) . '</span></h1>';
    echo '<div class="grid2"><section><div class="card"><h3>Items</h3><table><thead><tr><th>Item</th><th>SKU</th><th>Qty</th><th>Price</th></tr></thead><tbody>';
    foreach ($it->fetchAll() as $i) echo '<tr><td>' . h($i['name']) . '</td><td>' . h($i['sku']) . '</td><td>' . (int)$i['qty'] . '</td><td>' . money($i['price'] * $i['qty']) . '</td></tr>';
    echo '<tr><td colspan="3" class="muted">Subtotal</td><td>' . money((float)$o['subtotal']) . '</td></tr>' . ((float)($o['discount'] ?? 0) > 0 ? '<tr><td colspan="3" class="muted">Bundle &amp; save discount (already taken off item prices)</td><td>−' . money((float)$o['discount']) . '</td></tr>' : '') . '<tr><td colspan="3" class="muted">Shipping</td><td>' . money((float)$o['shipping']) . '</td></tr><tr><td colspan="3"><b>Total</b></td><td><b>' . money((float)$o['total']) . '</b></td></tr></tbody></table></div>';
    echo '<div class="card"><h3>Ship to</h3><p>' . h($o['ship_name']) . '<br>' . h($o['ship_addr1']) . ($o['ship_addr2'] ? '<br>' . h($o['ship_addr2']) : '') . '<br>' . h($o['ship_city'] . ', ' . $o['ship_state'] . ' ' . $o['ship_zip']) . '<br>' . h($o['ship_country']) . '</p>'
       . '<p class="small muted">' . h($o['email']) . ($o['ship_phone'] ? ' · ' . h($o['ship_phone']) : '') . ' · placed ' . h(date('M j, Y g:i a', strtotime($o['created_at'] . ' UTC'))) . ' UTC</p>'
       . '<a class="btn ghost sm" href="?tab=chat&amp;conv=' . (int)$conv['id'] . '">Message this customer</a></div>'
       . '<div class="card"><h3>Payment</h3>' . ($o['paid_at']
            ? '<p><span class="st delivered">Paid</span> ' . h(date('M j, Y g:i a', strtotime($o['paid_at'] . ' UTC'))) . ' UTC</p><p class="small muted">Stripe reference: ' . h($o['payment_ref']) . '</p>'
              . (str_starts_with((string)$o['payment_ref'], 'pi_') ? '<a class="small" href="https://dashboard.stripe.com/payments/' . h($o['payment_ref']) . '" target="_blank" rel="noopener">Open in Stripe</a>' : '')
            : '<p><span class="st awaiting_payment">Not paid</span></p><p class="small muted">' . (stripe_enabled() ? 'The customer can pay from their account with the Pay now button.' : 'Stripe isn\'t connected yet, so collect payment another way before shipping.') . '</p>')
       . '</div></section>';
    echo '<aside><form method="post" class="card" id="ship">' . csrf_field() . '<input type="hidden" name="action" value="update_order"><input type="hidden" name="id" value="' . (int)$o['id'] . '"><h3>Shipping &amp; status</h3>'
       . '<label for="status">Status</label><select id="status" name="status">';
    foreach (STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($o['status'] === $k ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select><label for="carrier">Carrier</label><select id="carrier" name="carrier"><option value="">Choose carrier</option>';
    foreach (CARRIERS as $c) echo '<option' . ($o['carrier'] === $c ? ' selected' : '') . '>' . $c . '</option>';
    echo '</select><label for="tracking">Tracking number</label><input id="tracking" name="tracking" value="' . h($o['tracking']) . '" autocomplete="off" placeholder="e.g. 9400 1000 0000 0000 0000 00">'
       . '<label style="display:flex;gap:10px;align-items:center;font-weight:400"><input type="checkbox" name="notify" value="1" checked style="width:auto"> Email the customer and post it in their chat</label>'
       . '<label for="note">Private note</label><textarea id="note" name="admin_note" placeholder="Supplier order #, payment reference…">' . h($o['admin_note']) . '</textarea>'
       . '<button class="btn" style="width:100%">Save order</button>';
    if ($o['tracking'] && ($url = tracking_url($o['carrier'], $o['tracking']))) echo '<p class="small"><a href="' . h($url) . '" target="_blank" rel="noopener">Open carrier tracking page</a></p>';
    echo '<p class="small muted">Adding a tracking number marks the order as Shipped.</p></form></aside></div>';
}

// ---------- support chat inbox ----------
if ($tab === 'chat') {
    $show = $_GET['show'] ?? 'open';
    $convs = db()->prepare("SELECT c.*, u.email, u.name, (SELECT body FROM messages m WHERE m.conv_id=c.id ORDER BY id DESC LIMIT 1) last_body
        FROM conversations c JOIN users u ON u.id=c.user_id WHERE c.status=? AND EXISTS(SELECT 1 FROM messages m WHERE m.conv_id=c.id) ORDER BY c.admin_unread>0 DESC, c.updated_at DESC LIMIT 200");
    $convs->execute([$show === 'closed' ? 'closed' : 'open']);
    $convs = $convs->fetchAll();
    $cur = (int)($_GET['conv'] ?? ($convs[0]['id'] ?? 0));
    echo '<h1>Support chat</h1><div class="tabs"><a href="?tab=chat"' . ($show !== 'closed' ? ' aria-current="page"' : '') . '>Open</a><a href="?tab=chat&amp;show=closed"' . ($show === 'closed' ? ' aria-current="page"' : '') . '>Closed</a></div><div class="inbox"><nav class="card" style="padding:8px" aria-label="Conversations">';
    foreach ($convs as $c) echo '<a class="conv" href="?tab=chat&amp;show=' . h($show) . '&amp;conv=' . (int)$c['id'] . '"' . ($cur === (int)$c['id'] ? ' aria-current="page"' : '') . '><b>' . h($c['name'] ?: $c['email']) . '</b>' . ($c['admin_unread'] ? ' <span class="pill">' . (int)$c['admin_unread'] . '</span>' : '') . '<div class="small muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' . h($c['last_body']) . '</div></a>';
    if (!$convs) echo '<p class="muted small" style="padding:8px">No ' . ($show === 'closed' ? 'closed' : 'open') . ' conversations.</p>';
    echo '</nav>';
    if ($cur) {
        $s = db()->prepare('SELECT c.*, u.email, u.name, u.id uid FROM conversations c JOIN users u ON u.id=c.user_id WHERE c.id=?'); $s->execute([$cur]);
        if ($c = $s->fetch()) {
            $oc = db()->prepare('SELECT id, number, status FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 5'); $oc->execute([$c['uid']]);
            echo '<section><div class="card" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;padding:14px"><div><b>' . h($c['name'] ?: $c['email']) . '</b><div class="small muted">' . h($c['email']) . ' · ';
            $links = array_map(fn($o) => '<a href="?tab=order&amp;id=' . (int)$o['id'] . '">' . h($o['number']) . '</a> (' . h(STATUSES[$o['status']]) . ')', $oc->fetchAll());
            echo $links ? implode(', ', $links) : 'no orders yet';
            echo '</div></div><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="conv_status"><input type="hidden" name="conv" value="' . (int)$c['id'] . '"><input type="hidden" name="status" value="' . ($c['status'] === 'open' ? 'closed' : 'open') . '"><button class="btn ghost sm">' . ($c['status'] === 'open' ? 'Mark resolved' : 'Reopen') . '</button></form></div>';
            echo '<div class="card chat" id="chat" data-api="/api/chat.php" data-csrf="' . csrf_token() . '" data-me="admin" data-conv="' . (int)$c['id'] . '"><div class="msgs" id="msgs" aria-live="polite"></div>'
               . '<form class="send" id="send"><textarea id="body" required maxlength="4000" placeholder="Reply to ' . h($c['name'] ?: $c['email']) . '…" aria-label="Reply"></textarea><button class="btn">Send</button></form></div></section>';
            echo '<script src="/assets/chat.js"></script>';
        }
    }
    echo '</div>';
}

// ---------- newsletter (Brevo) ----------
if ($tab === 'newsletter') {
    $subs = (int)db()->query("SELECT COUNT(*) FROM users WHERE newsletter=1 AND role!='admin'")->fetchColumn();
    $members = (int)db()->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn();
    $dls = (int)db()->query("SELECT COALESCE(SUM(catalog_downloads),0) FROM users")->fetchColumn();
    echo '<h1>Email &amp; newsletter</h1>';
    // where store alerts go + test email
    echo '<div class="card"><h3>Store alerts</h3><p class="small muted">New orders, payments and support chat messages are emailed here. Customers get their order, shipping and password emails from ' . h(cfg('mail_from')) . '.</p>'
       . '<form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">' . csrf_field() . '<input type="hidden" name="action" value="notify_email"><div style="flex:1;min-width:220px"><label for="ne">Send store alerts to</label><input id="ne" name="email" type="email" required value="' . h(notify_email()) . '"></div><button class="btn ghost">Save</button></form>'
       . '<form method="post" style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">' . csrf_field() . '<button class="btn" name="action" value="test_email">Send me a test email</button><button class="btn ghost" name="action" value="sample_emails">Send me sample emails (all 12)</button></form></div>';
    if (brevo_enabled() && ($dom = brevo_domain())) {
        $okd = !empty($dom['authenticated']) || !empty($dom['verified']);
        echo '<div class="card"><h3>Sending domain ' . h($dom['domain_name'] ?? '') . ' ' . ($okd ? '<span class="tag" style="background:#e6f6ec;color:#1d6b3a">Authenticated</span>' : '<span class="tag" style="background:#fdeccf;color:#7a4b00">Waiting for DNS</span>') . '</h3>';
        if (!$okd) {
            echo '<p class="small muted">Add these records in your web host\'s DNS (cPanel &gt; Zone Editor). Brevo checks them automatically.</p><div class="scroll"><table><tr><th>Type</th><th>Host</th><th>Value</th><th>OK</th></tr>';
            foreach (array_filter((array)($dom['dns_records'] ?? [])) as $k => $rec) echo '<tr><td>' . h($rec['type'] ?? '') . '</td><td><code>' . h($rec['host_name'] ?? '') . '</code></td><td><code style="word-break:break-all">' . h($rec['value'] ?? '') . '</code></td><td>' . (!empty($rec['status']) ? '✅' : '…') . '</td></tr>';
            echo '</table></div>';
        }
        echo '</div>';
    }
    echo '<div class="stats"><div><b>' . $subs . '</b>Subscribers</div><div><b>' . $members . '</b>Members</div><div><b>' . ($members ? round($subs * 100 / $members) : 0) . '%</b>Opt-in rate</div><div><b>' . $dls . '</b>Catalog downloads</div></div>';
    if (!brevo_enabled()) {
        echo '<div class="card"><h3>Connect Brevo</h3><ol class="small" style="line-height:1.7">'
           . '<li>Create a free Brevo account at <a href="https://www.brevo.com" target="_blank" rel="noopener">brevo.com</a>, using your business email.</li>'
           . '<li>In Brevo, open your name (top right) &gt; <b>SMTP &amp; API</b> &gt; <b>API keys</b> &gt; <b>Generate a new API key</b>. Name it "Velvet Drop website" and copy it.</li>'
           . '<li>In GitHub, open the <a href="https://github.com/Peakfithub/velvetdrop/settings/secrets/actions/new" target="_blank" rel="noopener">new repository secret page</a>, name it <code>BREVO_API_KEY</code>, paste the key and save.</li>'
           . '<li>Ask Claude to redeploy (or wait for tonight\'s automatic update). This page then lets you pick the list and sync your subscribers.</li></ol>'
           . '<p class="small muted">Until then, subscribers are still collected here, and you can download them as a CSV from the Customers tab.</p></div>';
    } else {
        $acct = brevo_api('GET', 'account');
        if (!$acct['ok']) {
            echo '<div class="card"><p class="err">Brevo rejected the API key (' . h($acct['error'] ?: 'HTTP ' . $acct['code']) . '). Generate a new key in Brevo and update the <code>BREVO_API_KEY</code> secret in GitHub.</p></div>';
        } else {
            $a = $acct['data'];
            $plan = $a['plan'][0] ?? [];
            echo '<div class="card"><p><span class="tag" style="background:#e6f6ec;color:#1d6b3a">Connected</span> Brevo account <b>' . h(($a['companyName'] ?? '') ?: ($a['email'] ?? '')) . '</b>'
               . ($plan ? ' · plan: ' . h($plan['type'] ?? '') . (isset($plan['credits']) ? ' · ' . number_format((float)$plan['credits']) . ' email credits left' : '') : '') . '</p>';
            $lists = brevo_api('GET', 'contacts/lists?limit=50')['data']['lists'] ?? [];
            $cur = brevo_list_id();
            echo '<form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">' . csrf_field() . '<input type="hidden" name="action" value="brevo_list"><div style="flex:1;min-width:220px"><label for="list">Brevo list for members</label><select id="list" name="list">';
            if (!$cur) echo '<option value="new">Create a new list: "Velvet Drop members"</option>';
            foreach ($lists as $l) echo '<option value="' . (int)$l['id'] . '"' . ($cur === (int)$l['id'] ? ' selected' : '') . '>' . h($l['name']) . ' (' . (int)($l['uniqueSubscribers'] ?? $l['totalSubscribers'] ?? 0) . ' contacts)</option>';
            if ($cur) echo '<option value="new">Create a new list: "Velvet Drop members"</option>';
            echo '</select></div><button class="btn ghost">' . ($cur ? 'Change list' : 'Save list and sync') . '</button></form>';
            if ($cur) {
                $last = setting('brevo_last_sync');
                echo '<form method="post" style="margin-top:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="action" value="brevo_sync"><button class="btn">Sync subscribers now</button>'
                   . '<span class="small muted">New sign-ups and unsubscribes go to Brevo instantly. ' . ($last ? 'Last full sync: ' . h(date('M j, g:i a', strtotime($last))) . '.' : 'Not synced yet.') . '</span></form>';
                echo '<p style="margin-top:16px"><a class="btn ghost" href="https://app.brevo.com/marketing-campaign/list" target="_blank" rel="noopener">Write a newsletter in Brevo ↗</a></p>';
            }
            if ($e = setting('brevo_last_error')) echo '<p class="small muted">Last error: ' . h($e) . '</p>';
            echo '</div>';
        }
    }
    echo '<div class="card"><h3>Keep your Brevo account safe</h3><ul class="small" style="line-height:1.7">'
       . '<li>Brevo allows selling adult products, but <b>bans sexually explicit content</b> in emails. Use tasteful photos and wording: say "couples\' massager", not explicit product names.</li>'
       . '<li>Brevo doesn\'t allow emails promoting <b>erection remedies</b> or enhancement pills.</li>'
       . '<li>Only email members who ticked the newsletter box. That list is what this page syncs. Never upload bought or scraped lists.</li>'
       . '<li>Keep subject lines discreet ("New arrivals for you"), as your Privacy Policy promises.</li></ul></div>';
}

// ---------- customers ----------
if ($tab === 'customers') {
    $rows = db()->query("SELECT u.id, u.email, u.name, u.role, u.created_at, COUNT(o.id) n, COALESCE(SUM(CASE WHEN o.status!='cancelled' THEN o.total END),0) spent
        FROM users u LEFT JOIN orders o ON o.user_id=u.id GROUP BY u.id ORDER BY u.id DESC LIMIT 500")->fetchAll();
    $subs = (int)db()->query("SELECT COUNT(*) FROM users WHERE newsletter=1 AND role!='admin'")->fetchColumn();
    $dls = (int)db()->query("SELECT COALESCE(SUM(catalog_downloads),0) FROM users")->fetchColumn();
    echo '<h1>Customers</h1><div class="card" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap"><div style="flex:1"><b>' . $subs . '</b> newsletter subscribers · <b>' . $dls . '</b> catalog downloads</div><a class="btn ghost" href="?tab=customers&amp;export=newsletter">Download subscribers (CSV)</a></div><div class="card scroll"><table class="stack"><thead><tr><th>Name</th><th>Email</th><th>Joined</th><th>Orders</th><th>Spent</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $cid = conversation_for((int)$r['id'])['id'];
        echo '<tr><td>' . h($r['name'] ?: '—') . ($r['role'] === 'admin' ? ' <span class="tag">Admin</span>' : '') . '</td><td>' . h($r['email']) . '</td><td>' . h(date('M j, Y', strtotime($r['created_at'] . ' UTC'))) . '</td><td>' . (int)$r['n'] . '</td><td>' . money((float)$r['spent']) . '</td><td><a href="?tab=chat&amp;conv=' . (int)$cid . '">Message</a></td></tr>';
    }
    echo '</tbody></table></div>';
}

page_end();
