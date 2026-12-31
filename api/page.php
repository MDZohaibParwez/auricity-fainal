<?php
// Property and project pages with their own link preview (see lib/share.php).
declare(strict_types=1);
foreach (['core', 'storage', 'auth', 'policy', 'packages', 'store', 'share'] as $f) require __DIR__ . "/lib/$f.php";
route_share(is_file(__DIR__ . '/../index.html') && !is_dir(__DIR__ . '/../dist') ? __DIR__ . '/../index.html' : __DIR__ . '/../dist/index.html');
