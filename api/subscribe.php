<?php
// Storefront "Get 15% off" signup: saves the email to the subscribers list (see Admin > Email list).
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit(json_encode(['ok' => false])); }
$email = strtolower(trim((string)($_POST['email'] ?? '')));
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit(json_encode(['ok' => false, 'error' => 'Please enter a valid email address.']));
}
if (rate_limited('subscribe', '', 10)) {
    exit(json_encode(['ok' => false, 'error' => 'Too many tries. Please wait a few minutes.']));
}
$s = db()->prepare('INSERT OR IGNORE INTO subscribers(email) VALUES(?)');
$s->execute([$email]);
echo json_encode(['ok' => true, 'already' => $s->rowCount() === 0]);
