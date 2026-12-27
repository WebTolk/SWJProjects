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

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelationMigration;

$user           = Factory::getApplication()->getIdentity();
$translateForms = $this->translateForms;

$this->document->getWebAssetManager()
    ->useScript('keepalive')
    ->useScript('form.validate')
    ->registerAndUseStyle('com_swjprojects.admin.css', 'com_swjprojects/admin-j4.min.css', ['key' => 'auto', 'relative' => true]);
?>
<form action="<?php echo Route::_('index.php?option=com_swjprojects&view=project&id=' . $this->item->id); ?>"
      method="post" name="adminForm" id="item-form" class="form-validate translate-tabs" enctype="multipart/form-data">
    <fieldset class="row title-alias form-vertical mb-3">
        <div class="col-12 col-md-6">
            <?php echo LayoutHelper::render('components.swjprojects.translate.field', [
                'forms' => $translateForms, 'name' => 'title']); ?>
        </div>
        <div class="col-12 col-md-3">
            <?php echo $this->form->renderField('element'); ?>
        </div>
        <div class="col-12 col-md-3">
            <?php echo $this->form->renderField('alias'); ?>
        </div>
    </fieldset>
    <div class="main-card">
        <div class="row п-0">
            <div class="col-lg-8">
                <?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', ['active' => 'general', 'class']); ?>
                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'general', Text::_('JGLOBAL_FIELDSET_CONTENT')); ?>
                <fieldset class="w-100">
                    <h3 class="mb-3">
                        <?php echo LayoutHelper::render(
                            'components.swjprojects.translate.text',
                            'COM_SWJPROJECTS_PROJECT_INTROTEXT'
                        ); ?>
                    </h3>
                    <?php echo LayoutHelper::render('components.swjprojects.translate.input', [
                        'forms' => $translateForms, 'name' => 'introtext']); ?>
                    <hr>
                    <h3 class="mb-3">
                        <?php echo LayoutHelper::render(
                            'components.swjprojects.translate.text',
                            'COM_SWJPROJECTS_PROJECT_FULLTEXT'
                        ); ?>
                    </h3>
                    <?php echo LayoutHelper::render('components.swjprojects.translate.input', [
                        'forms' => $translateForms, 'name' => 'fulltext']); ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>
                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'payment', Text::_('COM_SWJPROJECTS_PAYMENT')); ?>
                <fieldset>
                    <?php echo $this->form->renderFieldset('payment'); ?>
                    <?php echo LayoutHelper::render('components.swjprojects.translate.fieldset', [
                        'forms' => $translateForms, 'name' => 'payment']); ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>

                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'joomla', Text::_('COM_SWJPROJECTS_JOOMLA')); ?>
                <fieldset>
                    <?php echo $this->form->renderFieldset('joomla'); ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>
                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'server', Text::_('COM_SWJPROJECTS_PROJECT_SERVER')); ?>
                <fieldset>
                    <?php echo $this->form->renderFieldset('server'); ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>

                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'urls', Text::_('COM_SWJPROJECTS_URLS')); ?>
                <?php foreach ($translateForms as $code => $form) :
                    $language = $this->escape($code);
                    ?>
                    <fieldset data-translate-input data-translate="<?php echo $language; ?>" style="display: none">
                        <legend><?php echo Text::_('COM_SWJPROJECTS_DOCUMENTATION'); ?> (<?php echo $language; ?>)</legend>
                        <?php echo $form->renderFieldset('documentation_link'); ?>
                    </fieldset>
                <?php endforeach; ?>
                <fieldset>
                    <?php echo $this->form->renderFieldset('urls'); ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>

                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'relations', Text::_('COM_SWJPROJECTS_RELATIONS')); ?>
                <fieldset>
                    <?php echo $this->form->getInput('relations_mode'); ?>
                    <?php if ($this->item->relations_mode === 'legacy') : ?>
                        <div class="alert alert-info">
                            <?php echo Text::_('COM_SWJPROJECTS_RELATIONS_LEGACY'); ?>
                            <?php if (ProjectRelationMigration::canMigrate($user)) : ?>
                                <a href="<?php echo Route::_('index.php?option=com_swjprojects&task=project.previewRelations'); ?>"
                                   target="_blank" rel="noopener"><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_PREVIEW'); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php echo $this->form->getInput('relations'); ?>
                    <?php else : ?>
                        <?php if ($projects = $this->form->getField('related_projects')) : ?>
                            <?php
                            $groups = Factory::getApplication()->bootComponent('com_swjprojects')->getProjectRelations();
                            $this->getDocument()->addScriptOptions('com_swjprojects.relations', [
                                'id'       => (int) $this->item->id,
                                'groups'   => $groups->membership(),
                                'labels'   => $projects->projectLabels(),
                                'newLabel' => Text::_('COM_SWJPROJECTS_RELATIONS_NEW_PROJECT'),
                            ]);
                            $this->getDocument()->getWebAssetManager()->registerAndUseScript(
                                'com_swjprojects.project-relations',
                                'com_swjprojects/project-relations.js',
                                ['version' => 'auto'],
                                ['defer'   => true],
                                ['core']
                            );
                            echo $this->form->getInput('relations_revision');
                            echo $this->form->getInput('relations_confirm');
                            echo $projects->renderField();
                            ?>
                            <div id="project-group-preview" class="alert alert-info" aria-live="polite" hidden>
                                <div data-current hidden>
                                    <strong><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_CURRENT'); ?> <span data-current-count></span></strong>
                                    <p></p>
                                </div>
                                <div data-incoming hidden>
                                    <strong><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_INCOMING'); ?></strong>
                                    <ul></ul>
                                </div>
                                <strong><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_RESULT'); ?> <span data-result-count></span></strong>
                                <p data-result></p>
                                <p data-leave hidden><?php echo Text::_('COM_SWJPROJECTS_RELATIONS_LEAVE'); ?></p>
                                <div class="form-check" data-merge hidden>
                                    <input type="checkbox" class="form-check-input" id="project-group-approve">
                                    <label class="form-check-label" for="project-group-approve">
                                        <?php echo Text::_('COM_SWJPROJECTS_RELATIONS_APPROVE'); ?>
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php echo $this->form->renderField('external_relations'); ?>
                    <?php endif; ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>

                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'images', Text::_('COM_SWJPROJECTS_IMAGES')); ?>
                <fieldset>
                    <?php if (empty($this->item->id)) : ?>
                        <div class="alert alert-warning">
                            <?php echo Text::_('COM_SWJPROJECTS_IMAGES_AVAILABLE'); ?>
                        </div>
                    <?php else : ?>
                        <?php echo LayoutHelper::render('components.swjprojects.translate.fieldset', [
                            'forms' => $translateForms, 'name' => 'images']); ?>
                    <?php endif; ?>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>

                <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'metadata', Text::_('JGLOBAL_FIELDSET_METADATA_OPTIONS')); ?>
                <fieldset>
                    <div class="row">
                        <div class="col-6">
                            <h4>
                                <?php echo Text::_('COM_SWJPROJECTS_PROJECT'); ?>
                            </h4>
                            <?php echo LayoutHelper::render('components.swjprojects.translate.fieldset', [
                                'forms' => $translateForms, 'name' => 'metadata_project']); ?>
                        </div>
                        <div class="col-6">
                            <h4>
                                <?php echo Text::_('COM_SWJPROJECTS_VERSIONS'); ?>
                            </h4>
                            <?php echo LayoutHelper::render('components.swjprojects.translate.fieldset', [
                                'forms' => $translateForms, 'name' => 'metadata_versions']); ?>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6">
                            <h4>
                                <?php echo Text::_('COM_SWJPROJECTS_DOCUMENTATION'); ?>
                            </h4>
                            <?php echo LayoutHelper::render('components.swjprojects.translate.fieldset', [
                                'forms' => $translateForms, 'name' => 'metadata_documentation']); ?>
                        </div>
                    </div>
                </fieldset>
                <?php echo HTMLHelper::_('uitab.endTab'); ?>
                <?php echo HTMLHelper::_('uitab.endTabSet'); ?>
            </div>
            <div class="col-lg-4">
                <div class="form-vertical p-3">
                    <div class="options-form">
                        <?php echo $this->form->renderFieldset('global'); ?>
                    </div>
                    <div class="options-form">
                        <legend><?php echo Text::_('COM_SWJPROJECTS_STATISTICS'); ?></legend>
                        <?php echo $this->form->renderFieldset('statistics'); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <input type="hidden" name="task" value=""/>
    <input type="hidden" name="return" value="<?php echo Factory::getApplication()->input->getCmd('return'); ?>"/>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
