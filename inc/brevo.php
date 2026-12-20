<?php
// Brevo (email newsletter) connection. The API key comes from the BREVO_API_KEY GitHub secret
// (written to inc/secrets.php on deploy). Members who tick the newsletter box are added to one
// Brevo list; unsubscribes made on the site or in Brevo are synced both ways.

function brevo_enabled(): bool { return (bool)secret('brevo_api_key'); }

function brevo_api(string $method, string $path, ?array $body = null, int $timeout = 8): array {
    $ch = curl_init('https://api.brevo.com/v3/' . ltrim($path, '/'));
    $h = ['api-key: ' . secret('brevo_api_key'), 'accept: application/json'];
    if ($body !== null) $h[] = 'content-type: application/json';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $data = json_decode((string)$raw, true);
    return ['ok' => $code >= 200 && $code < 300, 'code' => $code, 'data' => is_array($data) ? $data : [], 'error' => $err ?: (is_array($data) ? ($data['message'] ?? '') : '')];
}

// Send one transactional email through Brevo. Returns false (so the caller can fall back) on any problem.
function brevo_send(string $to, string $subject, string $text, ?string $prepared = null): bool {
    if (!brevo_enabled()) return false;
    $esc = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $esc = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#e8336d">$1</a>', $esc);
    $html = '<!doctype html><html><body style="margin:0;background:#f6eef2;font-family:Arial,Helvetica,sans-serif;color:#1a0a12">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">'
          . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:14px;overflow:hidden">'
          . '<tr><td style="background:#14070d;padding:18px 24px"><img src="' . cfg('site_url') . '/logo/velvet-drop-logo-dark.png" alt="Velvet Drop" width="180" style="display:block;border:0"></td></tr>'
          . '<tr><td style="padding:24px;font-size:15px;line-height:1.6;white-space:normal">' . nl2br($esc) . '</td></tr>'
          . '<tr><td style="padding:16px 24px;background:#fbf3f7;font-size:12px;color:#7a5a6a">Velvet Drop · operated by Pinservs LLC · 17350 State Hwy 249, Ste 220, Houston, TX 77064<br>Questions? Just reply to this email.</td></tr>'
          . '</table></td></tr></table></body></html>';
    $r = brevo_api('POST', 'smtp/email', [
        'sender' => ['name' => cfg('store_name'), 'email' => cfg('mail_from')],
        'replyTo' => ['email' => cfg('mail_from'), 'name' => cfg('store_name')],
        'to' => [['email' => $to]],
        'subject' => $subject,
        'htmlContent' => $prepared ?? $html,
        'textContent' => $text,
        'tags' => ['transactional'],
    ], 8);
    if (!$r['ok']) setting('brevo_last_error', date('c') . ' send "' . mb_substr($subject, 0, 60) . '": ' . ($r['error'] ?: 'HTTP ' . $r['code']));
    return $r['ok'];
}

// DNS records Brevo needs for velvetdrop.us, and whether they're verified
function brevo_domain(): ?array {
    if (!brevo_enabled()) return null;
    $host = parse_url(cfg('site_url'), PHP_URL_HOST);
    $r = brevo_api('GET', 'senders/domains/' . rawurlencode($host));
    return $r['ok'] ? $r['data'] : null;
}

// small key/value store for settings such as the chosen Brevo list
function setting(string $k, ?string $set = null): ?string {
    db()->exec('CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)');
    if ($set !== null) { db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, $set]); return $set; }
    $s = db()->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? null : (string)$v;
}

function brevo_list_id(): ?int { $v = setting('brevo_list_id'); return $v ? (int)$v : null; }

// Add or update one subscriber. Never blocks the shopper for long; failures are recorded for the admin page.
function brevo_subscribe(string $email, string $name = ''): bool {
    if (!brevo_enabled() || !($list = brevo_list_id())) return false;
    $body = ['email' => $email, 'listIds' => [$list], 'updateEnabled' => true, 'emailBlacklisted' => false];
    if ($name !== '') $body['attributes'] = ['FIRSTNAME' => mb_substr(trim(explode(' ', $name)[0]), 0, 50)];
    $r = brevo_api('POST', 'contacts', $body, 5);
    if (!$r['ok']) setting('brevo_last_error', date('c') . ' subscribe ' . $email . ': ' . ($r['error'] ?: 'HTTP ' . $r['code']));
    return $r['ok'];
}

function brevo_unsubscribe(string $email): bool {
    if (!brevo_enabled() || !($list = brevo_list_id())) return false;
    $r = brevo_api('POST', 'contacts/lists/' . $list . '/contacts/remove', ['emails' => [$email]], 5);
    return $r['ok'] || $r['code'] === 400; // 400 = not on the list, which is fine
}

// Push every local subscriber to Brevo, and pull back people who unsubscribed in Brevo emails.
function brevo_sync(): array {
    $list = brevo_list_id();
    if (!brevo_enabled() || !$list) return ['ok' => false, 'msg' => 'Brevo is not connected yet.'];
    $pulled = 0; $offset = 0;
    do {
        $r = brevo_api('GET', "contacts/lists/$list/contacts?limit=500&offset=$offset", null, 20);
        if (!$r['ok']) return ['ok' => false, 'msg' => 'Brevo error: ' . ($r['error'] ?: 'HTTP ' . $r['code'])];
        $contacts = $r['data']['contacts'] ?? [];
        foreach ($contacts as $c) {
            if (!empty($c['emailBlacklisted'])) {
                $s = db()->prepare('UPDATE users SET newsletter=0 WHERE lower(email)=lower(?) AND newsletter=1');
                $s->execute([$c['email']]);
                $pulled += $s->rowCount();
            }
        }
        $offset += 500;
    } while (count($contacts) === 500);
    $subs = db()->query("SELECT email, name FROM users WHERE newsletter=1 AND role!='admin'")->fetchAll();
    $pushed = 0;
    if ($subs) {
        // one import job instead of one request per member
        $csv = "EMAIL;FIRSTNAME\n";
        foreach ($subs as $s) $csv .= str_replace(';', ' ', $s['email']) . ';' . str_replace([';', "\n", "\r"], ' ', trim(explode(' ', (string)$s['name'])[0])) . "\n";
        $r = brevo_api('POST', 'contacts/import', ['fileBody' => $csv, 'listIds' => [$list], 'updateExistingContacts' => true, 'emptyContactsAttributes' => false], 30);
        if (!$r['ok']) return ['ok' => false, 'msg' => 'Brevo import error: ' . ($r['error'] ?: 'HTTP ' . $r['code'])];
        $pushed = count($subs);
    }
    setting('brevo_last_sync', date('c'));
    return ['ok' => true, 'msg' => "Synced: $pushed subscriber" . ($pushed === 1 ? '' : 's') . " sent to Brevo" . ($pulled ? ", $pulled unsubscribe" . ($pulled === 1 ? '' : 's') . " brought back from Brevo" : '') . '.'];
}
