<?php

// Lists `use App\Domains\<Other>\...` imports inside a domain. Read-only.
// Run from the project root: php scripts/domains/boundaries.php

// Accepted exceptions. Each one is a documented decision, not an oversight.
$allowed = [
    // Product::vendor() links a product to its seller for ownership checks
    'Catalog' => ['Vendors' => ['Models\Vendor']],
];

if (! is_dir('app/Domains')) {
    echo "No app/Domains folder yet.\n";
    exit(0);
}

$violations = [];

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('app/Domains'));

foreach ($files as $file) {
    if (! $file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $path = str_replace('\\', '/', $file->getPathname());

    // The domain this file belongs to, e.g. "Cart" for app/Domains/Cart/Actions/AddToCart.php
    if (! preg_match('#^app/Domains/([^/]+)/#', $path, $own)) {
        continue;
    }

    preg_match_all(
        '/^use App\\\\Domains\\\\([^\\\\]+)\\\\([^;]+);/m',
        file_get_contents($path),
        $matches,
        PREG_SET_ORDER,
    );

    foreach ($matches as $match) {
        if ($match[1] === $own[1]) {
            continue;
        }

        if (in_array($match[2], $allowed[$own[1]][$match[1]] ?? [], true)) {
            continue;
        }

        $violations[] = sprintf('%s imports %s\\%s', $path, $match[1], $match[2]);
    }
}

foreach ($violations as $line) {
    echo "  {$line}\n";
}

echo count($violations) === 0
    ? "No cross-domain imports.\n"
    : count($violations) . " cross-domain import(s). Route each one through an action or an event.\n";

exit(count($violations) === 0 ? 0 : 1);
