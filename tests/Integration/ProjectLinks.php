<?php

declare(strict_types=1);

use Joomla\CMS\Form\Form;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\ProjectLinksHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Site\Service\AgentPrompt;
use Joomla\Component\SWJProjects\Site\Service\DocumentationLink;
use Joomla\Registry\Registry;

require __DIR__ . '/bootstrap.php';
$app->getSession()->start();

// Use connection-local copies for the two records and their dependent tables.
$tables = [
    'content', 'swjprojects_projects', 'swjprojects_translate_projects',
    'swjprojects_projects_categories', 'swjprojects_versions', 'swjprojects_project_relations',
];
foreach ($tables as $name) {
    $table = '#__' . $name;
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
$options = Form::getInstance('test.swjprojects.options', JPATH_COMPONENT . '/config.xml', ['control' => 'jform'], true, '/config');
$options->bind(['ai_prompt' => '']);
$check($options->getField('ai_prompt')->value === '' && $options->filter(['ai_prompt' => ''])['ai_prompt'] === '', 'Clearing the component template survives Joomla form defaults');
$factory  = $app->bootComponent('com_swjprojects')->getMVCFactory();
$model    = $factory->createModel('Project', 'Administrator', ['ignore_request' => true]);
$catid    = (int) $db->setQuery('SELECT id FROM #__swjprojects_categories WHERE parent_id = 1 AND state = 1 LIMIT 1')->loadResult();
$category = (int) $db->setQuery("SELECT id FROM #__categories WHERE extension = 'com_content' AND published = 1 AND language = '*' AND access = 1 LIMIT 1")->loadResult();
$check($catid > 0 && $category > 0, 'Public categories available');
$db->setQuery("INSERT INTO #__content (id, title, alias, catid, introtext, `fulltext`, state, access,
    language, created, modified, images, urls, attribs, metadesc, metadata)
    VALUES (45, 'SWJ Guide', 'swj-guide', $category, 'Guide', '', 1, 1, '*', NOW(), NOW(), '{}', '{}', '{}', '', '{}')")->execute();
$lang = TranslationHelper::getDefault();
$form = $model->getForm([], false);
$data = [
    'id'             => 0, 'element' => 'swj_link_test', 'alias' => 'swj-link-test', 'catid' => $catid,
    'relations_mode' => $form->getValue('relations_mode'),
    'params'         => ['ai_prompt_override' => "Read <file>.\n{documentation}"],
    'translates'     => [$lang => ['title' => 'SWJ link test']],
    'urls'           => [
        'urls7' => ['type' => 'support', 'source' => 'article', 'value' => 'https://example.org/help', 'article' => 45, 'language' => $lang],
        'urls3' => ['type' => 'documentation', 'source' => 'article', 'article' => 45, 'value' => '/stale', 'language' => $lang],
        'urls9' => ['type' => 'documentation', 'source' => 'category', 'category' => $category, 'title' => 'More', 'language' => $lang],
    ],
];

$db->transactionStart();
try {
    $valid = $model->validate($form, $data);
    $check((bool) $valid, trim('Mixed link form ' . $model->getError()));
    $id = (int) $model->save($valid);
    $check($id > 0, trim('Save mixed rows ' . $model->getError()));
    $item = $model->getItem($id);
    $check($item->params['ai_prompt_override'] === $data['params']['ai_prompt_override'], 'Multiline prompt in project params');
    $markup = LayoutHelper::render('components.swjprojects.project.urls', [
        'item'            => $item,
        'include_buttons' => ['agentprompt', 'support'],
        'exclude_buttons' => [],
    ]);
    $check(substr_count($markup, 'data-swj-agent-prompt') === 1 && str_contains($markup, 'Read &lt;file&gt;.'), 'One escaped preview for the project');
    $check($item->urls === ProjectLinksHelper::normalizeLinks($data['urls']), 'Reopen with same order and active destinations');
    $check($item->urls[0] === ['type' => 'support', 'title' => '', 'value' => 'https://example.org/help'], 'Hidden documentation fields ignored');
    $docs = DocumentationLink::rows($item);
    $check(count($docs) === 2 && $docs[1]['title'] === 'More', 'Two documentation rows');
    $first  = DocumentationLink::url($docs[0]);
    $second = DocumentationLink::url($docs[1]);
    $check($first !== '' && $first !== '/stale' && $second !== '' && $first !== $second, 'Distinct article and category routes');
    $render = static function (object $item): string {
        $displayData = ['item' => $item];
        ob_start();
        require JPATH_ROOT . '/layouts/components/swjprojects/project/urls/documentation.php';

        return ob_get_clean();
    };
    $markup = $render($item);
    $check(substr_count($markup, '<a ') === 2 && str_contains($markup, 'More') && !str_contains($markup, '/stale'), 'Two independent buttons');
    $db->setQuery('UPDATE #__content SET state = 0 WHERE id = 45')->execute();
    $visible = AgentPrompt::render($item, new Registry(), DocumentationLink::resolved($item), []);
    $check(str_starts_with($visible, "Read <file>.\n- More") && substr_count($visible, "\n- ") === 1, 'Only published destinations in the project prompt');
    $check(substr_count($render($item), '<a ') === 1, 'Only the category button remains');
    $check(DocumentationLink::url($docs[0]) === '' && DocumentationLink::url($docs[1]) === $second, 'Unpublished article affects one button only');
    $invalid                             = $data;
    $invalid['urls']['urls3']['article'] = 0;
    $check(!$model->validate($form, $invalid), 'Missing article cannot fall back to stale URL');
    $invalid['urls']['urls3']['article'] = 45;
    $db->setQuery("UPDATE #__content SET language = 'xx-XX' WHERE id = 45")->execute();
    $check(!$model->validate($form, $invalid), 'Wrong language rejected');
    $data['id']                           = $id;
    $data['params']['ai_prompt_override'] = '';
    unset($data['urls']);
    $empty = $model->validate($form, $data);
    $check($empty && $model->save($empty) && $model->getItem($id)->urls === [], 'Remove final row');
    $global = new Registry(['ai_prompt' => 'Use the shared instructions.']);
    $check(AgentPrompt::render($model->getItem($id), $global, [], []) === $global->get('ai_prompt'), 'Clearing the override restores inheritance');

    $previous = ['documentation_source' => 'category', 'documentation_category' => $category, 'title' => 'SEO title'];
    $db->setQuery('UPDATE #__swjprojects_translate_projects SET metadata = ' . $db->quote(json_encode($previous))
        . ' WHERE id = ' . $id . ' AND language = ' . $db->quote($lang))->execute();
    $old = $model->getItem($id);
    $check($old->urls === [ProjectLinksHelper::translatedDocumentation($previous, $lang)], 'Earlier translation appears as a row');
    $check($old->translates[$lang]->metadata === ['title' => 'SEO title'], 'Keep unrelated metadata');
    $data['urls']                          = $old->urls;
    $data['translates'][$lang]['metadata'] = $old->translates[$lang]->metadata;
    $valid                                 = $model->validate($form, $data);
    $check($valid && $model->save($valid) && $model->getItem($id)->urls === $old->urls, 'Save legacy selection once');
} finally {
    $db->transactionRollback();
}
