<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Joomla\Module\SwjprojectsStats\Administrator\Dispatcher;

use Joomla\Component\SWJProjects\Administrator\Dispatcher\DashboardModuleDispatcher;
use Joomla\Component\SWJProjects\Administrator\Helper\KeysHelper;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

final class Dispatcher extends DashboardModuleDispatcher
{
    protected function getStatistics(DatabaseInterface $db, int $limit): array
    {
        // Count documents separately so each version contributes its downloads only once.
        $documents = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__swjprojects_documentation', 'd'))
            ->join('INNER', $db->quoteName('#__swjprojects_projects', 'p'), 'p.id = d.project_id')
            ->where('d.state IN (0, 1) AND p.state IN (0, 1)');

        $query = $db->getQuery(true)
            ->select('COUNT(DISTINCT p.id) AS projects, COUNT(v.id) AS versions, COALESCE(SUM(v.downloads), 0) AS downloads')
            ->select('(' . $documents . ') AS documentation')
            ->from($db->quoteName('#__swjprojects_projects', 'p'))
            ->join('LEFT', $db->quoteName('#__swjprojects_versions', 'v'), 'v.project_id = p.id AND v.state IN (0, 1)')
            ->where('p.state IN (0, 1)');

        if (KeysHelper::can($this->getApplication()->getIdentity())) {
            $keys = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__swjprojects_keys'))
                ->where('state IN (0, 1)');

            $query->select('(' . $keys . ') AS ' . $db->quoteName('keys'));
        }

        return $db->setQuery($query)->loadAssoc();
    }
}
