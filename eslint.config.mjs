export default [
  {
    ignores: [
      '.idea/**',
      '.webtolk/**',
      '.webtolk_do_not_use/**',
      '.pf/**',
      '.packages/**',
      '.phing/**',
      'logs/**',
      '**/*.min.js',
    ],
  },
  {
    files: ['**/*.js'],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'script',
      globals: {
        Joomla: 'readonly',
        bootstrap: 'readonly',
        window: 'readonly',
        document: 'readonly',
        console: 'readonly',
        navigator: 'readonly',
        sessionStorage: 'readonly',
        FormData: 'readonly',
        XMLHttpRequest: 'readonly',
        self: 'readonly',
        setTimeout: 'readonly',
        clearTimeout: 'readonly',
      },
    },
    rules: {
      'no-undef': 'error',
      'no-unused-vars': ['warn', { args: 'none' }],
    },
  },
  {
    // The field layouts load popup.js before the input scripts.
    files: ['**/field-image{,s}{,.min}.js'],
    languageOptions: { globals: { openPopup: 'readonly' } },
  },
  {
    files: ['**/field-images{,.min}.js'],
    languageOptions: { globals: { dragula: 'readonly' } },
  },
];
