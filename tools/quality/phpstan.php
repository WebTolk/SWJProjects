<?php

declare(strict_types=1);

$joomla = getenv('JOOMLA_ROOT');

if (!$joomla || !is_file($joomla . '/libraries/vendor/autoload.php')) {
    throw new RuntimeException('Set JOOMLA_ROOT to an unpacked Joomla CMS distribution with its libraries.');
}

$components = [];

foreach (['administrator/components', 'components', 'api/components'] as $client) {
    foreach (glob($joomla . '/' . $client . '/com_*/src', GLOB_ONLYDIR) as $directory) {
        if (basename(dirname($directory)) !== 'com_swjprojects') {
            $components[] = $directory;
        }
    }
}

return [
    'parameters' => [
        'paths'           => require __DIR__ . '/package.php',
        'bootstrapFiles'  => [__DIR__ . '/bootstrap.php', $joomla . '/libraries/vendor/autoload.php'],
        'scanDirectories' => $components,
        'scanFiles'       => [$joomla . '/includes/defines.php', $joomla . '/libraries/loader.php'],
    ],
];
