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

namespace Joomla\Component\SWJProjects\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Traits\ProtectCounterTrait;
use Joomla\Database\DatabaseDriver;

use function defined;
use function str_contains;

class KeysTable extends Table
{
    use ProtectCounterTrait;

    /**
     * Constructor.
     *
     * @param   DatabaseDriver &$db  Database connector object
     *
     * @since  1.3.0
     */
    public function __construct(&$db)
    {
        parent::__construct('#__swjprojects_keys', 'id', $db);

        // Set the alias since the column is called state
        $this->setColumnAlias('published', 'state');
    }

    public function store($updateNulls = true)
    {
        // An empty Joomla calendar or a legacy null date means an open bound.
        foreach (['date_start', 'date_end'] as $column) {
            if (in_array($this->$column, ['', '0000-00-00 00:00:00', '1000-01-01 00:00:00'], true)) {
                $this->$column = null;
            }
        }

        $stored = $this->storeWithoutCounter('limit_count', $updateNulls);

        if (!$stored && str_contains((string) $this->getError(), 'uniq_swjprojects_key')) {
            // Another writer may have saved the candidate after the lookup.
            // Do not display the duplicate value from the database error.
            $this->setError(Text::_('COM_SWJPROJECTS_ERROR_KEY_GENERATION'));
        }

        return $stored;
    }
}
