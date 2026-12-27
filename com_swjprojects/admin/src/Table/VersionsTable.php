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

use Joomla\CMS\Table\Table;
use Joomla\Component\SWJProjects\Administrator\Traits\ProtectCounterTrait;
use Joomla\Database\DatabaseDriver;

use function defined;

class VersionsTable extends Table
{
    use ProtectCounterTrait;

    /**
     * Constructor.
     *
     * @param   DatabaseDriver &$db  Database connector object
     *
     * @since  1.0.0
     */
    public function __construct(&$db)
    {
        parent::__construct('#__swjprojects_versions', 'id', $db);

        // Set the alias since the column is called state
        $this->setColumnAlias('published', 'state');
    }

    public function store($updateNulls = false)
    {
        return $this->storeWithoutCounter('downloads', $updateNulls);
    }
}
