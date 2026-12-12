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

namespace Joomla\Component\SWJProjects\Administrator\View\Category;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\SWJProjectsHelper;
use Joomla\Component\SWJProjects\Site\Service\ViewAccess;

use function count;
use function defined;
use function implode;

class HtmlView extends BaseHtmlView
{
    /**
     * Model state variables.
     *
     * @var  Joomla\CMS\Object\CMSObject
     *
     * @since  1.0.0
     */
    protected $state;

    /**
     * Form object.
     *
     * @var  Form
     *
     * @since  1.0.0
     */
    protected $form;

    /**
     * Translates forms array.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    protected $translateForms;

    /**
     * Category object.
     *
     * @var  object
     *
     * @since  1.0.0
     */
    protected $item;

    /**
     * Execute and display a template script.
     *
     * @param   string  $tpl  The name of the template file to parse.
     *
     * @return  mixed  A string if successful, otherwise an Error object.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        $model                = $this->getModel();
        $this->state          = $model->getState();
        $this->form           = $model->getForm();
        $this->translateForms = $model->getTranslateForms();
        $this->item           = $model->getItem();

        // Check for errors
        if (count($errors = $model->getErrors())) {
            throw new \Exception(implode('\n', $errors), 500);
        }

        // Add title and toolbar
        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Add title and toolbar.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        $isNew   = ($this->item->id == 0);
        $canDo   = SWJProjectsHelper::getActions('com_swjprojects', 'category', $this->item->id);
        $toolbar = $this->getDocument()->getToolbar();

        // Disable menu
        Factory::getApplication()->input->set('hidemainmenu', true);

        // Set page title
        $title = ($isNew) ? Text::_('COM_SWJPROJECTS_CATEGORY_ADD') : Text::_('COM_SWJPROJECTS_CATEGORY_EDIT');
        ToolbarHelper::title(Text::_('COM_SWJPROJECTS') . ': ' . $title, 'cube');

        // Add apply & save buttons
        if ($canDo->get('core.edit')) {
            ToolbarHelper::apply('category.apply');
            ToolbarHelper::save('category.save');
        }

        // Add save new button
        if ($canDo->get('core.create')) {
            ToolbarHelper::save2new('category.save2new');
        }

        // Add cancel button
        ToolbarHelper::cancel('category.cancel', 'JTOOLBAR_CLOSE');

        // Add translate switcher
        $switcher = LayoutHelper::render('components.swjprojects.translate.switcher');
        $toolbar->appendButton('Custom', $switcher, 'translate-switcher');

        // Add GitHub button
        $link   = 'https://github.com/WebTolk/SWJProjects';
        $github = LayoutHelper::render(
            'components.swjprojects.toolbar.link',
            ['link' => $link, 'text' => 'GitHub', 'icon' => ' fab fa-github', 'new' => true]
        );
        $toolbar->appendButton('Custom', $github, 'github');

        // Add preview button
        if ($this->item->id && ViewAccess::canPreview()) {
            $link    = 'index.php?option=com_swjprojects&task=siteRedirect&page=projects&debug=1&id=' . $this->item->id;
            $preview = LayoutHelper::render(
                'components.swjprojects.toolbar.link',
                ['link' => $link, 'text' => 'JGLOBAL_PREVIEW', 'icon' => 'eye']
            );
            $toolbar->appendButton('Custom', $preview, 'preview');
        }
    }
}
