<?php
// Branded emails. Every automatic email uses one layout with the Velvet Drop logo, so they look the same
// whether Brevo or the web host sends them. Subject lines stay discreet: no product names.

function mail_esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/**
 * $o keys: preheader, heading, intro (HTML), rows ([label, value] pairs), items (order item rows), totals ([label, value]),
 * button ([label, url]), body (HTML after the button), note (small print), audience ('customer'|'admin')
 */
function email_html(array $o): string {
    $site = cfg('site_url');
    $pink = '#e8336d'; $ink = '#1a0a12'; $mute = '#7a5a6a';
    $h = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"><title>' . mail_esc($o['heading'] ?? 'Velvet Drop') . '</title></head>'
       . '<body style="margin:0;padding:0;background:#f6eef2;-webkit-text-size-adjust:100%">'
       . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . mail_esc($o['preheader'] ?? '') . '&#8203;&nbsp;&#8203;&nbsp;&#8203;&nbsp;</div>'
       . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6eef2"><tr><td align="center" style="padding:24px 12px">'
       . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;color:' . $ink . '">'
       . '<tr><td style="background:#14070d;padding:22px 28px" align="left"><a href="' . $site . '"><img src="' . $site . '/logo/velvet-drop-logo-dark.png" width="190" alt="Velvet Drop" style="display:block;border:0;width:190px;height:auto"></a></td></tr>'
       . '<tr><td style="height:4px;background:' . $pink . ';line-height:4px;font-size:0">&nbsp;</td></tr>'
       . '<tr><td style="padding:30px 28px 8px">';
    if (!empty($o['eyebrow'])) $h .= '<div style="font-size:12px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:' . $pink . ';margin:0 0 8px">' . mail_esc($o['eyebrow']) . '</div>';
    $h .= '<h1 style="margin:0 0 14px;font-family:Georgia,\'Times New Roman\',serif;font-style:italic;font-weight:normal;font-size:28px;line-height:1.25;color:' . $ink . '">' . mail_esc($o['heading'] ?? '') . '</h1>';
    if (!empty($o['intro'])) $h .= '<div style="font-size:15px;line-height:1.65;color:#3d2a34">' . $o['intro'] . '</div>';
    $h .= '</td></tr>';
    // key facts (order number, tracking, etc.)
    if (!empty($o['rows'])) {
        $h .= '<tr><td style="padding:12px 28px 4px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fbf3f7;border-radius:12px">';
        foreach ($o['rows'] as [$k, $v]) $h .= '<tr><td style="padding:10px 16px;font-size:13px;color:' . $mute . ';width:38%;vertical-align:top">' . mail_esc($k) . '</td><td style="padding:10px 16px;font-size:14px;font-weight:bold;color:' . $ink . '">' . $v . '</td></tr>';
        $h .= '</table></td></tr>';
    }
    // order items + totals
    if (!empty($o['items'])) {
        $h .= '<tr><td style="padding:16px 28px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
        foreach ($o['items'] as $it) {
            $h .= '<tr><td style="padding:10px 0;border-bottom:1px solid #f0e2e9;font-size:14px;line-height:1.4">' . mail_esc($it['name']) . ' <span style="color:' . $mute . '">&times; ' . (int)$it['qty'] . '</span></td>'
               . '<td align="right" style="padding:10px 0;border-bottom:1px solid #f0e2e9;font-size:14px;white-space:nowrap">' . mail_esc(money((float)$it['price'] * (int)$it['qty'])) . '</td></tr>';
        }
        foreach (($o['totals'] ?? []) as $i => [$k, $v]) {
            $last = $i === count($o['totals']) - 1;
            $h .= '<tr><td style="padding:' . ($last ? '12px' : '6px') . ' 0 0;font-size:' . ($last ? '16px;font-weight:bold' : '13px;color:' . $mute) . '">' . mail_esc($k) . '</td><td align="right" style="padding:' . ($last ? '12px' : '6px') . ' 0 0;font-size:' . ($last ? '16px;font-weight:bold' : '13px;color:' . $mute) . '">' . mail_esc($v) . '</td></tr>';
        }
        $h .= '</table></td></tr>';
    }
    if (!empty($o['button'])) {
        [$label, $url] = $o['button'];
        $h .= '<tr><td align="center" style="padding:26px 28px 6px"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:999px;background:' . $pink . '">'
            . '<a href="' . mail_esc($url) . '" style="display:inline-block;padding:15px 34px;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:999px">' . mail_esc($label) . '</a></td></tr></table></td></tr>';
    }
    if (!empty($o['body'])) $h .= '<tr><td style="padding:18px 28px 0;font-size:14px;line-height:1.65;color:#3d2a34">' . $o['body'] . '</td></tr>';
    // reassurance strip for customers
    if (($o['audience'] ?? 'customer') === 'customer') {
        $h .= '<tr><td style="padding:26px 28px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #f0e2e9"><tr>'
            . '<td align="center" style="padding:16px 4px 0;font-size:12px;color:' . $mute . '">&#128230;<br>Discreet plain-box shipping</td>'
            . '<td align="center" style="padding:16px 4px 0;font-size:12px;color:' . $mute . '">&#128274;<br>Secure checkout</td>'
            . '<td align="center" style="padding:16px 4px 0;font-size:12px;color:' . $mute . '">&#128172;<br>Real people in support chat</td></tr></table></td></tr>';
    }
    $h .= '<tr><td style="padding:24px 28px 26px;font-size:12px;line-height:1.6;color:' . $mute . '">'
        . (!empty($o['note']) ? $o['note'] . '<br><br>' : '')
        . 'Velvet Drop &middot; operated by Pinservs LLC &middot; 17350 State Hwy 249, Ste 220, Houston, TX 77064 &middot; (361) 557-8353<br>'
        . '<a href="' . $site . '/account/" style="color:' . $pink . '">My account</a> &middot; <a href="' . $site . '/shipping-returns.html" style="color:' . $pink . '">Shipping &amp; returns</a> &middot; <a href="' . $site . '/privacy.html" style="color:' . $pink . '">Privacy</a>'
        . (($o['audience'] ?? 'customer') === 'customer' ? '<br>For adults 18+ only. Questions? Just reply to this email.' : '')
        . '</td></tr></table></td></tr></table></body></html>';
    return $h;
}

