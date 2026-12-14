<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var array $statistics */
$rows = [
    'projects'      => ['COM_SWJPROJECTS_PROJECTS', 'icon-folder-open'],
    'versions'      => ['COM_SWJPROJECTS_VERSIONS', 'icon-tag'],
    'keys'          => ['COM_SWJPROJECTS_KEYS', 'icon-key'],
    'documentation' => ['COM_SWJPROJECTS_DOCUMENTATION', 'icon-book'],
    'downloads'     => ['COM_SWJPROJECTS_STATISTICS_DOWNLOADS', 'icon-download'],
];
$rows = array_intersect_key($rows, $statistics);
?>
<dl class="mb-0">
    <?php foreach ($rows as $name => [$label, $icon]) : ?>
        <div class="d-flex align-items-center justify-content-between gap-2 px-3 py-2<?php echo $name === 'downloads' ? '' : ' border-bottom'; ?>">
            <dt class="fw-normal">
                <span class="<?php echo $icon; ?> me-2" aria-hidden="true"></span>
                <?php if ($name === 'downloads') : ?>
                    <?php echo Text::_($label); ?>
                <?php else : ?>
                    <a href="<?php echo Route::_('index.php?option=com_swjprojects&view=' . $name); ?>"><?php echo Text::_($label); ?></a>
                <?php endif; ?>
            </dt>
            <dd class="mb-0 fs-4 fw-bold"><?php echo number_format((int) $statistics[$name], 0, '', ' '); ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
