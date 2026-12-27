<?php

declare(strict_types=1);

use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Router\Route;
use Joomla\Component\SWJProjects\Administrator\Helper\ServerschemeHelper;
use Joomla\Component\SWJProjects\Site\Helper\RouteHelper;
use Joomla\Component\SWJProjects\Site\Service\UpdateDownload;
use Joomla\Module\Swjprojectscategories\Site\Helper\SwjprojectscategoriesHelper;
use Joomla\Module\Swjprojectsversions\Site\Helper\SwjprojectsversionsHelper;
use Joomla\Registry\Registry;

require __DIR__ . '/bootstrap.php';

$scheme = ServerschemeHelper::getServerScheme('joomla', ['filesPath' => ['versions' => __DIR__]]);
$item   = (object) [
    'type'        => 'library',
    'element'     => 'example',
    'client'      => 'site',
    'tag'         => 'stable',
    'version'     => '1.0.0',
    'name'        => 'R&D <工具>',
    'title'       => 'R&D',
    'description' => 'Tom & Jerry',
    'maintainer'  => (object) ['title' => 'A & B', 'website' => 'https://example.org/?a=1&b=2'],
    'id'          => 0,
    'project_id'  => 123,
    'link'        => '/index.php?id=1&amp;catid=2',
    'download'    => '/download?id=1&amp;format=zip',
    'file'        => 'test.zip',
    'changelog'   => new Registry([
        ['type' => 'fix', 'title' => 'Исправлено', 'description' => 'R&D'],
        ['type' => 'fix', 'title' => 'A & B', 'description' => '<tag>'],
    ]),
];
$xml    = static fn (string $type) => simplexml_load_string($scheme->setScheme($type)->renderOutput([$item]));
$update = $xml('updates')->update;
$check((string) $update->name === $item->name && (string) $update->description === $item->description, 'Update text');
$check((string) $update->maintainer === 'A & B' && (string) $update->maintainerurl === $item->maintainer->website, 'Maintainer text');
$check(str_ends_with((string) $update->infourl, '?id=1&catid=2') && (string) $update->infourl['title'] === $item->name, 'Info URL and title');
$check(str_ends_with((string) $update->downloads->downloadurl, '?id=1&format=zip'), 'Download URL');
$check(str_contains((string) $update->changelogurl, 'project_id=123'), 'Changelog identifies the original project');
$app->bootComponent('com_swjprojects')->prepareForm(new Form('com_swjprojects.test'), []);
$categories = new SwjprojectscategoriesHelper();
foreach (['list.ordering', 'c.lft', 'rand()'] as $ordering) {
    $check(is_array($categories->getCategories(new Registry(['ordering' => $ordering]), $app)), 'Category order ' . $ordering);
}
$extension = $xml('collection')->extension;
$check((string) $extension['name'] === 'R&D' && str_ends_with((string) $extension['detailsurl'], '?id=1&catid=2'), 'Collection attributes');
$fixes = $xml('changelogs')->changelog->fix->item;
$check((string) $fixes[0] === 'Исправлено R&D' && (string) $fixes[1] === 'A & B <tag>', 'Two changelog entries');

$category = (int) $db->setQuery('SELECT id FROM #__swjprojects_categories WHERE state=1 AND access IN (0,1) AND parent_id=1 LIMIT 1')->loadResult();
if (!$category) {
    throw new RuntimeException('A public top-level category is required.');
}

