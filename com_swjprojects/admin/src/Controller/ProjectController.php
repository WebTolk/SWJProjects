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

namespace Joomla\Component\SWJProjects\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Joomla\Component\SWJProjects\Administrator\Model\ProjectModel;
use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelationMigration;

use function defined;

defined('_JEXEC') or die;

class ProjectController extends FormController
{
    /**
     * The prefix to use with controller messages.
     *
     * @var  string
     *
     * @since  1.0.0
     */
    protected $text_prefix = 'COM_SWJPROJECTS_PROJECT';

    public function previewRelations(): void
    {
        $view = $this->getView('Project', 'html', '', ['base_path' => $this->basePath]);
        $view->setDocument($this->app->getDocument());
        $view->setLayout('migration');
        $view->display();
    }

    public function migrateRelations(): void
    {
        if (!$this->checkToken()) {
            return;
        }

        if (!ProjectRelationMigration::canMigrate($this->app->getIdentity())) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $migration = $this->app->bootComponent('com_swjprojects')->getRelationMigration();

        try {
            $migration->apply($this->input->post->getCmd('plan'));
            $this->getModel()->clearRelationCache();
            $this->setMessage(Text::_('COM_SWJPROJECTS_RELATIONS_APPLIED'));
            $this->setRedirect(Route::_('index.php?option=com_swjprojects&view=projects', false));
        } catch (\RuntimeException $error) {
            $this->setMessage($error->getMessage(), 'error');
            $this->setRedirect(Route::_('index.php?option=com_swjprojects&task=project.previewRelations', false));
        }
    }

    protected function postSaveHook(BaseDatabaseModel $model, $validData = [])
    {
        if ($model instanceof ProjectModel) {
            $model->refreshAfterSave();
        }
    }
}
