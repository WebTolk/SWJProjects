<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2025 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Nested;
use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Administrator\Traits\CleanSiteCacheTrait;
use Joomla\Database\DatabaseDriver;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Joomla\Utilities\ArrayHelper;

use function array_filter;
use function array_push;
use function array_unique;
use function defined;
use function file_get_contents;
use function implode;
use function in_array;
use function is_file;
use function md5;
use function serialize;
use function str_replace;

class CategoryModel extends AdminModel
{
    use CleanSiteCacheTrait;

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
        $form = $this->loadForm('com_swjprojects.category', 'category', ['control' => 'jform', 'load_data' => $loadData]);
        if (empty($form)) {
            return false;
        }

        // Modify the form based on Edit State access controls
        if (!$app->getIdentity()->authorise('core.edit.state', 'com_swjprojects')) {
            $form->setFieldAttribute('state', 'disabled', 'true');
            $form->setFieldAttribute('state', 'filter', 'unset');
        }

        return $form;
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

        // Main validate
        if (!$data = parent::validate($form, $data, $group)) {
            return $data;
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

    /**
     * Method for getting the translate forms from the model.
     *
     * @param   bool  $loadData  True if the form is to load its own data (default case), false if not.
     * @param   bool  $clear     Optional argument to force load a new forms.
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
        $name  = 'com_swjprojects.category';
        $file  = JPATH_COMPONENT . '/forms/translate_category.xml';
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
        $data = Factory::getApplication()->getUserState('com_swjprojects.edit.category.data', []);
        if (empty($data)) {
            $data = $this->getItem();
        }
        $this->preprocessData('com_swjprojects.category', $data);

        return $data;
    }

    /**
     * Method to get category data.
     *
     * @param   integer  $pk  The id of the category.
     *
     * @return  mixed  Category object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            // Convert the params field value to array
            $registry     = new Registry($item->params);
            $item->params = $registry->toArray();

            $item->translates = [];
            if (!empty($item->id)) {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('*')
                    ->from('#__swjprojects_translate_categories')
                    ->where('id = ' . $item->id);
                $db->setQuery($query);
                $item->translates = $db->loadObjectList('language');

                if (!empty($item->translates)) {
                    foreach ($item->translates as &$translate) {
                        // Convert the metadata field value to array
                        $registry            = new Registry($translate->metadata);
                        $translate->metadata = $registry->toArray();
                    }
                }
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
        $app     = Factory::getApplication();
        $pk      = (!empty($data['id'])) ? $data['id'] : (int) $this->getState($this->getName() . '.id');
        $table   = $this->getTable();
        $isNew   = true;
        $context = $this->option . '.' . $this->name;

        // Include plugins for save events
        PluginHelper::importPlugin($this->events_map['save']);

        // Load the row if saving an existing item
        if ($pk > 0) {
            $table->load($pk);
            $isNew = false;
        }

        // Set new parent id if parent id not matched OR while New
        if ($table->parent_id != $data['parent_id'] || $data['id'] == 0) {
            $table->setLocation($data['parent_id'], 'last-child');
        }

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
        $checkAlias->load(['alias' => $alias, 'parent_id' => $data['parent_id']]);
        if (!empty($checkAlias->id) && ($checkAlias->id != $pk || $isNew)) {
            $alias = $this->generateNewAlias($alias, $data['parent_id']);
            $app->enqueueMessage(Text::_('COM_SWJPROJECTS_ERROR_ALIAS_EXIST'), 'warning');
        }
        $data['alias'] = $alias;

        // Prepare params field data
        if (isset($data['params'])) {
            $registry       = new Registry($data['params']);
            $data['params'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
        }

        // Bind data
        if (!$table->bind($data)) {
            $this->setError($table->getError());

            return false;
        }

        // Check data
        if (!$table->check()) {
            $this->setError($table->getError());

            return false;
        }

        // Trigger before save event
        $result = $app->triggerEvent($this->event_before_save, [$context, &$table, $isNew, $data]);
        if (in_array(false, $result, true)) {
            $this->setError($table->getError());

            return false;
        }

        // Store data
        if (!$table->store()) {
            $this->setError($table->getError());

            return false;
        }

        // Trigger after save event
        $app->triggerEvent($this->event_after_save, [$context, &$table, $isNew, $data]);

        // Rebuild path
        if (!$table->rebuildPath($table->id)) {
            $this->setError($table->getError());

            return false;
        }

        // Rebuild children paths
        if (!$table->rebuild($table->id, $table->lft, $table->level, $table->path)) {
            $this->setError($table->getError());

            return false;
        }

        // Set id state
        $id = $table->id;
        $this->setState($this->getName() . '.id', $id);

        // Save translates
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__swjprojects_translate_categories'))
            ->where('id = ' . $id);
        $db->setQuery($query)->execute();

        foreach ($data['translates'] as $code => $translate) {
            // Prepare id field data
            $translate['id'] = $id;

            // Prepare language field data
            $translate['language'] = $code;

            // Prepare metadata field data
            if (isset($translate['metadata'])) {
                $registry              = new Registry($translate['metadata']);
                $translate['metadata'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
            }

            $translate = (object) $translate;

            $db->insertObject('#__swjprojects_translate_categories', $translate);
        }

        // Clear cache
        $this->cleanCache();

        return $id;
    }

    /**
     * Returns a Table object, always creating it.
     *
     * @param   string  $name    The table type to instantiate
     * @param   string  $prefix  A prefix for the table class name.
     * @param   array   $options  Configuration array for model.
     *
     * @return  Table|Nested   A database object.
     *
     * @since  1.0.0
     */
    public function getTable($name = 'Categories', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * Method to generate new alias if alias already exist.
     *
     * @param   string   $alias      The alias.
     * @param   integer  $parent_id  The parent category id.
     *
     * @return  string  Contains the modified alias.
     *
     * @since  1.0.0
     */
    protected function generateNewAlias($alias, $parent_id)
    {
        $table = $this->getTable();
        while ($table->load(['alias' => $alias, 'parent_id' => $parent_id])) {
            $alias = StringHelper::increment($alias, 'dash');
        }

        return $alias;
    }

    /**
     * Method rebuild the entire nested set tree.
     *
     * @return  boolean  False on failure or error, true otherwise.
     *
     * @since  1.0.0
     */
    public function rebuild()
    {
        $table = $this->getTable();
        if (!$table->rebuild()) {
            $this->setError($table->getError());

            return false;
        }

        $this->cleanCache();

        return true;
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
        $selected = array_unique(array_filter(ArrayHelper::toInteger((array) $pks)));
        $pks      = [];
        $branches = $selected ? $this->getDeletionBranches($selected) : [];
        if (!$branches) {
            $this->setError(Text::_('COM_SWJPROJECTS_ERROR_CATEGORY_NOT_DELETABLE'));

            return false;
        }

        /** @var DatabaseDriver $db */
        $db      = $this->getDatabase();
        $blocked = [];
        foreach ($branches as $root => $branch) {
            if (isset($branch['blocked'])) {
                $blocked[] = $branch['blocked'];
                continue;
            }

            // Nested::delete removes the whole subtree. Dispatch the Joomla delete only once.
            $ids = [$root];
            if (!parent::delete($ids)) {
                return false;
            }

            $query = $db->createQuery()
                ->delete($db->quoteName('#__swjprojects_translate_categories'))
                ->whereIn($db->quoteName('id'), $branch['ids']);
            $db->setQuery($query)->execute();
            array_push($pks, ...$branch['ids']);
        }

        if (!$pks) {
            $this->setError(implode(' ', $blocked));

            return false;
        }
        foreach ($blocked as $message) {
            Factory::getApplication()->enqueueMessage($message, 'warning');
        }

        return true;
    }

    private function getDeletionBranches(array $selected): array
    {
        /** @var DatabaseDriver $db */
        $db = $this->getDatabase();
        // Check both representations of additional categories, including legacy rows.
        // Use the junction's composite key without joining every link to every project.
        $linked = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__swjprojects_projects_categories', 'pc'))
            ->where('pc.project_id = p.id AND pc.category_id = c.id');
        $query = $db->createQuery()
            ->select(['c.id', 'c.lft', 'c.rgt', 'MIN(p.id) AS project_id'])
            ->from($db->quoteName('#__swjprojects_categories', 'c'))
            ->join('INNER', $db->quoteName('#__swjprojects_categories', 's'), 'c.lft BETWEEN s.lft AND s.rgt')
            ->join(
                'LEFT',
                $db->quoteName('#__swjprojects_projects', 'p'),
                'p.catid = c.id OR FIND_IN_SET(c.id, p.additional_categories) OR EXISTS (' . $linked . ')'
            )
            ->whereIn($db->quoteName('s.id'), $selected)
            ->where('s.parent_id > 0')
            ->group(['c.id', 'c.lft', 'c.rgt'])
            ->order('c.lft ASC');

        $branches = [];
        $root     = null;
        $right    = 0;
        foreach ($db->setQuery($query)->loadObjectList() as $node) {
            // Selecting a parent and a descendant still produces a single branch.
            if ($root === null || $node->lft > $right) {
                $root  = (int) $node->id;
                $right = (int) $node->rgt;
            }
            $branches[$root]['ids'][] = (int) $node->id;
            if ($node->project_id !== null) {
                $branches[$root]['blocked'] ??= Text::sprintf(
                    'COM_SWJPROJECTS_ERROR_CATEGORY_BRANCH_IN_USE',
                    $root,
                    $node->project_id,
                    $node->id
                );
            }
        }

        return $branches;
    }

    /**
     * Method to save the reordered nested set tree.
     *
     * @param   array  $idArray    An array of primary key ids.
     * @param   int    $lft_array  The lft value
     *
     * @return  boolean  False on failure or error, True otherwise.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function saveorder($idArray = null, $lft_array = null)
    {
        if (!$this->getCurrentUser()->authorise('core.edit.state', 'com_swjprojects')) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));

            return false;
        }

        $table = $this->getTable();
        if (!$table->saveorder($idArray, $lft_array)) {
            $this->setError($table->getError());

            return false;
        }

        $this->cleanCache();

        return true;
    }
}
