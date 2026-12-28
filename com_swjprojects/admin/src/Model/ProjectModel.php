<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright  Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Event\Finder\AfterSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Helper\ImagesHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\ProjectLinksHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelations;
use Joomla\Component\SWJProjects\Administrator\Traits\CleanSiteCacheTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Joomla\Utilities\ArrayHelper;

use function array_diff;
use function array_filter;
use function array_intersect;
use function defined;
use function explode;
use function file_get_contents;
use function implode;
use function is_file;
use function md5;
use function serialize;
use function str_replace;

class ProjectModel extends AdminModel
{
    use CleanSiteCacheTrait {
        cleanCache as private cleanProjectCache;
    }

    private bool $deferCacheCleaning = false;

    protected function cleanCache($group = null)
    {
        if (!$this->deferCacheCleaning) {
            $this->cleanProjectCache($group);
        }
    }

    /**
     * Abstract method for getting the form from the model.
     *
     * @param   array    $data      Data for the form.
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
     *
     * @return  Form|boolean  A Form object on success, false on failure.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $app  = Factory::getApplication();
        $form = $this->loadForm('com_swjprojects.project', 'project', ['control' => 'jform', 'load_data' => $loadData]);
        if (empty($form)) {
            return false;
        }

        // Modify the form based on Edit State access controls
        if (!$app->getIdentity()->authorise('core.edit.state', 'com_swjprojects')) {
            $form->setFieldAttribute('state', 'disabled', 'true');
            $form->setFieldAttribute('state', 'filter', 'unset');
            $form->setFieldAttribute('show_noauth', 'disabled', 'true');
            $form->setFieldAttribute('show_noauth', 'filter', 'unset');
        }

        $groups = $this->projectRelations();
        $legacy = $groups->isLegacy();
        $form->removeField($legacy ? 'external_relations' : 'relations');
        $form->setValue('relations_mode', null, $legacy ? 'legacy' : 'groups');

        if ($legacy || !$app->getIdentity()->authorise('core.edit', 'com_swjprojects')) {
            foreach (['related_projects', 'relations_revision', 'relations_confirm'] as $name) {
                $form->removeField($name);
            }
        }

        return $form;
    }

    private function projectRelations(): ProjectRelations
    {
        return Factory::getApplication()->bootComponent('com_swjprojects')->getProjectRelations();
    }

    public function clearRelationCache(): void
    {
        $this->cleanCache();
    }

    /**
     * Method to validate the form data.
     *
     * @param   Form    $form   The form to validate against.
     * @param   array   $data   The data to validate.
     * @param   string  $group  The name of the field group to validate.
     *
     * @return  array|boolean  Array of filtered data if valid, false otherwise.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function validate($form, $data, $group = null)
    {
        $translates = (!empty($data['translates'])) ? $data['translates'] : [];

        // A posted group marker distinguishes an empty selection from an omitted control.
        $copy            = in_array(Factory::getApplication()->getInput()->getCmd('task'), ['save2copy', 'project.save2copy'], true);
        $groupSubmitted  = !$copy && !empty($data['relations_revision']);
        $selectionEmpty  = empty($data['related_projects']);
        $editorSubmitted = !empty($data['relations_mode']);

        // Main validate
        if (!$data = parent::validate($form, $data, $group)) {
            return $data;
        }

        // FormField::filter returns '' for an empty optional field even with
        // filter="unset". A retry must leave the stored ordering untouched.
        unset($data['ordering']);

        if ($groupSubmitted && $selectionEmpty) {
            $data['related_projects'] = [];
        }

        if (!$groupSubmitted) {
            unset($data['related_projects'], $data['relations_revision'], $data['relations_confirm']);
        }

        if (!$editorSubmitted) {
            unset($data['relations_mode'], $data['external_relations']);
        }

        if ($editorSubmitted && empty($data['urls'])) {
            $data['urls'] = [];
        }

        $number = 0;
        foreach ($data['urls'] ?? [] as $row) {
            ++$number;
            $link = ProjectLinksHelper::normalizeLink($row);
            if ($link === null || !$this->hasValidLinkTarget($link)) {
                $this->setError(Text::sprintf('COM_SWJPROJECTS_PROJECT_LINK_INVALID', $number));

                return false;
            }
        }

        // Translates validate
        $forms = $this->getTranslateForms(false);

        $data['translates'] = [];
        foreach ($forms as $code => $form) {
            $translate = (!empty($translates[$code])) ? $translates[$code] : [];

            if (!$validate = parent::validate($form, $translate, $group)) {
                return $validate;
            }

            $data['translates'][$code] = $validate;
        }

        return $data;
    }

    private function hasValidLinkTarget(array $link): bool
    {
        $source = $link['source'] ?? 'url';
        if ($source === 'url') {
            return true;
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('id')
            ->from($db->quoteName($source === 'category' ? '#__categories' : '#__content'))
            ->where('id = ' . (int) $link[$source]);

        if (isset($link['language'])) {
            $query->whereIn($db->quoteName('language'), ['*', $link['language']], ParameterType::STRING);
        }

        if ($source === 'category') {
            $query->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'));
        }

        return (bool) $db->setQuery($query)->loadResult();
    }

    /**
     * Method for getting the translate forms from the model.
     *
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
     * @param   boolean  $clear     Optional argument to force load a new forms.
     *
     * @return  array  Translates forms array on success, false on failure.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function getTranslateForms($loadData = true, $clear = false)
    {
        $translates = new Registry();

        // Get data
        if ($loadData) {
            $registry   = new Registry($this->loadFormData());
            $translates = new Registry($registry->get('translates'));
        }

        $forms = [];
        $name  = 'com_swjprojects.project';
        $file  = JPATH_COMPONENT . '/forms/translate_project.xml';
        if (!is_file($file)) {
            throw new \RuntimeException('Could not load translate form file', 500);
        }

        foreach (TranslationHelper::getCodes() as $code) {
            $default = ($code == TranslationHelper::getDefault());
            $source  = $name . '_' . str_replace('-', '_', $code);
            $options = ['control' => 'jform[translates][' . $code . ']'];

            // Create a signature hash
            $hash = md5($source . serialize($options));

            // Check if we can use a previously loaded form
            if (!$clear && isset($this->_forms[$hash])) {
                $forms[$code] = $this->_forms[$hash];

                continue;
            }

            $xml = file_get_contents($file);

            // Set required
            if ($default) {
                $xml = str_replace('translate_required', 'required', $xml);
            }

            // Replace translate code
            $xml = str_replace('[translate]', $code, $xml);

            // Load form
            if (!$form = Form::getInstance($source, $xml, $options)) {
                continue;
            }

            // Add fields
            Form::addFieldPath(JPATH_COMPONENT . '/models/fields');

            // Load data
            if ($loadData && !empty($translates->get($code))) {
                $formData = $translates->get($code);
            } else {
                $formData = [];
            }

            // Allow for additional modification of the form, and events to be triggered
            $this->preprocessForm($form, $formData);

            // Load the data into the form after the plugins have operated
            $form->bind($formData);

            $forms[$code]        = $form;
            $this->_forms[$hash] = $form;
        }

        return $forms;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return  mixed  The data for the form.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function loadFormData()
    {
        $data = Factory::getApplication()->getUserState('com_swjprojects.edit.project.data', []);
        if (empty($data)) {
            $data = $this->getItem();
            if ($data && (empty($data->id) || (int) $data->show_noauth === -1)) {
                $data->show_noauth = '';
            }
        } elseif (is_array($data)) {
            // A failed submit is reloaded from Joomla's edit state. Keep unrelated
            // edits, but never let a stale selection remove newly added members.
            $item              = $this->getItem();
            $data['hits']      = $item->hits ?? 0;
            $data['downloads'] = $item->downloads ?? 0;
            $changed           = ($data['relations_mode'] ?? null) !== $item->relations_mode;

            if ($changed) {
                $data['relations_mode'] = $item->relations_mode;
                $data['relations']      = $data['external_relations'] = $item->relations;
            }

            if ($item->relations_mode === 'groups') {
                if ($changed || ($data['relations_revision'] ?? null) !== $item->relations_revision) {
                    $data['related_projects']   = $item->related_projects;
                    $data['relations_revision'] = $item->relations_revision;
                }

                $data['relations_confirm'] = '';
            }
        }

        $this->preprocessData('com_swjprojects.project', $data);

        return $data;
    }

    /**
     * Method to get project data.
     *
     * @param   integer  $pk  The id of the project.
     *
     * @return  mixed  Project object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            // Convert the joomla field value to array
            $registry     = new Registry($item->joomla);
            $item->joomla = $registry->toArray();

            // Convert the urls field value to typed project links.
            $item->urls = ProjectLinksHelper::normalizeLinks($item->urls);

            // Convert the relations field value to array
            $registry        = new Registry($item->relations);
            $item->relations = $registry->toArray();

            $groups               = $this->projectRelations();
            $item->relations_mode = $groups->isLegacy() ? 'legacy' : 'groups';

            if ($item->relations_mode === 'groups') {
                $item->external_relations = $item->relations;
                $id                       = (int) ($item->id ?? 0);
                $item->related_projects   = $groups->peers($id);
                $item->relations_revision = ProjectRelations::revision([$id, ...$item->related_projects]);
            }

            // Convert the params field value to array
            $registry     = new Registry($item->params);
            $item->params = $registry->toArray();

            // Convert the additional_categories field value to array
            $item->additional_categories = !empty($item->additional_categories) ? explode(',', $item->additional_categories) : [];

            // Default values
            $item->translates = [];
            $item->downloads  = 0;

            // Set values
            if (!empty($item->id)) {
                $db = $this->getDatabase();

                // Set translates
                $query = $db->getQuery(true)
                    ->select('*')
                    ->from('#__swjprojects_translate_projects')
                    ->where('id = ' . $item->id);
                $db->setQuery($query);
                $item->translates = $db->loadObjectList('language');

                foreach ($item->translates as &$translate) {
                    // Convert the gallery field value to array
                    $registry           = new Registry($translate->gallery);
                    $translate->gallery = $registry->toArray();

                    // Convert the payment field value to array
                    $registry           = new Registry($translate->payment);
                    $translate->payment = $registry->toArray();

                    // Convert the metadata field value to array
                    $registry            = new Registry($translate->metadata);
                    $translate->metadata = $registry->toArray();
                    $link                = ProjectLinksHelper::translatedDocumentation($translate->metadata, $translate->language);
                    if ($link !== null) {
                        $item->urls[] = $link;
                        unset(
                            $translate->metadata['documentation_source'],
                            $translate->metadata['documentation_category'],
                            $translate->metadata['documentation_article']
                        );
                    }
                }

                // Set downloads
                $query = $db->getQuery(true)
                    ->select('SUM(downloads)')
                    ->from('#__swjprojects_versions')
                    ->where('project_id = ' . $item->id);
                $db->setQuery($query);
                $item->downloads = $db->loadResult();
            }
        }

        return $item;
    }

    /**
     * Method to save the form data.
     *
     * @param   array  $data  The form data.
     *
     * @return  boolean  True on success.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function save($data)
    {
        unset($data['hits'], $data['downloads']);

        // Joomla submits an empty string for Use Global. Keep it distinct from an explicit No.
        if (!Factory::getApplication()->getIdentity()->authorise('core.edit.state', 'com_swjprojects')) {
            unset($data['show_noauth']);
        } elseif (($data['show_noauth'] ?? null) === '') {
            $data['show_noauth'] = -1;
        }

        $pk    = (!empty($data['id'])) ? $data['id'] : (int) $this->getState($this->getName() . '.id');
        $table = $this->getTable();
        $isNew = true;

        // Load the row if saving an existing item
        if ($pk > 0) {
            $table->load($pk);
            $isNew = false;
        }

        // Check element is already exist
        $element      = str_replace(' ', '', $data['element']);

        $checkElement = $this->getTable();
        $checkElement->load(['element' => $element]);
        if (!empty($checkElement->id) && ($checkElement->id != $pk || $isNew)) {
            $element = $this->generateNewElement($element);
            Factory::getApplication()->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_ELEMENT_NOT_UNIQUE'), 'warning');
        }
        $data['element'] = $element;

        // Prepare alias field data
        $alias = (!empty($data['alias'])) ? $data['alias'] : $data['translates'][TranslationHelper::getDefault()]['title'];
        if (Factory::getContainer()->get('config')->get('unicodeslugs') == 1) {
            $alias = OutputFilter::stringURLUnicodeSlug($alias);
        } else {
            $alias = OutputFilter::stringURLSafe($alias);
        }
        if (empty(($alias))) {
            $alias = Factory::getDate()->toUnix();
        }

        // Check alias is already exist
        $checkAlias = $this->getTable();
        $checkAlias->load(['alias' => $alias]);
        if (!empty($checkAlias->id) && ($checkAlias->id != $pk || $isNew)) {
            $alias = $this->generateNewAlias($alias);
            Factory::getApplication()->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_ALIAS_EXIST'), 'warning');
        }
        $data['alias'] = $alias;

        // Prepare additional_categories field data
        $additional_categories = false;
        if (isset($data['additional_categories'])) {
            $additional_categories         = (!empty($data['additional_categories'])) ? $data['additional_categories'] : [];
            $data['additional_categories'] = implode(',', $additional_categories);
        }

        // Prepare maintainer relation
        if (isset($data['maintainer_id'])) {
            $data['maintainer_id'] = (int) $data['maintainer_id'];

            if ($data['maintainer_id'] > 0) {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__swjprojects_maintainers'))
                    ->where($db->quoteName('id') . ' = ' . (int) $data['maintainer_id']);
                $db->setQuery($query);

                if (!(int) $db->loadResult()) {
                    $data['maintainer_id'] = 0;
                }
            }
        }

        // Prepare joomla field data
        if (isset($data['joomla'])) {
            if (!empty($data['joomla']['type'])) {
                if ($data['joomla']['type'] == 'plugin' || $data['joomla']['type'] == 'package') {
                    $data['joomla']['client_id'] = 0;
                } elseif ($data['joomla']['type'] == 'component' || $data['joomla']['type'] == 'package') {
                    $data['joomla']['client_id'] = 1;
                }

                $registry       = new Registry($data['joomla']);
                $data['joomla'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
            } else {
                $data['joomla'] = '';
            }
        }

        // Prepare urls field data
        if (isset($data['urls'])) {
            $data['urls'] = ProjectLinksHelper::toJson($data['urls']);
        }

        $groups    = $this->projectRelations();
        $mode      = $data['relations_mode'] ?? null;
        $revision  = $data['relations_revision'] ?? '';
        $confirmed = (string) ($data['relations_confirm'] ?? '');
        $selected  = (array) ($data['related_projects'] ?? []);

        if ($mode === 'groups' || isset($data['external_relations'])) {
            $data['relations'] = [];

            foreach ((array) ($data['external_relations'] ?? []) as $key => $external) {
                $data['relations'][$key] = ['project' => -1] + $external;
            }
        }

        unset(
            $data['relations_mode'],
            $data['relations_revision'],
            $data['relations_confirm'],
            $data['related_projects'],
            $data['external_relations']
        );

        // Prepare relations field data
        if (isset($data['relations'])) {
            foreach ($data['relations'] as $key => $relation) {
                if ($relation['project'] < 0 && empty($relation['title']) && empty($relation['link'])) {
                    unset($data['relations'][$key]);
                }
            }

            $registry          = new Registry($data['relations']);
            $data['relations'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
        }

        // Prepare params field data
        if (isset($data['params'])) {
            $registry       = new Registry($data['params']);
            $data['params'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
        }

        // Publish the teaser flag, its translated text and category links together.
        $db = $this->getDatabase();
        $db->transactionStart(true);
        $committed                = false;
        $deferred                 = $this->deferCacheCleaning;
        $this->deferCacheCleaning = true;

        try {
            $legacy = $groups->isLegacy(true);

            if (
                ($mode !== null && $mode !== ($legacy ? 'legacy' : 'groups'))
                || ($legacy && $revision !== '')
            ) {
                $this->setError(Text::_('COM_SWJPROJECTS_RELATIONS_CHANGED'));

                return false;
            }

            if (!$legacy && isset($data['relations']) && $mode !== 'groups') {
                foreach ((new Registry($data['relations']))->toArray() as $row) {
                    if ((int) ($row['project'] ?? 0) !== -1) {
                        $this->setError(Text::_('COM_SWJPROJECTS_RELATIONS_CHANGED'));

                        return false;
                    }
                }
            }

            if (!parent::save($data)) {
                return false;
            }

            $id = (int) $this->getState($this->getName() . '.id');

            if ($revision !== '') {
                if (!Factory::getApplication()->getIdentity()->authorise('core.edit', 'com_swjprojects')) {
                    $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));

                    return false;
                }

                try {
                    $groups->save((int) $id, $selected, $revision, $confirmed);
                } catch (\RuntimeException $error) {
                    $this->setError($error->getMessage());

                    return false;
                }
            }

            // Save translates
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__swjprojects_translate_projects'))
                ->where('id = ' . $id);
            $db->setQuery($query)->execute();

            foreach ($data['translates'] as $code => $translate) {
                // Prepare id field data
                $translate['id'] = $id;

                // Prepare language field data
                $translate['language'] = $code;

                // Prepare gallery field data
                if (isset($translate['gallery'])) {
                    $values               = (new Registry($translate['gallery']))->toArray();
                    $registry             = new Registry(ImagesHelper::filterProjectGallery($id, $code, $values));
                    $translate['gallery'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
                }

                // Prepare payment field data
                if (isset($translate['payment'])) {
                    $registry             = new Registry($translate['payment']);
                    $translate['payment'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
                }

                // Prepare metadata field data
                if (isset($translate['metadata'])) {
                    $registry              = new Registry($translate['metadata']);
                    $translate['metadata'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
                }

                $translate = (object) $translate;

                $db->insertObject('#__swjprojects_translate_projects', $translate);
            }

            // Save additional categories
            if ($additional_categories !== false) {
                $query = $db->getQuery(true)
                    ->delete($db->quoteName('#__swjprojects_projects_categories'))
                    ->where('project_id = ' . $id);
                $db->setQuery($query)->execute();

                if ($additional_categories) {
                    foreach ($additional_categories as $category) {
                        $insert              = new \stdClass();
                        $insert->project_id  = $id;
                        $insert->category_id = $category;
                        $db->insertObject('#__swjprojects_projects_categories', $insert);
                    }
                }
            }

            $db->transactionCommit(true);
            $committed = true;
        } finally {
            $this->deferCacheCleaning = $deferred;
            if (!$committed) {
                $db->transactionRollback(true);
            }
        }

        return $id;
    }

    /** The file is deleted immediately, even when the editor subsequently cancels. */
    public function removeGalleryEntry(int $id, string $language, string $filename): void
    {
        $path  = '$.' . json_encode($filename, JSON_THROW_ON_ERROR);
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__swjprojects_translate_projects'))
            ->set('gallery = JSON_REMOVE(gallery, :path)')
            ->where('id = :id')
            ->where('language = :language')
            ->where('JSON_VALID(gallery) = 1')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':language', $language)
            ->bind(':path', $path);

