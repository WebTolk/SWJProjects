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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Administrator\Service\VersionArchive;
use Joomla\Component\SWJProjects\Administrator\Traits\CleanSiteCacheTrait;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

use function array_search;
use function defined;
use function file_get_contents;
use function implode;
use function is_dir;
use function is_file;
use function md5;
use function serialize;
use function str_replace;

class VersionModel extends AdminModel
{
    use CleanSiteCacheTrait {
        cleanCache as private cleanVersionCache;
    }

    private bool $deferCacheCleaning = false;

    protected function cleanCache($group = null)
    {
        if (!$this->deferCacheCleaning) {
            $this->cleanVersionCache($group);
        }
    }

    /**
     * Project object.
     *
     * @var  object
     *
     * @since  1.0.0
     */
    protected $_project = null;

    public function publish(&$pks, $value = 1)
    {
        if ((int) $value === 1) {
            foreach ((array) $pks as $id) {
                if (VersionArchive::find((int) $id) === null) {
                    $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_ARCHIVE'));

                    return false;
                }
            }
        }

        return parent::publish($pks, $value);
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
    public function getProject($pk = null)
    {
        if (empty($pk)) {
            return false;
        }

        if ($this->_project === null) {
            $this->_project = [];
        }

        if (!isset($this->_project[$pk])) {
            $model = Factory::getApplication()
                ->bootComponent('com_swjprojects')
                ->getMVCFactory()->createModel('Project', 'Administrator', ['ignore_request' => true]);

            $project = $model->getItem($pk);

            $this->_project[$pk] = ($project->id !== null) ? $project : false;
        }

        return $this->_project[$pk];
    }

    /**
     * Method to get version data.
     *
     * @param   integer  $pk  The id of the version.
     *
     * @return  mixed  Version object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            // Convert the params field value to array
            $registry     = new Registry($item->params);
            $item->params = $registry->toArray();

            $item->file       = false;
            $item->translates = [];
            if (!empty($item->id)) {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('*')
                    ->from('#__swjprojects_translate_versions')
                    ->where('id = ' . $item->id);
                $db->setQuery($query);
                $item->translates = $db->loadObjectList('language');

                if (!empty($item->translates)) {
                    foreach ($item->translates as &$translate) {
                        // Convert the changelog field value to array
                        $registry             = new Registry($translate->changelog);
                        $translate->changelog = $registry->toArray();

                        // Convert the metadata field value to array
                        $registry            = new Registry($translate->metadata);
                        $translate->metadata = $registry->toArray();
                    }
                }
                // Remove hotfix = 0
                if ($item->hotfix == 0) {
                    unset($item->hotfix);
                }
                $item->file = VersionArchive::find((int) $item->id) !== null;
            }
        }

        return $item;
    }

    /**
     * Abstract method for getting the form from the model.
     *
     * @param   array    $data      Data for the form.
     * @param   bool  $loadData  True if the form is to load its own data (default case), false if not.
     *
     * @return  Form|bool  A Form object on success, false on failure.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $app  = Factory::getApplication();
        $form = $this->loadForm('com_swjprojects.version', 'version', ['control' => 'jform', 'load_data' => $loadData]);
        if (empty($form)) {
            return false;
        }

        // Modify the form based on Edit State access controls
        if (!$app->getIdentity()->authorise('core.edit.state', 'com_swjprojects')) {
            $form->setFieldAttribute('state', 'disabled', 'true');
            $form->setFieldAttribute('state', 'filter', 'unset');
        }

        $form->setFieldAttribute('joomla_version', 'type', 'text');

        return $form;
    }

    /**
     * Method to validate the form data.
     *
     * @param   Form    $form   The form to validate against.
     * @param   array   $data   The data to validate.
     * @param   string  $group  The name of the field group to validate.
     *
     * @return  array|bool  Array of filtered data if valid, false otherwise.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function validate($form, $data, $group = null)
    {
        // Main validate
        $translates = (!empty($data['translates'])) ? $data['translates'] : [];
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
        $name  = 'com_swjprojects.version';
        $file  = JPATH_COMPONENT . '/forms/translate_version.xml';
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
        $app  = Factory::getApplication();
        $data = $app->getUserState('com_swjprojects.edit.version.data', []);

        if (empty($data)) {
            $data = $this->getItem();

            if ($data && !$this->getState('version.id') && empty($data->project_id)) {
                $filters   = (array) $app->getUserState('com_swjprojects.versions.filter');
                $projectId = $app->getInput()->getInt('project_id', (int) ($filters['project_id'] ?? 0));

                if ($projectId > 0) {
                    $data->project_id = $projectId;
                }
            }
        } elseif (is_array($data)) {
            $data['downloads'] = $this->getItem()->downloads ?? 0;
        }

        $this->preprocessData('com_swjprojects.version', $data);

        return $data;
    }

    /**
     * Method to save the form data.
     *
     * @param   array  $data  The form data.
     *
     * @return  bool  True on success.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function save($data)
    {
        $pk = (int) ($data['id'] ?? $this->getState($this->getName() . '.id'));
        if ($pk === 0) {
            $data['downloads'] = 0;
            $data['state'] ??= 0;
        } else {
            unset($data['downloads']);
        }

        // Check the same version tuple that will be stored, including hidden fields.
        $data['stage']  = $data['tag'] === 'stable' ? 0 : (int) ($data['stage'] ?? 0);
        $data['major']  = (int) $data['major'];
        $data['minor']  = (int) $data['minor'];
        $data['patch']  = (int) $data['patch'];
        $data['hotfix'] = (int) ($data['hotfix'] ?? 0);

        // Check version is already exist
        $checkVersion = $this->getTable();
        $checkVersion->load([
            'project_id' => $data['project_id'],
            'major'      => $data['major'],
            'minor'      => $data['minor'],
            'patch'      => $data['patch'],
            'hotfix'     => $data['hotfix'],
            'tag'        => $data['tag'],
            'stage'      => $data['stage'],
        ]);
        if (!empty($checkVersion->id) && (int) $checkVersion->id !== $pk) {
            $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_EXIST'));

            return false;
        }

        $file   = $data['file_upload'] ?? [];
        $upload = !empty($file['tmp_name']);
        if ($upload && (!empty($file['error']) || !is_uploaded_file($file['tmp_name']) || !filesize($file['tmp_name']))) {
            $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_ARCHIVE'));

            return false;
        }

        $state = $data['state'] ?? ($pk ? $this->getItem($pk)->state : 0);
        if ((int) $state === 1 && !$upload && (!empty($data['file_delete']) || VersionArchive::find($pk) === null)) {
            $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_ARCHIVE'));

            return false;
        }

        // Prepare stability field data
        $data['stability'] = array_search($data['tag'], ['dev', 'alpha', 'beta', 'rc', 'stable']);

        // Prepare alias field data
        $alias = $data['major'] . '-' . $data['minor'] . '-' . $data['patch'];
        if ($data['hotfix'] > 0) {
            $alias .= '-' . $data['hotfix'];
        }

        if ($data['tag'] !== 'stable') {
            $alias .= '-' . $data['tag'];
            if (!empty($data['stage'])) {
                $alias .= '-' . $data['stage'];
            }
        }
        if (Factory::getContainer()->get('config')->get('unicodeslugs') == 1) {
            $alias = OutputFilter::stringURLUnicodeSlug($alias);
        } else {
            $alias = OutputFilter::stringURLSafe($alias);
        }
        $data['alias'] = $alias;

        // Prepare date field data
        if (empty($data['date'])) {
            $data['date'] = Factory::getDate()->toSql();
        }

        // Prepare params field data
        if (isset($data['params'])) {
            $registry       = new Registry($data['params']);
            $data['params'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
        }

        // Publish the version and its translated changelog rows together.
        $db = $this->getDatabase();
        $db->transactionStart(true);
        $committed                = false;
        $deferred                 = $this->deferCacheCleaning;
        $this->deferCacheCleaning = true;

        try {
            if (!parent::save($data)) {
                return false;
            }

            $id = (int) $this->getState($this->getName() . '.id');

            // Save translates
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__swjprojects_translate_versions'))
                ->where('id = ' . $id);
            $db->setQuery($query)->execute();

            foreach ($data['translates'] as $code => $translate) {
                // Prepare id field data
                $translate['id'] = $id;

                // Prepare language field data
                $translate['language'] = $code;

                // Prepare changelog field data
                if (isset($translate['changelog'])) {
                    $registry               = new Registry($translate['changelog']);
                    $translate['changelog'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
                }

                // Prepare metadata field data
                if (isset($translate['metadata'])) {
                    $registry              = new Registry($translate['metadata']);
                    $translate['metadata'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
                }

                $translate = (object) $translate;

                $db->insertObject('#__swjprojects_translate_versions', $translate);
            }

            // Check file folder
            $path = ComponentHelper::getParams('com_swjprojects')->get('files_folder') . '/versions/' . $id;
            if (!is_dir($path)) {
                Folder::create($path);
            }

            // Remove old files
            $files = Folder::files($path, 'download', false, true);
            if (($upload || !empty($data['file_delete'])) && !empty($files)) {
                foreach ($files as $oldFile) {
                    File::delete($oldFile);
                }
            }

            // Upload new file
            if ($upload) {
                $name = 'download.' . File::getExt($file['name']);
                if (!File::upload($file['tmp_name'], $path . '/' . $name, false, true)) {
                    $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_ARCHIVE'));

                    return false;
                }
            }

            if ((int) $state === 1 && VersionArchive::find($id) === null) {
                $this->setError(Text::_('COM_SWJPROJECTS_ERROR_VERSION_ARCHIVE'));

                return false;
            }

            $db->transactionCommit(true);
            $committed = true;

            return $id;
        } finally {
            $this->deferCacheCleaning = $deferred;

            if ($committed) {
                $this->cleanCache();
            } else {
                $db->transactionRollback(true);
            }
        }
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
    public function getTable($name = 'Versions', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * Method to delete one or more records.
     *
     * @param   array &$pks  An array of record primary keys.
     *
     * @return  bool  True if successful, false if an error occurs.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        if ($result = parent::delete($pks)) {
            // Delete translates
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__swjprojects_translate_versions'))
                ->where('id IN (' . implode(',', $pks) . ')');
            $db->setQuery($query)->execute();

            // Delete files
            $root = ComponentHelper::getParams('com_swjprojects')->get('files_folder') . '/versions';
            foreach ($pks as $pk) {
                $path = $root . '/' . $pk;
                if (is_dir($path)) {
                    Folder::delete($path);
                }
            }
        }

        return $result;
    }
}
