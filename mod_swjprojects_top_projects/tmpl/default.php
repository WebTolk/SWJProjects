<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Layout\LayoutHelper;

/**
 * @var array $statistics
 * @var \stdClass $module
 * @var \Joomla\CMS\Application\AdministratorApplication $app
 */
echo LayoutHelper::render('components.swjprojects.dashboard.ranking', [
    'items'    => $statistics,
    'title'    => $module->title,
    'metric'   => 'COM_SWJPROJECTS_STATISTICS_DOWNLOADS',
    'versions' => false,
    'canEdit'  => $app->getIdentity()->authorise('core.edit', 'com_swjprojects'),
]);
