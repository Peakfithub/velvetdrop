<?php
// Stripe webhook: marks orders paid even if the shopper closes the tab before the thank-you page.
// In Stripe: Developers > Webhooks > Add endpoint > https://velvetdrop.us/api/stripe-webhook.php
// Events: checkout.session.completed, checkout.session.async_payment_succeeded
require __DIR__ . '/../inc/bootstrap.php';

$payload = (string)file_get_contents('php://input');
$whsec = secret('stripe_webhook_secret');
if (!stripe_enabled() || !$whsec) { http_response_code(503); exit('Stripe not configured'); }

// verify Stripe's signature
$t = null; $sigs = [];
foreach (explode(',', $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '') as $part) {
    [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
    if ($k === 't') $t = (int)$v;
    if ($k === 'v1') $sigs[] = $v;
}
$expected = hash_hmac('sha256', $t . '.' . $payload, $whsec);
$ok = $t && abs(time() - $t) < 300 && array_filter($sigs, fn($s) => hash_equals($expected, $s));
if (!$ok) { http_response_code(400); exit('Bad signature'); }

$event = json_decode($payload, true);
$type = $event['type'] ?? '';
if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
    // re-reads the session from Stripe before marking anything paid
    stripe_confirm_session((string)($event['data']['object']['id'] ?? ''));
}
http_response_code(200);
echo 'ok';
