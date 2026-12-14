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

/** @var array $displayData */
$items    = $displayData['items'];
$versions = $displayData['versions'];
$canEdit  = $displayData['canEdit'];
$task     = $versions ? 'version.edit' : 'project.edit';
?>
<?php if (!$items) : ?>
    <p class="mb-0"><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></p>
<?php else : ?>
    <table class="table mb-0 align-middle">
        <caption class="visually-hidden"><?php echo htmlspecialchars($displayData['title'], ENT_QUOTES, 'UTF-8'); ?></caption>
        <thead>
            <tr>
                <th scope="col"><?php echo Text::_($versions ? 'COM_SWJPROJECTS_VERSION' : 'COM_SWJPROJECTS_PROJECT'); ?></th>
                <th scope="col" class="text-end"><?php echo Text::_($displayData['metric']); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $item) : ?>
            <?php
            $title = $item->title;

            if ($versions) {
                $title .= ' ' . $item->major . '.' . $item->minor . '.' . $item->patch;
                if ($item->hotfix) {
                    $title .= '.' . $item->hotfix;
                }
                if ($item->tag !== 'stable') {
                    $title .= ' ' . $item->tag;
                    if ($item->tag !== 'dev' && $item->stage) {
                        $title .= $item->stage;
                    }
                }
            }

            $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
            ?>
            <tr>
                <th scope="row" class="text-break fw-normal">
                    <?php if ($canEdit) : ?>
                        <a href="<?php echo Route::_('index.php?option=com_swjprojects&task=' . $task . '&id=' . (int) $item->id); ?>"><?php echo $title; ?></a>
                    <?php else : ?>
                        <?php echo $title; ?>
                    <?php endif; ?>
                </th>
                <td class="text-end"><span class="badge bg-secondary"><?php echo number_format((int) $item->total, 0, '', ' '); ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
