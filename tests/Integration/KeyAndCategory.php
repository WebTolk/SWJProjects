<?php

declare(strict_types=1);

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Component\SWJProjects\Site\Service\Router;

require __DIR__ . '/bootstrap.php';

// Nested::delete locks tables, committing an open transaction. Isolate the models
// in connection-local tables instead. The category self-join needs MariaDB.
if (stripos($db->setQuery('SELECT VERSION()')->loadResult(), 'mariadb') === false) {
    throw new RuntimeException('Run this test on a local MariaDB test site.');
}

foreach (['keys', 'categories', 'translate_categories', 'projects', 'projects_categories', 'versions', 'translate_projects', 'documentation'] as $name) {
    $table = '#__swjprojects_' . $name;
    $ddl   = $db->setQuery('SHOW CREATE TABLE ' . $table)->loadRow()[1];
    if (!str_starts_with($ddl, 'CREATE TABLE ')) {
        throw new RuntimeException('Unexpected table format');
    }
    $db->setQuery('CREATE TEMPORARY TABLE ' . substr($ddl, strlen('CREATE TABLE ')))->execute();
    if (!str_starts_with($db->setQuery('SHOW CREATE TABLE ' . $table)->loadRow()[1], 'CREATE TEMPORARY TABLE ')) {
        throw new RuntimeException('Missing temporary table ' . $name);
    }
}

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_swjprojects');
Form::addFormPath(JPATH_COMPONENT . '/forms');
$factory = $app->bootComponent('com_swjprojects')->getMVCFactory();
$key     = $factory->createModel('Key', 'Administrator', ['ignore_request' => true]);
$new     = $key->getForm(['id' => 0], false);
$check(!$new->getField('limit_add') && !$new->getFieldAttribute('limit_count', 'readonly'), 'Editable initial quota');

$id      = (int) $key->save(['id' => 0, 'projects' => [1], 'limit' => 1, 'limit_count' => 2, 'state' => 1]);
$balance = static fn (): int => (int) $db->setQuery("SELECT limit_count FROM #__swjprojects_keys WHERE id = $id")->loadResult();
$check($id > 0 && $balance() === 2, 'Initial quota stored');
$key  = $factory->createModel('Key', 'Administrator', ['ignore_request' => true]);
$form = $key->getForm(['id' => $id], false);
$check($form->getFieldAttribute('limit_count', 'readonly') === 'true'
    && $form->getFieldAttribute('limit_count', 'filter') === 'unset' && $form->getField('limit_add'), 'Read-only existing quota');

$row = $key->getTable();
$row->load($id);
$db->setQuery("UPDATE #__swjprojects_keys SET limit_count = 1 WHERE id = $id")->execute();
$row->note = 'Edited after load';
$check($row->store() && $balance() === 1, 'Debit survives a stale table write');
$edit = ['id' => $id, 'limit' => 1, 'limit_count' => 99, 'note' => 'Stale form'];
$check($key->save($edit) && $balance() === 1, 'Submitted balance ignored');
$check($key->save($edit + ['limit_add' => '3']) && $balance() === 4, 'Top-up uses current balance');
foreach (['-1', '1.5', '2147483647', '2147483648'] as $amount) {
    $check(!$key->save($edit + ['limit_add' => $amount]) && $balance() === 4, 'Invalid top-up rejected ' . $amount);
}
$check($key->save(['limit' => 0, 'limit_add' => 2] + $edit) && $balance() === 4, 'Unlimited key ignores hidden fields');
$check($key->save($edit + ['key_regenerate' => 1]) && $balance() === 4, 'Regeneration preserves balance');

$veto = $factory->createModel('Key', 'Administrator', ['ignore_request' => true, 'event_before_save' => 'onTestVeto']);
$seen = null;
$veto->getDispatcher()->addListener('onTestVeto', static function ($event) use (&$seen): void {
    $seen = (int) $event->getItem()->limit_count;
    $event->addResult(false);
});
$check(!$veto->save($edit + ['limit_add' => 2]) && $seen === 6 && $balance() === 4, 'Rejected save rolls back the top-up');

