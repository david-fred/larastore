<?php

// Checks cross-domain imports. Read-only.
// Rule: a domain may use another domain's Actions and Events. It may not import another domain's Models or internals.
// Run from the project root: php scripts/domains/boundaries.php

// Accepted exceptions. Each one is a documented decision, not an oversight.
$allowed = [
    // Product::vendor() links a product to its seller for ownership checks
    'Catalog' => ['Vendors' => ['Models\Vendor']],
];

// The parts of a domain that other domains may depend on
$publicParts = ['Actions', 'Events', 'Enums'];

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
        [, $otherDomain, $rest] = $match;

        if ($otherDomain === $own[1]) {
            continue;
        }

        if (in_array(explode('\\', $rest)[0], $publicParts, true)) {
            continue;
        }

        if (in_array($rest, $allowed[$own[1]][$otherDomain] ?? [], true)) {
            continue;
        }

        $violations[] = sprintf('%s imports %s\\%s', $path, $otherDomain, $rest);
    }
}

foreach ($violations as $line) {
    echo "  {$line}\n";
}

echo count($violations) === 0
    ? "No cross-domain imports.\n"
    : count($violations).' cross-domain import(s). Route each one through an action or an event.'."\n";

exit(count($violations) === 0 ? 0 : 1);
