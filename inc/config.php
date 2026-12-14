<?php
// Velvet Drop site settings. No passwords belong in this file: it is in the code repository.
return [
    'store_name'    => 'Velvet Drop',
    'site_url'      => 'https://velvetdrop.us',
    'mail_from'     => 'support@velvetdrop.us',
    'free_ship'     => 49.00,   // free shipping at or above this subtotal
    'ship_flat'     => 6.95,    // shipping below the threshold
    'currency'      => 'USD',
    // Bundle & save: number of DIFFERENT products in the bag => percent off those items.
    // Keep in step with bundleTiers in index.html (the store's preview of the discount).
    'bundle_tiers'  => [3 => 10, 5 => 15],
    // One-time code that lets the owner create the first admin account at /admin/setup.php.
    // Only its hash is stored here. It stops working once an admin account exists.
    'setup_code_hash' => '$2y$10$O14PdxCgmWf9E5ixAGqECexIbnQrlqCE4WImV502ZQDSQG1GfeEhG',
];