        $db->setQuery($query)->execute();
        $this->cleanCache();
    }

    /**
     * Refresh the cache and index after committing the project.
     *
     * The form controller calls this after save. Callers saving inside their
     * own transaction call it only after committing that transaction.
     */
    public function refreshAfterSave(): void
    {
        $id = (int) $this->getState($this->getName() . '.id');
        $this->cleanCache();
        PluginHelper::importPlugin('finder');
        $this->getDispatcher()->dispatch('onFinderAfterSave', new AfterSaveEvent('onFinderAfterSave', [
            'context' => 'com_swjprojects.project.translations',
            'subject' => (object) ['id' => $id],
            'isNew'   => (bool) $this->getState($this->getName() . '.new'),
        ]));
    }

    /**
     * Returns a Table object, always creating it.
     *
     * @param   string  $name     The table type to instantiate
     * @param   string  $prefix   A prefix for the table class name.
     * @param   array   $options  Configuration array for model.
     *
     * @return  Table  A database object.
     *
     * @since  1.0.0
     */
    public function getTable($name = 'Projects', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * Method to generate new element if element already exist.
     *
     * @param   string  $element  The element.
     *
     * @return  string  Contains the modified element.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function generateNewElement($element)
    {
        $table = $this->getTable();
        while ($table->load(['element' => $element])) {
            $element = StringHelper::increment($element, 'dash');
        }

        return $element;
    }

    /**
     * Method to generate new alias if alias already exist.
     *
     * @param   string  $alias  The alias.
     *
     * @return  string  Contains the modified alias.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function generateNewAlias($alias)
    {
        $table = $this->getTable();
        while ($table->load(['alias' => $alias])) {
            $alias = StringHelper::increment($alias, 'dash');
        }

        return $alias;
    }

    /**
     * Method to delete one or more records.
     *
     * @param   array &$pks  An array of record primary keys.
     *
     * @return  boolean  True if successful, false if an error occurs.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        $db = $this->getDatabase();

        // Check versions
        $query = $db->getQuery(true)
            ->select('project_id')
            ->from($db->quoteName('#__swjprojects_versions'))
            ->where('project_id IN (' . implode(',', $pks) . ')')
            ->group('project_id');
        $db->setQuery($query);
        $versions = ArrayHelper::toInteger($db->loadColumn());

        if (array_intersect($pks, $versions)) {
            $pks = array_diff($pks, $versions);
            Factory::getApplication()->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_NOT_EMPTY'), 'warning');
        }

        if (empty($pks)) {
            return false;
        }

        // Check documentation
        $query = $db->getQuery(true)
            ->select('project_id')
            ->from($db->quoteName('#__swjprojects_documentation'))
            ->where('project_id IN (' . implode(',', $pks) . ')')
            ->group('project_id');
        $db->setQuery($query);
        $documentation = ArrayHelper::toInteger($db->loadColumn());

        if (array_intersect($pks, $documentation)) {
            $pks = array_diff($pks, $documentation);
            Factory::getApplication()->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_HAS_DOCUMENTATION'), 'warning');
        }

        if (empty($pks)) {
            return false;
        }

        $groups = $this->projectRelations();
        $db->transactionStart(true);
        $committed                = false;
        $deferred                 = $this->deferCacheCleaning;
        $this->deferCacheCleaning = true;

        try {
            $legacy = $groups->isLegacy(true);

            if (!parent::delete($pks)) {
                return false;
            }

            if (!$legacy) {
                $groups->detach($pks);
            }

            // Delete translates
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__swjprojects_translate_projects'))
                ->where('id IN (' . implode(',', $pks) . ')');
            $db->setQuery($query)->execute();

            // Delete addition categories
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__swjprojects_projects_categories'))
                ->where('project_id IN (' . implode(',', $pks) . ')');
            $db->setQuery($query)->execute();

            $db->transactionCommit(true);
            $committed = true;
        } finally {
            $this->deferCacheCleaning = $deferred;

            if (!$committed) {
                $db->transactionRollback(true);
            }
        }

        foreach ($pks as $id) {
            try {
                $removed = ImagesHelper::deleteProjectImages((int) $id);
            } catch (\RuntimeException $error) {
                $removed = false;
            }
            if (!$removed) {
                Factory::getApplication()->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_IMAGES'), 'warning');
            }
        }

        $this->cleanCache();

        return true;
    }

    /**
     * Prepare and sanitise the table prior to saving.
     *
     * @param   Table  $table  The Table object.
     *
     * @since  1.0.0
     */
    protected function prepareTable($table)
    {
        if (empty($table->id)) {
            // Set ordering to the last item if not set
            if (empty($table->ordering)) {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('MAX(ordering)')
                    ->from($db->quoteName('#__swjprojects_projects'));
                $db->setQuery($query);
                $max = $db->loadResult();

                $table->ordering = $max + 1;
            }
        }
    }
}