// plain-text version for inboxes that don't show HTML
function email_text(array $o): string {
    $t = ($o['heading'] ?? '') . "\n\n" . trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], ["\n", "\n\n"], $o['intro'] ?? '')))) . "\n";
    foreach ($o['rows'] ?? [] as [$k, $v]) $t .= "\n$k: " . html_entity_decode(strip_tags($v));
    if (!empty($o['items'])) { $t .= "\n"; foreach ($o['items'] as $it) $t .= "\n- {$it['name']} x{$it['qty']}  " . money((float)$it['price'] * (int)$it['qty']); }
    foreach ($o['totals'] ?? [] as [$k, $v]) $t .= "\n$k: $v";
    if (!empty($o['button'])) $t .= "\n\n{$o['button'][0]}: {$o['button'][1]}";
    if (!empty($o['body'])) $t .= "\n\n" . trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>'], ["\n", "\n\n", "\n"], $o['body']))));
    return $t . "\n\nVelvet Drop · Pinservs LLC · 17350 State Hwy 249, Ste 220, Houston, TX 77064 · (361) 557-8353\n" . cfg('site_url') . "\n";
}

function send_template(string $to, string $subject, array $o): void {
    if (!empty($GLOBALS['mail_redirect_to'])) $to = $GLOBALS['mail_redirect_to'];  // samples: everything to one inbox
    send_mail($to, ($GLOBALS['mail_subject_prefix'] ?? '') . $subject, email_text($o), email_html($o));
}

function order_items(int $orderId): array {
    $s = db()->prepare('SELECT name, price, qty FROM order_items WHERE order_id=? ORDER BY id'); $s->execute([$orderId]);
    return $s->fetchAll();
}
function order_totals(array $o): array {
    $t = [['Subtotal', money((float)$o['subtotal'])]];
    if ((float)($o['discount'] ?? 0) > 0) $t[] = ['You saved with bundle pricing (included)', money((float)$o['discount'])];
    $t[] = ['Shipping', (float)$o['shipping'] > 0 ? money((float)$o['shipping']) : 'FREE'];
    $t[] = ['Total', money((float)$o['total'])];
    return $t;
}
function ship_to(array $o): string {
    return mail_esc(trim(implode(', ', array_filter([$o['ship_name'] ?? '', $o['ship_addr1'] ?? '', $o['ship_addr2'] ?? '', trim(($o['ship_city'] ?? '') . ', ' . ($o['ship_state'] ?? '') . ' ' . ($o['ship_zip'] ?? ''), ', ')]))));
}
function first_name(?string $name): string { $f = trim(explode(' ', trim((string)$name))[0] ?? ''); return $f !== '' ? $f : 'there'; }

