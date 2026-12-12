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

defined('_JEXEC') or die;


use Joomla\CMS\Button\PublishedButton;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;

$wa = $this->document->getWebAssetManager();
$wa->registerAndUseStyle('com_swjprojects.admin.css', 'com_swjprojects/admin-j4.min.css', ['key' => 'auto', 'relative' => true]);

$user      = Factory::getApplication()->getIdentity();
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$saveOrder = ($listOrder == 'p.ordering' && strtolower($listDirn) == 'asc');

if ($saveOrder) {
    $saveOrderingUrl = 'index.php?option=com_swjprojects&task=projects.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
    HTMLHelper::_('draggablelist.draggable');
}

$columns = 10;
?>

<form action="<?php echo Route::_('index.php?option=com_swjprojects&view=projects'); ?>" method="post"
      name="adminForm" id="adminForm" class="clearfix">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span
                                class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <table id="projectsList" class="table itemList">
                        <thead>
                        <tr>
                            <td class="w-1 text-center">
                                <?php echo HTMLHelper::_('grid.checkall'); ?>
                            </td>
                            <th scope="col" class="w-1 text-center d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    '',
                                    'p.ordering',
                                    $listDirn,
                                    $listOrder,
                                    null,
                                    'asc',
                                    'JGRID_HEADING_ORDERING',
                                    'icon-sort'
                                ); ?>
                            </th>
                            <th scope="col" class="w-1 text-center">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'JSTATUS',
                                    'p.state',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'JGLOBAL_TITLE',
                                    'p.title',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_CATEGORY',
                                    'category_title',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="d-none d-lg-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_MAINTAINER',
                                    'maintainer_title',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_DOWNLOAD_TYPE',
                                    'p.download_type',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-10 d-table-cell text-center">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_STATISTICS_DOWNLOADS',
                                    'downloads',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell text-center">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_STATISTICS_HITS',
                                    'p.hits',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-5 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'JGRID_HEADING_ID',
                                    'p.id',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                        </tr>
                        </thead>
                        <tfoot>
                        <tr>
                            <td colspan="<?php echo $columns; ?>" class="text-end">
                                <?php echo $this->pagination->getResultsCounter(); ?>
                            </td>
                        </tr>
                        </tfoot>
                        <tbody <?php if ($saveOrder) :
                            ?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>"
                            data-direction="<?php echo strtolower($listDirn); ?>" data-nested="true"<?php
                               endif; ?>>
                        <?php foreach ($this->items as $i => $item) :
                            $canEdit   = $user->authorise('core.edit', 'com_swjprojects');
                            $canChange = $user->authorise('core.edit.state', 'com_swjprojects');
                            $link      = ($canEdit) ? Route::_('index.php?option=com_swjprojects&task=project.edit&id='
                                . $item->id) : '';
                            ?>
                            <tr class="row<?php echo $i % 2; ?>" data-draggable-group="1">
                                <td class="text-center">
                                    <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->title); ?>
                                </td>
                                <td class="text-center d-none d-md-table-cell">
                                    <?php
                                    $iconClass = '';
                                    if (!$canChange) {
                                        $iconClass = ' inactive';
                                    } elseif (!$saveOrder) {
                                        $iconClass = ' inactive" title="' . Text::_('JORDERINGDISABLED');
                                    }
                                    ?>
                                    <span class="sortable-handler<?php echo $iconClass ?>">
                                        <span class="icon-ellipsis-v"></span>
                                    </span>
                                    <?php if ($canChange && $saveOrder) : ?>
                                        <input type="text" name="order[]" size="5"
                                               value="<?php echo $item->ordering; ?>"
                                               class="width-20 text-area-order hidden">
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php echo (new PublishedButton())->render((int) $item->state, $i, [
                                    'task_prefix' => 'projects.',
                                    'disabled'    => !$canChange,
                                    'id'          => 'state-' . $item->id,
                            ]); ?>
                                </td>
                                <td>
                                    <a <?php echo ($link) ? 'href="' . $link . '"' : 'disable'; ?>>
                                        <div class="text-wrap">
                                            <strong><?php echo $item->title; ?></strong>
                                        </div>
                                    </a>
                                    <?php if ($item->visible === 0) :?>
                                        <span class="badge bg-secondary">
                                            <?php echo Text::_('COM_SWJPROJECTS_PROJECT_HIDDEN'); ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($item->category_title) && $item->state != 2) : ?>
                                        <div class="d-md-none muted">
                                            <?php echo Text::_($this->escape($item->category_title)); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($item->maintainer_title) && $item->state != 2) : ?>
                                        <div class="d-lg-none muted">
                                            <?php echo $this->escape($item->maintainer_title); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo Text::_($this->escape($item->category_title)); ?>
                                </td>
                                <td class="d-none d-lg-table-cell">
                                    <?php echo $this->escape($item->maintainer_title); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo Text::_('COM_SWJPROJECTS_DOWNLOAD_TYPE_' . $item->download_type); ?>
                                </td>
                                <td class="d-table-cell text-center">
                                    <span class="badge bg-info">
                                        <?php echo (int) $item->downloads; ?>
                                    </span>
                                </td>
                                <td class="d-none d-md-table-cell text-center">
                                    <span class="badge bg-info">
                                        <?php echo (int) $item->hits; ?>
                                    </span>
                                </td>
                                <td class="d-none d-md-table-cell"><?php echo $item->id; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <input type="hidden" name="task" value=""/>
                <input type="hidden" name="boxchecked" value="0"/>
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
