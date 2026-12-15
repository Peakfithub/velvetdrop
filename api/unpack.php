<?php
// Deploy helper: unpacks the generated product pages, category pages, sitemap and Google feed
// that the daily import uploads as data/gen.zip. Requires the deploy token from inc/secrets.php.
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$token = secret('deploy_token');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$token || !hash_equals($token, (string)($_POST['token'] ?? ''))) {
    http_response_code(403); exit(json_encode(['error' => 'forbidden']));
}
if (!class_exists('ZipArchive')) { http_response_code(500); exit(json_encode(['error' => 'ZipArchive not available'])); }

$zipFile = data_dir() . '/gen.zip';
$tmp = data_dir() . '/gen_tmp';
$root = realpath(APP_ROOT);
$dirs = ['p', 'c', 'shop'];
$files = ['sitemap.xml', 'robots.txt', 'google-shopping.xml'];

function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') { $x = "$d/$f"; is_dir($x) ? rrmdir($x) : unlink($x); }
    rmdir($d);
}

$z = new ZipArchive();
if ($z->open($zipFile) !== true) { http_response_code(400); exit(json_encode(['error' => 'no package'])); }
// only these names may be unpacked
for ($i = 0; $i < $z->numFiles; $i++) {
    $n = $z->getNameIndex($i);
    if (!preg_match('~^((p|c|shop)/[a-z0-9-]+\.html|(p|c|shop)/|sitemap\.xml|robots\.txt|google-shopping\.xml)$~', $n)) {
        $z->close(); http_response_code(400); exit(json_encode(['error' => 'unexpected file', 'name' => $n]));
    }
}
rrmdir($tmp); mkdir($tmp, 0755, true);
$z->extractTo($tmp); $count = $z->numFiles; $z->close();

$done = [];
foreach ($dirs as $d) {
    if (!is_dir("$tmp/$d")) continue;
    $old = "$root/$d.old";
    rrmdir($old);
    if (is_dir("$root/$d")) rename("$root/$d", $old);
    rename("$tmp/$d", "$root/$d");
    rrmdir($old);
    $done[$d] = count(glob("$root/$d/*.html"));
}
foreach ($files as $f) if (is_file("$tmp/$f")) { rename("$tmp/$f", "$root/$f"); $done[$f] = true; }
rrmdir($tmp); @unlink($zipFile);
echo json_encode(['ok' => true, 'entries' => $count, 'installed' => $done]);