// ---------- customer emails ----------

function mail_welcome(array $u, bool $newsletter): void {
    $site = cfg('site_url');
    send_template($u['email'], 'Welcome to Velvet Drop, ' . first_name($u['name']) . '!', [
        'preheader' => 'Your members\' catalog is ready to download.',
        'eyebrow' => 'Welcome, member',
        'heading' => 'Hi ' . first_name($u['name']) . ', you\'re in.',
        'intro' => '<p style="margin:0 0 12px">Thanks for joining Velvet Drop. Your free members\' catalog is ready: our hand-picked favorites with photos and suggested retail prices. <b>Get discount from retail price online.</b></p>',
        'button' => ['Download your catalog', $site . '/account/catalog.php'],
        'body' => '<p style="margin:0 0 8px"><b>What your account does for you</b></p><ul style="margin:0;padding-left:18px">'
            . '<li>Bundle 3+ items for 10% off, 5+ for 15% off</li><li>Free discreet shipping on orders $49+</li><li>Track orders and chat with our team any time</li><li>Save your 🔥 Favorite fire picks</li></ul>'
            . ($newsletter ? '<p style="margin:14px 0 0">You\'re also on our newsletter for new arrivals and members-only deals. Unsubscribe any time from your account.</p>' : '<p style="margin:14px 0 0">Want members-only deals? <a href="' . $site . '/account/?tab=account" style="color:#e8336d">Turn on the newsletter</a> in your account.</p>'),
    ]);
}

function mail_newsletter_on(array $u): void {
    $site = cfg('site_url');
    send_template($u['email'], 'You\'re on the Velvet Drop list', [
        'preheader' => 'New arrivals and members-only deals, straight to your inbox.',
        'eyebrow' => 'Newsletter',
        'heading' => 'You\'re subscribed, ' . first_name($u['name']) . '.',
        'intro' => '<p style="margin:0">You\'ll be first to hear about new arrivals, restocks and members-only deals. We keep subject lines discreet and never share your email.</p>',
        'button' => ['Shop today\'s deals', $site . '/#deals'],
        'note' => 'Changed your mind? <a href="' . $site . '/account/?tab=account" style="color:#e8336d">Unsubscribe in your account</a>.',
    ]);
}

function mail_order_confirmed(array $o): void {
    $site = cfg('site_url');
    send_template($o['email'], "Order {$o['number']} confirmed", [
        'preheader' => 'Thanks! We\'re getting your order ready to ship discreetly.',
        'eyebrow' => 'Order confirmed',
        'heading' => 'Thank you for your order!',
        'intro' => '<p style="margin:0">We\'ve received your payment and we\'re getting your order ready. It ships in a plain box with no product names on the outside. We\'ll email your tracking number as soon as it\'s on its way.</p>',
        'rows' => [['Order', mail_esc($o['number'])], ['Ships to', ship_to($o)], ['Usually ships', '1&ndash;2 business days']],
        'items' => ($o['_items'] ?? order_items((int)$o['id'])), 'totals' => order_totals($o),
        'button' => ['View your order', $site . '/account/#o' . rawurlencode($o['number'])],
    ]);
}

function mail_order_awaiting_payment(array $o): void {
    $site = cfg('site_url');
    send_template($o['email'], "Order {$o['number']} received", [
        'preheader' => 'Your order is saved. Finish paying in your account to ship it.',
        'eyebrow' => 'Order received',
        'heading' => 'We\'ve saved your order',
        'intro' => '<p style="margin:0">Your order is saved in your account. It ships as soon as payment is complete.</p>',
        'rows' => [['Order', mail_esc($o['number'])], ['Ships to', ship_to($o)]],
        'items' => ($o['_items'] ?? order_items((int)$o['id'])), 'totals' => order_totals($o),
        'button' => ['Complete payment', $site . '/account/#o' . rawurlencode($o['number'])],
    ]);
}

