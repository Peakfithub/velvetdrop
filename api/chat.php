<?php
// Support chat API. Customers see only their own conversation; admins pass ?conv=ID.
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$u = current_user();
if (!$u) { http_response_code(401); exit(json_encode(['error' => 'Please sign in.'])); }
$isAdmin = $u['role'] === 'admin';

if ($isAdmin) {
    $cid = (int)($_GET['conv'] ?? $_POST['conv'] ?? 0);
    $s = db()->prepare('SELECT * FROM conversations WHERE id=?'); $s->execute([$cid]);
    $conv = $s->fetch();
    if (!$conv) { http_response_code(404); exit(json_encode(['error' => 'Conversation not found.'])); }
} else {
    $conv = conversation_for((int)$u['id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $body = (string)($_POST['body'] ?? '');
    if (trim($body) === '') { http_response_code(422); exit(json_encode(['error' => 'Message is empty.'])); }
    post_message((int)$conv['id'], $isAdmin ? 'admin' : 'customer', $body);
    if (!$isAdmin && (int)$conv['admin_unread'] === 0) {
        // first unread message in a while: let the store owner know by email
        mail_admin_support($u, $body, (int)$conv['id']);
    }
    if ($isAdmin && (int)$conv['cust_unread'] === 0) {
        // customer has read everything so far: email them that the team replied (once, until they read it)
        $c = db()->prepare('SELECT email, name FROM users WHERE id=?'); $c->execute([$conv['user_id']]);
        if ($cust = $c->fetch()) mail_support_reply($cust, $body);
    }
}

$after = (int)($_GET['after'] ?? 0);
$s = db()->prepare('SELECT id,sender,body,created_at FROM messages WHERE conv_id=? AND id>? ORDER BY id LIMIT 200');
$s->execute([$conv['id'], $after]);
$rows = array_map(fn($m) => ['id' => (int)$m['id'], 'sender' => $m['sender'], 'body' => $m['body'], 'at' => $m['created_at'] . 'Z'], $s->fetchAll());

$col = $isAdmin ? 'admin_unread' : 'cust_unread';
db()->prepare("UPDATE conversations SET $col=0 WHERE id=?")->execute([$conv['id']]);
echo json_encode(['messages' => $rows]);
