<?php

declare(strict_types=1);

// Both PHPStan and PHP CS Fixer must include the package installer and every extension.
$root = dirname(__DIR__, 2);
$manifest = simplexml_load_file($root . '/pkg_swjprojects.xml');

if ($manifest === false || !isset($manifest->files->folder, $manifest->scriptfile)) {
    throw new RuntimeException('Invalid SW JProjects package manifest.');
}

$paths = [$root . '/' . (string) $manifest->scriptfile];

foreach ($manifest->files->folder as $folder) {
    $paths[] = $root . '/' . (string) $folder;
}

return $paths;
