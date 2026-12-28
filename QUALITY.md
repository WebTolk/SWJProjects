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

## Paid download integration test

Install the current build on a local Joomla test site. Set `SWJ_TEST_ROOT` to its Joomla root and run `php tests/Integration/DownloadQuota.php`. The test uses PHP mysqli and cURL, a configured `live_site` URL and local MySQL or MariaDB. Both hosts must resolve to loopback. Use a published public category, writable version storage and at least two web workers. The database user must be able to see its own queries in `information_schema.processlist`. The test covers direct requests for missing and empty files, fallback by project ID and element, and key and download counters.

The test inserts temporary projects, versions, keys and files, then removes them in a finally block. It checks that hidden downloads reject direct URLs even with a valid licence. It locks the licence until both HTTP requests reach the database write. Expect one file, one HTTP 403, one debit and one download. The server counts a download once the complete file has been read and the database write succeeds, before sending headers. A later client disconnect does not refund the quota.

## Project and version checks for 2.9

Run `php tests/Integration/KeyAndCategory.php` on a local MariaDB test site with the installed package and `SWJ_TEST_ROOT` set as above. The database user needs temporary table and table lock privileges. The test uses connection-local copies of the table definitions. MariaDB supports the category self-join on a temporary table. It checks stale key edits, top-up limits and rollback, main and additional project links, overlapping selections and translated subtrees. It also checks that a concurrent increment survives an edit, that gallery removal respects project and language, and that deletion warnings identify the dependency. Routing checks resolve identical aliases under different parents and distinguish version and document IDs in the same request.

For an upgrade test, install the public `2.8.0` package first. Verify both manifest versions. The bundled SQL marker `2.8.0.3` identifies a migration within that release. Seed projects, linked categories, translations, an archive and existing keys. Compare the data after installing the new ZIP directly. Check that the key index is unique. In a separate run, a duplicate key must stop the upgrade and leave the existing keys intact.

With `JOOMLA_ROOT` set as above, run `php tests/Integration/ProjectPresentation.php`. It loads the CMS libraries and the component language files without a site database.

With the current package installed and `SWJ_TEST_ROOT` set as for the quota test, run `php tests/Integration/ProjectOutput.php`. Use a public top-level category and enable the Joomla update server scheme and SW JProjects content plugins. This checks XML text and URLs, independent shortcodes, signed downloads for hidden versions, and visibility before the versions module applies its limit. It also checks the form hook, category ordering, changelog URLs and mixed SEF links in content. The database fixtures are rolled back.

On a local test site, use two disposable projects with two translations and a version with a download, a nonzero download count and a security changelog entry.

1. In the versions list, click **Duplicate**. Saving into the same project with the same number must fail. Change the project, edit one translated entry and upload a different archive. Check the original file and counter, the new ID, unpublished state, zero downloads, both translations, severity and access. Repeat with **Save as Copy** and a different version number.
2. In the project URLs tab, add two Documentation rows and a Support row. Select a Joomla article and a category independently. Switch a row to Support and check that only its address is required. Check the order and titles after saving. Follow each link as a guest from the project, versions list and version page. Check all-language content, wrong-language validation, publication dates and restricted access. Remove the documentation rows to check the built-in link. Run `php tests/Integration/ProjectLinks.php` on the local MariaDB site with a public SW JProjects category and a public Joomla article category available in all languages. This test uses connection-local tables and checks the earlier translated settings.
3. Add two gallery images. Click the remove icon on one, reload and verify that the other image is intact. Remove the remaining image by clicking the button padding. Delete only the fixtures created for these checks.

## Frontend

On the local test site, open a project and choose **Use your agent**. Compare the preview with the pasted text. Check that the selected version and visible documentation links match the page. A paid download or a login URL must never appear in the prompt. Deny clipboard access and check manual selection if both copy methods fail. Close with Escape and repeat on a narrow screen.

Change the shared template in component options. Verify a project override across site languages, then clear it to restore inheritance. An empty shared template should hide the button for projects without an override.

```sh
eslint "com_swjprojects/**/*.js" "plg_*/**/*.js"
stylelint "com_swjprojects/**/*.css"
```

The standard frontend run skips minified copies. For a release, also check the syntax of every bundled script and compare the files in the ZIP with the manifest. Run the browser tests on the test site after any formatting change.
