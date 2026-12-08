<?php

// Domain refactor tool. Run from the project root:
//   php scripts/domains/refactor.php imports
//   php scripts/domains/refactor.php move <old class> <new class>
//   php scripts/domains/refactor.php attach-policy <model class> <policy class>

const SEARCH_DIRS = ['app', 'tests', 'routes', 'config', 'database', 'bootstrap'];

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function run(string $command): void
{
    passthru($command, $code);

    if ($code !== 0) {
        fail("Command failed: {$command}");
    }
}

function phpFiles(): array
{
    $files = [];

    foreach (SEARCH_DIRS as $dir) {
        if (! is_dir($dir)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

function pathFor(string $class): string
{
    return 'app/' . str_replace('\\', '/', substr($class, strlen('App\\'))) . '.php';
}

function namespaceOf(string $class): string
{
    return substr($class, 0, strrpos($class, '\\'));
}

function shortNameOf(string $class): string
{
    return substr($class, strrpos($class, '\\') + 1);
}

// Adds a `use` line for each same-folder class a file refers to
function addSiblingImports(): void
{
    foreach (phpFiles() as $file) {
        if (! str_starts_with($file, 'app/')) {
            continue;
        }

        $source = file_get_contents($file);

        if (! preg_match('/^namespace (App[^;]*);/m', $source, $match)) {
            continue;
        }

        $namespace = $match[1];
        $self = pathinfo($file, PATHINFO_FILENAME);

        // Search the code only, not the existing import lines
        $code = preg_replace('/^use .*;$/m', '', $source);
        $imports = [];

        foreach (glob(dirname($file) . '/*.php') as $sibling) {
            $name = pathinfo($sibling, PATHINFO_FILENAME);

            if ($name === $self || str_contains($source, "use {$namespace}\\{$name};")) {
                continue;
            }

            // Matches `Name::`, `Name::class`, `new Name`, `extends Name`. Not `OtherName`, `\Name`, `$Name`, `->Name`
            if (preg_match('/(?<![\w\\\\$>:])' . preg_quote($name, '/') . '\b/', $code)) {
                $imports[] = "use {$namespace}\\{$name};";
            }
        }

        if ($imports) {
            $source = preg_replace_callback(
                '/^namespace .*;$/m',
                fn (array $m) => $m[0] . "\n\n" . implode("\n", $imports),
                $source,
                1,
            );

            file_put_contents($file, $source);
        }
    }
}

function rewriteReferences(string $content, string $old, string $new): string
{
    // The lookahead stops App\Models\Product from matching App\Models\ProductVariant
    $pattern = '/' . preg_quote($old, '/') . '(?![\w\\\\])/';

    return preg_replace_callback($pattern, fn () => $new, $content);
}

function moveClass(string $old, string $new): void
{
    $oldPath = pathFor($old);
    $newPath = pathFor($new);

    if (! file_exists($oldPath)) {
        if (file_exists($newPath)) {
            echo "Already moved: {$new}\n";

            return;
        }

        fail("Not found: {$oldPath}");
    }

    if (file_exists($newPath)) {
        fail("Target already exists: {$newPath}");
    }

    if (! is_dir(dirname($newPath))) {
        mkdir(dirname($newPath), 0755, true);
    }

    // git mv keeps the file's history
    run('git mv ' . escapeshellarg($oldPath) . ' ' . escapeshellarg($newPath));

    $source = file_get_contents($newPath);
    $source = str_replace('namespace ' . namespaceOf($old) . ';', 'namespace ' . namespaceOf($new) . ';', $source);
    file_put_contents($newPath, $source);

    foreach (phpFiles() as $file) {
        $content = file_get_contents($file);
        $updated = rewriteReferences($content, $old, $new);

        if ($updated !== $content) {
            file_put_contents($file, $updated);
        }
    }

    echo "Moved: {$old} -> {$new}\n";
}

// Laravel only finds policies automatically for models in App\Models, so the moved model names its policy
function attachPolicy(string $model, string $policy): void
{
    $path = pathFor($model);
    $source = file_get_contents($path);

    if (str_contains($source, 'UsePolicy(')) {
        echo "Already attached: {$model}\n";

        return;
    }

    $attribute = '#[\\Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy(\\' . $policy . '::class)]';

    $source = preg_replace_callback(
        '/^class ' . preg_quote(shortNameOf($model), '/') . ' extends/m',
        fn (array $m) => $attribute . "\n" . $m[0],
        $source,
        1,
    );

    file_put_contents($path, $source);

    echo "Attached {$policy} to {$model}\n";
}

$command = $argv[1] ?? '';

match (true) {
    $command === 'imports' => addSiblingImports(),
    $command === 'move' && isset($argv[3]) => moveClass($argv[2], $argv[3]),
    $command === 'attach-policy' && isset($argv[3]) => attachPolicy($argv[2], $argv[3]),
    default => fail('Usage: refactor.php imports | move <old> <new> | attach-policy <model> <policy>'),
};
