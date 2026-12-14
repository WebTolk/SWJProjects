<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$paths = require __DIR__ . '/tools/quality/package.php';
$finder = Finder::create()
    ->in(array_filter($paths, 'is_dir'))
    ->name('*.php')
    ->append(array_filter($paths, 'is_file'));

return (new Config())
    ->setFinder($finder)
    ->setUsingCache(false)
    ->setIndent('    ')
    ->setLineEnding("\n")
    ->setRules([
        '@PSR12'                                           => true,
        'array_syntax'                                     => ['syntax' => 'short'],
        'binary_operator_spaces'                           => [
            'operators' => ['=' => 'align', '??=' => 'align', '=>' => 'align_single_space_minimal'],
        ],
        'no_break_comment'                                 => ['comment_text' => 'No break'],
        'no_trailing_comma_in_singleline'                  => true,
        'no_unused_imports'                                => true,
        'no_useless_else'                                  => true,
        'no_unneeded_control_parentheses'                  => true,
        'ordered_imports'                                  => [
            'sort_algorithm' => 'alpha',
            'imports_order'  => ['class', 'function', 'const'],
        ],
        'trailing_comma_in_multiline'                      => ['elements' => ['arrays']],
        'combine_consecutive_issets'                       => true,
        'combine_consecutive_unsets'                       => true,
        'nullable_type_declaration_for_default_null_value' => true,
    ]);
