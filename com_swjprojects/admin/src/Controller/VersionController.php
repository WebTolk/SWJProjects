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
use Joomla\CMS\Router\Route;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Administrator\Model\VersionModel;

use function defined;

defined('_JEXEC') or die;

class VersionController extends FormController
{
    /**
     * The prefix to use with controller messages.
     *
     * @var  string
     *
     * @since  1.0.0
     */
    protected $text_prefix = 'COM_SWJPROJECTS_VERSION';

    /**
     * Open a new version with the source translations. No writes until the user saves.
     */
    public function copy(): bool
    {
        $this->checkToken();
        $id = (int) ($this->input->post->get('cid', [], 'array')[0] ?? 0);

        if ($id < 1 || !$this->allowEdit(['id' => $id])) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if (!parent::add()) {
            return false;
        }

        /** @var VersionModel $model */
        $model  = $this->getModel();
        $source = $model->getItem($id);
        if (!$source || (int) $source->id !== $id) {
            throw new \RuntimeException(Text::_('COM_SWJPROJECTS_ERROR_PAGE_NOT_FOUND'), 404);
        }

        $this->app->setUserState($this->option . '.edit.' . $this->context . '.data', $this->copyData((array) $source));

        return true;
    }

    private function copyData(array $data): array
    {
        $data['id']        = 0;
        $data['state']     = 0;
        $data['downloads'] = 0;
        unset($data['file'], $data['file_delete']);

        return $data;
    }

    /**
     * Method to reload a record.
     *
     * @param   string  $key     The name of the primary key of the URL variable.
     * @param   string  $urlVar  The name of the URL variable if different from the primary key.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function reload($key = null, $urlVar = null)
    {
        // Check for request forgeries
        $this->checkToken();

        $app = $this->app;
        /** @var VersionModel $model */
        $model = $this->getModel();
        $data  = $this->input->post->get('jform', [], 'array');

        // Determine the name of the primary key for the data
        if (empty($key)) {
            $key = $model->getTable()->getKeyName();
        }

        // To avoid data collisions the urlVar may be different from the primary key
        if (empty($urlVar)) {
            $urlVar = $key;
        }

        $recordId = $this->input->getInt($urlVar);

        // Populate the row id from the session
        $data[$key] = $recordId;

        // Check if it is allowed to edit or create the data
        if (($recordId && !$this->allowEdit($data, $key)) || (!$recordId && !$this->allowAdd($data))) {
            $this->setRedirect(
                Route::_(
                    'index.php?option=' . $this->option . '&view=' . $this->view_list
                    . $this->getRedirectToListAppend(),
                    false
                )
            );
            $this->redirect();
        }

        // The redirect url
        $redirectUrl = Route::_(
            'index.php?option=' . $this->option . '&view=' . $this->view_item
            . $this->getRedirectToItemAppend($recordId, $urlVar),
            false
        );

        // Validate the posted data
        $form           = $model->getForm($data, false);
        $translateForms = $model->getTranslateForms(false);

        if (!$form || !$translateForms) {
            $app->enqueueMessage($model->getError(), 'error');

            $this->setRedirect($redirectUrl);
            $this->redirect();
        }

        // Filter base data
        $value = $form->filter($data);

        // Filter translates data
        $value['translates'] = [];

        foreach (TranslationHelper::getCodes() as $code) {
            $translateForm = (!empty($translateForms[$code])) ? $translateForms[$code] : false;
            if ($translateForm) {
                $translate                  = $data['translates'][$code];
                $value['translates'][$code] = $translateForm->filter($translate);
            }
        }

        // Save the value in the session
        $app->setUserState($this->option . '.edit.' . $this->context . '.data', $value);

        // Redirect
        $this->setRedirect($redirectUrl);
        $this->redirect();
    }

    /**
     * Method to save a record.
     *
     * @param   string  $key     The name of the primary key of the URL variable.
     * @param   string  $urlVar  The name of the URL variable if different from the primary key.
     *
     * @return  boolean  True if successful, false otherwise.
     *
     * @since  1.0.0
     */
    public function save($key = null, $urlVar = null)
    {
        // Check for request forgeries
        $this->checkToken();

        // Set file to data
        $data  = $this->input->post->get('jform', [], 'array');
        $files = $this->input->files->get('jform', '', 'raw');

        $data['file_upload'] = (!empty($files['file_upload'])) ? $files['file_upload'] : '';

        if ($this->getTask() === 'save2copy') {
            $id = $this->input->getInt('id');
            if ($id < 1 || !$this->allowEdit(['id' => $id]) || !$this->allowAdd()) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            // A validation failure must reopen the new record, never the source.
            $this->input->set('id', 0);
            $data = $this->copyData($data);
        }

        $this->input->post->set('jform', $data);

        return parent::save($key, $urlVar);
    }
}
