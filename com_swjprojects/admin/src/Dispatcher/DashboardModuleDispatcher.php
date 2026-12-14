<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Joomla\Component\SWJProjects\Administrator\Dispatcher;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

\defined('_JEXEC') or die;

abstract class DashboardModuleDispatcher extends AbstractModuleDispatcher
{
    protected function getLayoutData()
    {
        $app = $this->getApplication();

        if (
            !$app->isClient('administrator')
            || !ComponentHelper::isEnabled('com_swjprojects')
            || !$app->getIdentity()->authorise('core.manage', 'com_swjprojects')
        ) {
            return false;
        }

        $app->getLanguage()->load('com_swjprojects', JPATH_ADMINISTRATOR);
        $data = parent::getLayoutData();

        if ($data['params']->get('automatic_title', 1)) {
            $data['module']->title = Text::_(strtoupper($data['module']->module) . '_TITLE');
        }

        $limit              = max(1, min(100, (int) $data['params']->get('count', 5)));
        $data['statistics'] = $this->getStatistics(Factory::getContainer()->get(DatabaseInterface::class), $limit);

        return $data;
    }

    abstract protected function getStatistics(DatabaseInterface $db, int $limit): array;

    /** Each translation join matches at most one row per project. */
    protected function projectsQuery(DatabaseInterface $db): QueryInterface
    {
        $current      = $this->getApplication()->getLanguage()->getTag();
        $default      = ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        $translations = $db->quoteName('#__swjprojects_translate_projects');

        return $db->getQuery(true)
            ->select("COALESCE(NULLIF(t.title, ''), NULLIF(d.title, ''), p.element) AS title")
            ->from($db->quoteName('#__swjprojects_projects', 'p'))
            ->join('LEFT', $translations . ' AS t', 't.id = p.id AND t.language = ' . $db->quote($current))
            ->join('LEFT', $translations . ' AS d', 'd.id = p.id AND d.language = ' . $db->quote($default))
            ->where('p.state IN (0, 1)');
    }
}