function mail_shipped(array $o, string $carrier, string $tracking, ?string $url): void {
    $site = cfg('site_url');
    send_template($o['email'], "Order {$o['number']} has shipped", [
        'preheader' => 'Your package is on its way in plain, discreet packaging.',
        'eyebrow' => 'On its way',
        'heading' => 'Good news, ' . first_name($o['ship_name'] ?? '') . '! It\'s shipped.',
        'intro' => '<p style="margin:0">Your order is on its way in a plain box with no product names on the label.</p>',
        'rows' => [['Order', mail_esc($o['number'])], ['Carrier', mail_esc($carrier ?: 'See tracking')], ['Tracking number', mail_esc($tracking)], ['Ships to', ship_to($o)]],
        'items' => ($o['_items'] ?? order_items((int)$o['id'])),
        'button' => [$url ? 'Track your package' : 'See tracking in your account', $url ?: $site . '/account/?tab=tracking'],
        'body' => '<p style="margin:0">Tracking can take up to 24 hours to show its first update. You can also find it any time in <a href="' . $site . '/account/?tab=tracking" style="color:#e8336d">your account</a>.</p>',
    ]);
}

function mail_support_reply(array $u, string $message): void {
    $site = cfg('site_url');
    send_template($u['email'], 'New message from Velvet Drop support', [
        'preheader' => mb_substr($message, 0, 90),
        'eyebrow' => 'Support',
        'heading' => 'We replied to your message',
        'intro' => '<p style="margin:0 0 12px">Hi ' . mail_esc(first_name($u['name'] ?? '')) . ', our team sent you a message:</p>'
            . '<div style="border-left:4px solid #e8336d;background:#fbf3f7;padding:14px 16px;border-radius:0 10px 10px 0;font-size:15px;line-height:1.6">' . nl2br(mail_esc(mb_substr($message, 0, 2000))) . '</div>',
        'button' => ['Reply in support chat', $site . '/account/?tab=support'],
    ]);
}

function mail_password_reset(string $email, string $link): void {
    send_template($email, 'Reset your Velvet Drop password', [
        'preheader' => 'This link works once and expires in 1 hour.',
        'eyebrow' => 'Password reset',
        'heading' => 'Choose a new password',
        'intro' => '<p style="margin:0">Someone (hopefully you) asked to reset the password for your Velvet Drop account. The button below works once and expires in 1 hour.</p>',
        'button' => ['Choose a new password', $link],
        'note' => 'Didn\'t ask for this? You can ignore this email. Your password won\'t change.',
    ]);
}

function mail_password_changed(string $email): void {
    send_template($email, 'Your Velvet Drop password was changed', [
        'preheader' => 'If this wasn\'t you, reply right away.',
        'eyebrow' => 'Security',
        'heading' => 'Your password was changed',
        'intro' => '<p style="margin:0">The password for your Velvet Drop account was just changed. If this was you, there\'s nothing to do.</p>',
        'note' => '<b>Wasn\'t you?</b> Reply to this email right away and we\'ll secure your account.',
    ]);
}

// ---------- alerts to the store owner ----------

function mail_admin_paid(array $o): void {
    $site = cfg('site_url');
    send_template(notify_email(), "Paid order {$o['number']} (" . money((float)$o['total']) . ')', [
        'audience' => 'admin', 'eyebrow' => 'New paid order', 'heading' => money((float)$o['total']) . ' from ' . ($o['ship_name'] ?: $o['email']),
        'preheader' => "Order {$o['number']} is paid and ready to place with your supplier.",
        'intro' => '<p style="margin:0">Stripe confirmed payment. Place it with Sex Toy Distributing, then add the tracking number in admin.</p>',
        'rows' => [['Order', mail_esc($o['number'])], ['Customer', mail_esc($o['email'])], ['Ship to', ship_to($o)], ['Phone', mail_esc($o['ship_phone'] ?? '')]],
        'items' => ($o['_items'] ?? order_items((int)$o['id'])), 'totals' => order_totals($o),
        'button' => ['Open order in admin', $site . '/admin/?tab=order&id=' . (int)$o['id']],
    ]);
}

