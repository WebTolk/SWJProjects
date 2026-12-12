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
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\Component\SWJProjects\Administrator\Helper\KeysHelper;
use Joomla\Utilities\ArrayHelper;

$app = Factory::getApplication();
$wa  = $this->document->getWebAssetManager();
$wa->registerAndUseStyle('com_swjprojects.admin.css', 'com_swjprojects/admin-j4.min.css', ['key' => 'auto', 'relative' => true]);
$user      = $app->getIdentity();
$canEdit   = KeysHelper::can($user, 'edit');
$canChange = KeysHelper::can($user, 'edit.state');
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));

$columns = 9;
?>
<form action="<?php echo Route::_('index.php?option=com_swjprojects&view=keys'); ?>" method="post"
      name="adminForm" id="adminForm" class="clearfix">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <table id="keysList" class="table itemList">
                        <thead>
                        <tr>
                            <td class="w-1 text-center">
                                <?php echo HTMLHelper::_('grid.checkall'); ?>
                            </td>
                            <th scope="col" class="w-1 text-center">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'JSTATUS',
                                    'k.state',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col">
                                <?php echo Text::_('COM_SWJPROJECTS_KEY'); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_ORDER',
                                    'k.order',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo Text::_('COM_SWJPROJECTS_USER'); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo Text::_('COM_SWJPROJECTS_PROJECTS'); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_DATE_START',
                                    'k.date_start',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'COM_SWJPROJECTS_DATE_END',
                                    'k.date_end',
                                    $listDirn,
                                    $listOrder
                                ); ?>
                            </th>
                            <th scope="col" class="w-5 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_(
                                    'searchtools.sort',
                                    'JGRID_HEADING_ID',
                                    'k.id',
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
                        <tbody>
                        <?php foreach ($this->items as $i => $item) :
                            $link = ($canEdit) ? Route::_('index.php?option=com_swjprojects&task=key.edit&id='
                                . $item->id) : '';
                            ?>
                            <tr class="row<?php echo $i % 2; ?>" data-draggable-group="1">
                                <td class="text-center">
                                    <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->key); ?>
                                </td>
                                <td class="text-center">
                                    <?php echo (new PublishedButton())->render((int) $item->state, $i, [
                                        'task_prefix' => 'keys.',
                                        'disabled'    => !$canChange,
                                        'id'          => 'state-' . $item->id,
                                    ]); ?>
                                </td>
                                <td>
                                    <a <?php echo ($link) ? 'href="' . $link . '"' : 'disable'; ?>>
                                        <strong><?php echo $this->escape($item->key); ?></strong>
                                    </a>
                                    <?php if (!empty($item->domain)) :?>
                                        <p><code><?php echo $this->escape($item->domain); ?></code></p>
                                    <?php endif; ?>
                                    <?php if (!empty($item->note)) :?>
                                        <p class="m-0 border p-1"><small><?php echo $this->escape($item->note); ?></small></p>
                                    <?php endif; ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $item->order; ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php if (!empty($item->user)) {
                                        echo $item->user->name . ' (' . $item->user->email . ')';
                                    } ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo implode(', ', ArrayHelper::getColumn($item->projects, 'title')); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $item->date_start ? HTMLHelper::_('date', $item->date_start, Text::_('DATE_FORMAT_LC5')) : Text::_('JNONE'); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $item->date_end ?
                                        HTMLHelper::_('date', $item->date_end, Text::_('DATE_FORMAT_LC5'))
                                        : Text::_('JNEVER'); ?>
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
