<?php
// Sends one sample of every automatic email to the store-alert inbox. Called by the "Email samples"
// GitHub workflow with the deploy token, so it works without signing in to admin.
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$token = secret('deploy_token');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$token || !hash_equals($token, (string)($_POST['token'] ?? ''))) {
    http_response_code(403); exit(json_encode(['error' => 'forbidden']));
}
if (rate_limited('mail-samples', 'deploy', 3)) { http_response_code(429); exit(json_encode(['error' => 'too many sample runs, try again in 15 minutes'])); }
$before = setting('brevo_last_error');
$n = mail_samples(notify_email());
$after = setting('brevo_last_error');
echo json_encode(['ok' => true, 'sent' => $n, 'to' => notify_email(), 'via' => brevo_enabled() && $after === $before ? 'brevo' : 'web host (Brevo not ready: ' . ($after ?: 'not connected') . ')']);
