<?php
// Favorite fire: a customer's saved products. Guests keep theirs in the browser; signed-in
// customers' favorites are stored here, and the store merges guest favorites in on sign-in.
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$u = current_user();
if (!$u) exit(json_encode(['signedIn' => false]));

$clean = fn($s) => mb_substr(trim((string)$s), 0, 80);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $skus = array_filter(array_map($clean, (array)($_POST['sku'] ?? [])), 'strlen');
    $skus = array_slice(array_values(array_intersect($skus, array_keys(catalog()))), 0, 500);
    if ($act === 'add' || $act === 'merge') {
        $s = db()->prepare('INSERT OR IGNORE INTO favorites(user_id, sku) VALUES(?, ?)');
        foreach ($skus as $k) $s->execute([$u['id'], $k]);
    } elseif ($act === 'remove') {
        $s = db()->prepare('DELETE FROM favorites WHERE user_id=? AND sku=?');
        foreach ($skus as $k) $s->execute([$u['id'], $k]);
    }
}
$s = db()->prepare('SELECT sku FROM favorites WHERE user_id=? ORDER BY created_at DESC');
$s->execute([$u['id']]);
echo json_encode(['signedIn' => true, 'csrf' => csrf_token(), 'skus' => $s->fetchAll(PDO::FETCH_COLUMN)]);
