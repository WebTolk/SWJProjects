<?php

declare(strict_types=1);

$profile = require dirname(__DIR__, 2) . '/.php-cs-fixer.dist.php';
$rules   = $profile->getRules();

// The full check still reports these. A formatting pass must keep imports,
// parameter types and control flow intact.
$nonFormatting = [
    'no_unused_imports',
    'no_useless_else',
    'nullable_type_declaration_for_default_null_value',
    'combine_consecutive_issets',
    'combine_consecutive_unsets',
];

foreach ($nonFormatting as $name) {
    unset($rules[$name]);
}

// Let PHPCBF handle indentation consistently in mixed PHP/HTML templates.
$rules['statement_indentation'] = false;

return $profile->setRules($rules);