$token = bin2hex(random_bytes(6));
$db->transactionStart();
try {
    foreach (['first', 'second', 'hidden'] as $name) {
        $alias   = $name . $token;
        $project = (object) [
            'element' => $alias, 'alias' => $alias, 'catid' => $category, 'state' => 1,
            'visible' => (int) ($name !== 'hidden'), 'download_type' => 'free', 'update_server' => 1,
        ];
        $db->insertObject('#__swjprojects_projects', $project, 'id');
        $ids[$name]  = $project->id;
        $translation = (object) ['id' => $project->id, 'language' => $language, 'title' => $alias, 'introtext' => 'Intro'];
        $db->insertObject('#__swjprojects_translate_projects', $translation);
        $version = (object) ['project_id' => $project->id, 'state' => 1, 'tag' => 'stable', 'major' => 1, 'alias' => '1-0-0'];
        $db->insertObject('#__swjprojects_versions', $version, 'id');
        $versions[$name] = (int) $version->id;
    }

    $factory     = $app->bootComponent('com_swjprojects')->getMVCFactory();
    $canDownload = static function (string $signature) use ($factory, $versions): bool {
        $download = $factory->createModel('Download', 'Site', ['ignore_request' => true]);
        $download->setState('filter.published', 1);
        $download->setState('download.signature', $signature);
        try {
            return (int) $download->getVersion($versions['hidden'])->id === $versions['hidden'];
        } catch (Exception $error) {
            if ($error->getCode() !== 404) {
                throw $error;
            }

            return false;
        }
    };
    $hidden    = (int) $ids['hidden'];
    $signature = UpdateDownload::signature($hidden, $versions['hidden']);
    $check($canDownload($signature), 'Hidden version available to Joomla updates');
    $check(!$canDownload('') && !$canDownload($signature . '0'), 'Direct and tampered links denied');
    $check(!$canDownload(UpdateDownload::signature($hidden, $versions['first'])), 'Signature belongs to one version');
    $check(!$canDownload(UpdateDownload::signature((int) $ids['first'], $versions['hidden'])), 'Signature belongs to one project');
    $db->setQuery("UPDATE #__swjprojects_projects SET update_server=0 WHERE id=$hidden")->execute();
    $check(!$canDownload($signature), 'Disabling updates revokes an existing link');

    $helper = new SwjprojectsversionsHelper();
    $list   = static fn (int $id): array => array_map('intval', array_column($helper->getVersions(
        new Registry(['project' => $id, 'ordering' => 'v.id', 'direction' => 1, 'limit' => 1]),
        $app
    ), 'id'));
    $check($list(0) === [$versions['second']], 'Hidden projects excluded before the module limit');
    $check($list((int) $ids['hidden']) === [], 'Hidden project selected explicitly');
    $check($list((int) $ids['first']) === [$versions['first']], 'Visible project selected explicitly');

    $plugin = $app->bootPlugin('swjprojects', 'content');
    $render = static function (string $text) use ($plugin): string {
        $subject = (object) ['text' => $text];
        $plugin->onContentPrepare(new ContentPrepareEvent('onContentPrepare', [
            'context' => 'com_content.article', 'subject' => $subject, 'params' => new Registry(), 'page' => 0,
        ]));

        return $subject->text;
    };
    $link     = "{swjprojects project_id={$ids['first']} tmpl=link}";
    $card     = "{swjprojects project_id={$ids['second']}}";
    $expected = $render($link) . $render($card);
    $check(str_contains($expected, 'first' . $token) && str_contains($expected, '<h4>second' . $token), 'Link and default layout');
    $check($render($link . $card) === $expected, 'Independent layouts');
    $check($render($link . '{swjprojects tmpl=link}' . $card) === $expected, 'Missing ID does not repeat the project or stop rendering');
    $check($render("{swjprojects  tmpl=link \n project_id={$ids['first']}}") === $render($link), 'Whitespace and attribute order');
    $other = '<a href="index.php?option=com_swjprojects&view=version&id=41">Version</a>';
    $links = $expectedLinks = $other;
    foreach (['first', 'second'] as $name) {
        $route = RouteHelper::getProjectRoute($ids[$name], $category);
        $href  = $name === 'first' ? $route : htmlspecialchars($route, ENT_QUOTES, 'UTF-8');
        $links .= '<a href="' . $href . '">' . $name . '</a>';
        $expectedLinks .= '<a href="' . Route::_($route) . '">' . $name . '</a>';
    }
    $check($render($links) === $expectedLinks, 'Mixed SEF links keep their own targets and positions');
} finally {
    $db->transactionRollback();
}
