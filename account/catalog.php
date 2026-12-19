<?php
// Members-only catalog download. Visitors who aren't signed in are sent to create an
// account (which also joins the newsletter) and come straight back here afterwards.
require __DIR__ . '/../inc/bootstrap.php';

$file = __DIR__ . '/../members/velvet-drop-catalog.pdf';
$u = current_user();
if (!$u) redirect('/account/?mode=register&next=' . rawurlencode('/account/catalog.php'));

if (!is_file($file)) {
    flash('The catalog is being updated. Please try again in a few minutes.');
    redirect('/account/');
}

db()->prepare('UPDATE users SET catalog_downloads = catalog_downloads + 1 WHERE id=?')->execute([$u['id']]);
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="Velvet-Drop-Catalog.pdf"');
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
readfile($file);
