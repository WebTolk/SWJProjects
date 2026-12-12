<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$plan = $this->migration;
?>
<div class="card card-body" id="project-relations-migration">
    <?php if (!$plan['legacy']) : ?>
        <p class="alert alert-success"><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_ACTIVE'); ?></p>
    <?php else : ?>
        <p class="lead">
            <?php echo $this->escape($plan['summary']); ?>
        </p>
        <?php foreach (['errors' => 'danger', 'warnings' => 'warning'] as $type => $class) : ?>
            <?php foreach ($plan[$type] as $message) : ?>
                <p class="alert alert-<?php echo $class; ?>"><?php echo $this->escape($message); ?></p>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <?php foreach ($plan['groups'] as $number => $group) : ?>
            <details class="mb-3">
                <summary class="p-2 bg-body-tertiary">
                    <strong><?php echo Text::sprintf('COM_SWJPROJECTS_RELATIONS_NUMBER', $number + 1, count($group)); ?></strong>
                    &nbsp;<?php echo $this->escape(implode(', ', array_column($group, 'title'))); ?>
                </summary>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_PROJECT'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_BEFORE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_ADDED'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($group as $id => $row) : ?>
                                <tr>
                                    <th scope="row"><?php echo $id . ' · ' . $this->escape($row['title']); ?></th>
                                    <?php foreach (['before', 'added'] as $field) : ?>
                                        <td><?php echo $this->escape(implode(', ', array_map(
                                            static fn ($peer) => $group[$peer]['title'],
                                            $row[$field]
                                        )) ?: '—'); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endforeach; ?>

        <?php if (!$plan['errors']) : ?>
            <form method="post" action="<?php echo Route::_('index.php?option=com_swjprojects&task=project.migrateRelations'); ?>">
                <input type="hidden" name="plan" value="<?php echo $this->escape($plan['token']); ?>">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button type="submit" class="btn btn-success">
                    <?php echo Text::_('COM_SWJPROJECTS_RELATIONS_APPLY'); ?>
                </button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <a class="mt-3" href="<?php echo Route::_('index.php?option=com_swjprojects&view=projects'); ?>">
        <?php echo Text::_('COM_SWJPROJECTS_PROJECTS'); ?>
    </a>
</div>
