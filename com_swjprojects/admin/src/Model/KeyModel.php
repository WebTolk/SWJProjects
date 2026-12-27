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

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Helper\KeysHelper;
use Joomla\Component\SWJProjects\Administrator\Traits\CleanSiteCacheTrait;
use Joomla\Database\DatabaseDriver;
use Joomla\Registry\Registry;

use function defined;
use function explode;
use function implode;

class KeyModel extends AdminModel
{
    use CleanSiteCacheTrait;

    /**
     * Method to get key data.
     *
     * @param   integer  $pk  The id of the key.
     *
     * @return  mixed  Key object on success, false on failure.
     *
     * @since  1.3.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            // Convert the projects field value to array
            $item->projects = !empty($item->projects) ? explode(',', $item->projects) : [];

            // Convert the params field value to array
            $registry      = new Registry($item->plugins);
            $item->plugins = $registry->toArray();
        }

        return $item;
    }

    /**
     * Returns a Table object, always creating it.
     *
     * @param   string  $name    The table type to instantiate
     * @param   string  $prefix  A prefix for the table class name.
     * @param   array   $options  Configuration array for model.
     *
     * @return  Table  A database object.
     *
     * @since  1.3.0
     */
    public function getTable($name = 'Keys', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    protected function canEditState($record)
    {
        return KeysHelper::can($this->getCurrentUser(), 'edit.state');
    }

    protected function canDelete($record)
    {
        return (int) $record->state === -2 && KeysHelper::can($this->getCurrentUser(), 'delete');
    }

    /**
     * Abstract method for getting the form from the model.
     *
     * @param   array    $data      Data for the form.
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
     *
     * @throws  \Exception
     *
     * @return  Form|boolean  A Form object on success, false on failure.
     *
     * @since  1.3.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_swjprojects.key', 'key', ['control' => 'jform', 'load_data' => $loadData]);
        if (empty($form)) {
            return false;
        }

        // Modify the form based on Edit State access controls
        $user = $this->getCurrentUser();
        if (!KeysHelper::can($user, 'edit.state')) {
            $form->setFieldAttribute('state', 'disabled', 'true');
            $form->setFieldAttribute('state', 'filter', 'unset');
            $form->setFieldAttribute('state', 'default', '0');
        }

        if (!KeysHelper::can($user, 'regenerate')) {
            $form->removeField('key_regenerate');
        }

        return $form;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @throws  \Exception
     *
     * @return  mixed  The data for the form.
     *
     * @since  1.3.0
     */
    protected function loadFormData()
    {
        $data = Factory::getApplication()->getUserState('com_swjprojects.edit.key.data', []);
        if (empty($data)) {
            $data = $this->getItem();
        }
        $this->preprocessData('com_swjprojects.key', $data);

        return $data;
    }

    /**
     * Method to save the form data.
     *
     * @param   array  $data  The form data.
     *
     * @throws  \Exception
     *
     * @return  boolean  True on success.
     *
     * @since  1.3.0
     */
    public function save($data)
    {
        $pk         = (int) ($data['id'] ?? $this->getState($this->getName() . '.id'));
        $isNew      = $pk === 0;
        $regenerate = !$isNew && !empty($data['key_regenerate']);

        if (Factory::getApplication()->isClient('administrator')) {
            $user = $this->getCurrentUser();
            if (
                !KeysHelper::can($user, $isNew ? 'create' : 'edit')
                || ($regenerate && !KeysHelper::can($user, 'regenerate'))
            ) {
                throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            if (!KeysHelper::can($user, 'edit.state')) {
                unset($data['state']);
            }
        }

        if (!$isNew && !$this->getTable()->load($pk)) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'));

            return false;
        }

        // Prepare projects field data
        if (isset($data['projects'])) {
            $data['projects'] = implode(',', $data['projects']);
        }

        // Prepare key field data
        if ($isNew || $regenerate) {
            $data['key'] = $this->generateNewKey();
            if ($data['key'] === null) {
                $this->setError(Text::_('COM_SWJPROJECTS_ERROR_KEY_GENERATION'));

                return false;
            }
        } else {
            unset($data['key']);
        }

        // Prepare date_start field data
        if ((isset($data['date_start']) || $isNew) && empty($data['date_start'])) {
            $data['date_start'] = Factory::getDate()->toSql();
        }

        // Prepare plugins field data
        if (isset($data['plugins'])) {
            $registry        = new Registry($data['plugins']);
            $data['plugins'] = $registry->toString('json', ['bitmask' => JSON_UNESCAPED_UNICODE]);
        }

        if (parent::save($data)) {
            $id = $this->getState($this->getName() . '.id');

            return $id;
        }

        return false;
    }

    /**
     * Method to generate new key.
     *
     * @throws  \Exception
     *
     * @return  string|null  Unused key, or null if the configured alphabet is exhausted.
     *
     * @since  1.3.0
     */
    protected function generateNewKey()
    {
        /** @var DatabaseDriver $db */
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__swjprojects_keys'))
            ->where($db->quoteName('key') . ' = :candidate')
            ->setLimit(1);

        // A custom alphabet can contain just one character. Never loop indefinitely.
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $key = KeysHelper::generateKey();
            $query->bind(':candidate', $key);
            if (!$db->setQuery($query)->loadResult()) {
                return $key;
            }
        }

        return null;
    }
}