$db->setQuery("INSERT INTO #__swjprojects_categories (id, parent_id, lft, rgt, level, alias, path, state) VALUES
    (1, 0, 0, 19, 0, 'root', '', 1),
    (2, 1, 1, 4, 1, 'used', 'used', -2),
    (3, 2, 2, 3, 2, 'child', 'used/child', -2),
    (4, 1, 5, 6, 1, 'csv', 'csv', -2),
    (5, 1, 7, 8, 1, 'linked', 'linked', -2),
    (6, 1, 9, 14, 1, 'free', 'free', -2),
    (7, 6, 10, 13, 2, 'a', 'free/a', -2),
    (8, 7, 11, 12, 3, 'b', 'free/a/b', -2),
    (9, 1, 15, 16, 1, 'leaf', 'leaf', -2),
    (10, 1, 17, 18, 1, 'last', 'last', 1)")->execute();
foreach (['en-GB', 'ru-RU'] as $lang) {
    $db->setQuery("INSERT INTO #__swjprojects_translate_categories (id, language, title)
        SELECT id, '$lang', alias FROM #__swjprojects_categories WHERE id > 1")->execute();
}
$db->setQuery("INSERT INTO #__swjprojects_projects (id, element, alias, catid, additional_categories, state)
    VALUES (1, 'test', 'test', 3, '4,10', 0)")->execute();
$db->setQuery('INSERT INTO #__swjprojects_projects_categories (project_id, category_id) VALUES (1, 5)')->execute();

$db->setQuery('INSERT INTO #__swjprojects_versions (id, project_id) VALUES (1, 1)')->execute();
$projectModel = $factory->createModel('Project', 'Administrator', ['ignore_request' => true]);
foreach (['project' => 'hits', 'version' => 'downloads'] as $entity => $field) {
    $form = Form::getInstance('test.' . $entity, $entity);
    $check($form->getFieldAttribute($field, 'readonly') === 'true'
        && $form->getFieldAttribute($field, 'filter') === 'unset', "$field is display-only");

    $table = $factory->createModel(ucfirst($entity), 'Administrator', ['ignore_request' => true])->getTable();
    $check($table->load(1), "Load $entity before a concurrent increment");
    $db->setQuery("UPDATE #__swjprojects_{$entity}s SET $field = $field + 1 WHERE id = 1")->execute();
    $table->$field = 99;
    $table->access = 7;
    $check(
        $table->store(true) && $table->load(1) && (int) $table->$field === 1 && (int) $table->access === 7,
        "Editing $entity preserves $field after load"
    );
}

$gallery = $db->quote('{"one":{"text":"A"},"two":{"text":"B","ordering":2}}');
$db->setQuery("INSERT INTO #__swjprojects_translate_projects (id, language, gallery)
    VALUES (1, 'en-GB', $gallery), (1, 'ru-RU', $gallery), (2, 'ru-RU', $gallery)")->execute();
$projectModel->removeGalleryEntry(1, 'ru-RU', 'one');
$read = static fn (int $id, string $lang): array => json_decode($db->setQuery(
    "SELECT gallery FROM #__swjprojects_translate_projects WHERE id = $id AND language = '$lang'"
)->loadResult(), true, 512, JSON_THROW_ON_ERROR);
$check($read(1, 'ru-RU') === ['two' => ['text' => 'B', 'ordering' => 2]]
    && count($read(1, 'en-GB')) === 2 && count($read(2, 'ru-RU')) === 2, 'Delete only the selected gallery entry');
$projectModel->removeGalleryEntry(1, 'ru-RU', 'two');
$check($read(1, 'ru-RU') === [], 'Deleting the last image empties the gallery');

$db->setQuery("INSERT INTO #__swjprojects_projects (id, element, alias) VALUES (2, 'docs', 'docs')")->execute();
$db->setQuery('INSERT INTO #__swjprojects_documentation (id, project_id) VALUES (1, 2)')->execute();
foreach ([1 => 'NOT_EMPTY', 2 => 'HAS_DOCUMENTATION'] as $id => $reason) {
    $ids = [$id];
    $app->getMessageQueue(true);
    $check(
        !$projectModel->delete($ids) && !$ids
        && in_array(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_' . $reason), array_column($app->getMessageQueue(true), 'message'), true),
        "Blocked deletion reports $reason"
    );
}

$db->setQuery("UPDATE #__swjprojects_versions SET alias='release' WHERE id=1")->execute();
$db->setQuery("UPDATE #__swjprojects_documentation SET alias='guide' WHERE id=1")->execute();
$db->setQuery("INSERT INTO #__swjprojects_documentation (id, project_id, alias) VALUES (2, 1, 'guide')")->execute();
$db->setQuery("INSERT INTO #__swjprojects_versions (id, project_id, alias) VALUES (2, 2, 'release')")->execute();
$router = new Router($app, $app->getMenu());
$check($router->getVersionSegment(1, ['view' => 'version']) === [1 => 'release']
    && $router->getDocumentSegment(1, ['view' => 'document']) === [1 => 'guide'], 'Separate version and document segments');
$check($router->getDocumentId('guide', ['id' => 2]) === 1
    && $router->getDocumentId('guide', ['id' => 1]) === 2, 'Document aliases are scoped to a project');
$check($router->getVersionId('release', ['id' => 1]) === 1
    && $router->getVersionId('release', ['id' => 2]) === 2, 'Version aliases are scoped to a project');
$check($router->getProjectsId('child', ['id' => 1]) === 0
    && $router->getProjectsId('child', ['id' => 2]) === 3, 'Category lookup includes its parent');
$check($router->getProjectId('test', ['id' => 2]) === 0
    && $router->getProjectId('test', ['id' => 3]) === 1, 'Project lookup includes its category');

$category = $factory->createModel('Category', 'Administrator', ['ignore_request' => true]);
$category->setCurrentUser(new class () extends User {
    public function authorise($action, $assetname = null)
    {
        return $action === 'core.delete' && $assetname === 'com_swjprojects';
    }
});
foreach ([[], [1], [2], [3], [4], [5], [10], [2, 3, 4, 5]] as $selection) {
    $ids = $selection;
    $check(!$category->delete($ids) && !$ids, 'Protected or empty selection [' . implode(',', $selection) . ']');
}

$ids = [2, 3, 6, 7, 6, 9, 4];
$check($category->delete($ids) && $ids === [6, 7, 8, 9], 'Only free branches deleted once');
$check($db->setQuery('SELECT GROUP_CONCAT(id ORDER BY lft) FROM #__swjprojects_categories')->loadResult() === '1,2,3,4,5,10'
    && (int) $db->setQuery('SELECT rgt FROM #__swjprojects_categories WHERE id = 1')->loadResult() === 11, 'Nested tree retained');
$check($db->setQuery('SELECT GROUP_CONCAT(id ORDER BY id) FROM #__swjprojects_translate_categories')->loadResult() === '2,2,3,3,4,4,5,5,10,10', 'All descendant translations removed');
