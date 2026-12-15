<?php
// Current server-side name and price for the SKUs in a shopper's bag.
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$cat = catalog();
$out = [];
foreach (array_slice(explode(',', (string)($_GET['skus'] ?? '')), 0, 100) as $sku) {
    if (isset($cat[$sku]) && ($cat[$sku]['stock'] ?? 1) !== 0) $out[$sku] = ['name' => $cat[$sku]['name'], 'price' => round((float)$cat[$sku]['price'], 2), 'deal' => !empty($cat[$sku]['deal'])];
}
echo json_encode($out);