function mail_admin_new_order(array $o): void {
    $site = cfg('site_url');
    send_template(notify_email(), "New order {$o['number']} (" . money((float)$o['total']) . ')', [
        'audience' => 'admin', 'eyebrow' => 'New order', 'heading' => money((float)$o['total']) . ' from ' . ($o['ship_name'] ?: $o['email']),
        'intro' => '<p style="margin:0">A customer placed an order (online payment isn\'t switched on, so collect payment before shipping).</p>',
        'rows' => [['Order', mail_esc($o['number'])], ['Customer', mail_esc($o['email'])], ['Ship to', ship_to($o)]],
        'items' => ($o['_items'] ?? order_items((int)$o['id'])), 'totals' => order_totals($o),
        'button' => ['Open order in admin', $site . '/admin/?tab=order&id=' . (int)$o['id']],
    ]);
}

function mail_admin_support(array $u, string $body, int $convId): void {
    send_template(notify_email(), 'New support message from ' . $u['email'], [
        'audience' => 'admin', 'eyebrow' => 'Support chat', 'heading' => 'New message from ' . ($u['name'] ?: $u['email']),
        'intro' => '<div style="border-left:4px solid #e8336d;background:#fbf3f7;padding:14px 16px;border-radius:0 10px 10px 0;font-size:15px;line-height:1.6">' . nl2br(mail_esc(mb_substr($body, 0, 2000))) . '</div>',
        'button' => ['Reply in admin', cfg('site_url') . '/admin/?tab=chat&conv=' . $convId],
    ]);
}

function mail_admin_new_member(array $u, bool $newsletter): void {
    send_template(notify_email(), 'New member: ' . $u['email'], [
        'audience' => 'admin', 'eyebrow' => 'New member', 'heading' => ($u['name'] ?: 'Someone') . ' just joined',
        'rows' => [['Email', mail_esc($u['email'])], ['Newsletter', $newsletter ? 'Opted in' : 'Not opted in']],
        'button' => ['See customers', cfg('site_url') . '/admin/?tab=customers'],
    ]);
}

// One copy of every automatic email, with made-up customer data, all to one inbox (admin "Send me sample emails").
function mail_samples(string $to): int {
    $GLOBALS['mail_redirect_to'] = $to;
    $GLOBALS['mail_subject_prefix'] = '[Sample] ';
    $u = ['email' => $to, 'name' => 'Ann Rivera'];
    $o = ['id' => 0, 'number' => 'VD-SAMPLE-0001', 'email' => $to, 'subtotal' => 84.85, 'shipping' => 0, 'total' => 84.85, 'discount' => 9.43,
          'ship_name' => 'Ann Rivera', 'ship_addr1' => '412 Oak Lane', 'ship_addr2' => 'Apt 3', 'ship_city' => 'Austin', 'ship_state' => 'TX', 'ship_zip' => '78701', 'ship_phone' => '512-555-0142',
          '_items' => [['name' => 'Rechargeable Silicone Couples Massager', 'price' => 44.96, 'qty' => 1], ['name' => 'Water-Based Lubricant 4 oz', 'price' => 13.46, 'qty' => 2], ['name' => 'Silk Blindfold', 'price' => 12.97, 'qty' => 1]]];
    $n = 0;
    foreach ([
        fn() => mail_welcome($u, true),
        fn() => mail_newsletter_on($u),
        fn() => mail_order_confirmed($o),
        fn() => mail_shipped($o, 'USPS', '9400 1000 0000 0000 0000 00', 'https://tools.usps.com/go/TrackConfirmAction?tLabels=9400100000000000000000'),
        fn() => mail_support_reply($u, "Hi Ann! Yes, it's fully waterproof and comes with a USB charger. Your order ships tomorrow."),
        fn() => mail_password_reset($to, cfg('site_url') . '/account/reset.php'),
        fn() => mail_password_changed($to),
        fn() => mail_order_awaiting_payment($o),
        fn() => mail_admin_paid($o),
        fn() => mail_admin_new_order($o),
        fn() => mail_admin_support($u, 'Is the couples massager waterproof?', 0),
        fn() => mail_admin_new_member($u, true),
    ] as $send) { $send(); $n++; }
    unset($GLOBALS['mail_redirect_to'], $GLOBALS['mail_subject_prefix']);
    return $n;
}
