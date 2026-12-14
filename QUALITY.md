# Quality checks for SW JProjects

Use the PHP and frontend QA tools registered in ProcessForge, or compatible executables on your PATH. Run the commands from this checkout. The QA files stay outside the Joomla package.

## PHP style

The default PHPCS profile follows the [Joomla coding guide](https://manual.joomla.org/docs/get-started/codestyle/). It uses PSR-12 with the 560 character line limit of [Joomla 5.4.8](https://github.com/joomla/joomla-cms/blob/5.4.8/ruleset.xml) and [Joomla 6.1.1](https://github.com/joomla/joomla-cms/blob/6.1.1/ruleset.xml). The exceptions for individual CMS files do not apply to this extension. Run the built-in PSR12 standard separately to see its normal line length warnings.

```sh
phpcs -s
php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php
```

For the independent PSR-12 check, pass the installer and the extension directories from the manifest. In PowerShell, with PHPCS on PATH, use the following commands.

```powershell
$package = [xml](Get-Content -Raw -LiteralPath pkg_swjprojects.xml)
$paths = @($package.extension.scriptfile) + @($package.extension.files.folder | ForEach-Object { $_.InnerText })
phpcs -s --standard=PSR12 --extensions=php @paths
```

When adding an extension, include its directory in `phpcs.xml.dist`. PHP CS Fixer and PHPStan read the package manifest through `tools/quality/package.php`. PHP files use four spaces and LF. Keep the names of Joomla callbacks and overrides compatible with the CMS.

## Formatting the 2.8 branch

The full dry run can suggest changes to types, imports and control flow. For a formatting-only change, use the smaller profile followed by PHPCBF. PHPCBF handles indentation in mixed PHP/HTML templates. Save the original working files first and review the diff before installing the package.

```powershell
php-cs-fixer fix --config=tools/quality/format.php
phpcbf --standard=ruleset.xml --extensions=php @paths
php-cs-fixer fix --dry-run --config=tools/quality/format.php
phpcs -s
```

In the commands above, `$paths` is the package file list from the PSR-12 check. A clean formatting dry run can still leave findings in the full profile. Review automated changes to template whitespace and retain the output of inline scripts.

## Static analysis and unit tests

Set `JOOMLA_ROOT` to an unpacked, trusted Joomla distribution that includes Composer dependencies. Run PHPStan once for each supported CMS series. The bootstrap loads the class definitions without starting the website or reading its database. Level 5 reports include findings in dynamic Joomla layouts. Review findings in their calling context.

```sh
phpstan analyse -c phpstan.neon.dist --memory-limit=768M
phpunit --configuration phpunit.xml.dist
```

## Frontend

```sh
eslint "com_swjprojects/**/*.js" "plg_*/**/*.js"
stylelint "com_swjprojects/**/*.css"
```

The standard frontend run skips minified copies. For a release, also check the syntax of every bundled script and compare the files in the ZIP with the manifest. Run the browser tests on the test site after any formatting change.
