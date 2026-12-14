<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Joomla\Module\SwjprojectsTopVersions\Administrator\Dispatcher;

use Joomla\Component\SWJProjects\Administrator\Dispatcher\DashboardModuleDispatcher;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

final class Dispatcher extends DashboardModuleDispatcher
{
    protected function getStatistics(DatabaseInterface $db, int $limit): array
    {
        $query = $this->projectsQuery($db)
            ->select('v.id, v.major, v.minor, v.patch, v.hotfix, v.tag, v.stage, v.downloads AS total')
            ->join('INNER', $db->quoteName('#__swjprojects_versions', 'v'), 'v.project_id = p.id')
            ->where('v.state IN (0, 1)')
            ->order('v.downloads DESC, v.id ASC');

        return $db->setQuery($query, 0, $limit)->loadObjectList();
    }
}
