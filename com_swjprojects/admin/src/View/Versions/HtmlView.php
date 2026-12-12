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

namespace Joomla\Component\SWJProjects\Administrator\View\Versions;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\SWJProjectsHelper;

use function count;
use function defined;
use function implode;

class HtmlView extends BaseHtmlView
{
    /**
     * Form object for search filters.
     *
     * @var  Form
     *
     * @since  1.0.0
     */
    public $filterForm;
    /**
     * The active search filters.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    public $activeFilters;
    /**
     * View sidebar.
     *
     * @var  string
     *
     * @since  1.0.0
     */
    public $sidebar;
    /**
     * Model state variables.
     *
     * @var  Joomla\CMS\Object\CMSObject
     *
     * @since  1.0.0
     */
    protected $state;
    /**
     * Versions array.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    protected $items;
    /**
     * Pagination object.
     *
     * @var  Pagination
     *
     * @since  1.0.0
     */
    protected $pagination;

    /**
     * Display the view.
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
        $model               = $this->getModel();
        $this->state         = $model->getState();
        $this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // Add title and toolbar
        $this->addToolbar();

        // Check for errors
        if (count($errors = $model->getErrors())) {
            throw new \Exception(implode('\n', $errors), 500);
        }

        parent::display($tpl);
    }

    /**
     * Add title and toolbar.
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        $canDo   = SWJProjectsHelper::getActions('com_swjprojects', 'versions');
        $toolbar = $this->getDocument()->getToolbar();

        // Set page title
        ToolbarHelper::title(Text::_('COM_SWJPROJECTS') . ': ' . Text::_('COM_SWJPROJECTS_VERSIONS'), 'cube');

        // Add create button
        if ($canDo->get('core.create')) {
            ToolbarHelper::addNew('version.add');
        }

        // Add publish & unpublish buttons
        if ($canDo->get('core.edit.state')) {
            ToolbarHelper::publish('versions.publish', 'JTOOLBAR_PUBLISH', true);
            ToolbarHelper::unpublish('versions.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        }

        // Add delete/trash buttons
        if ($this->state->get('filter.published') == -2 && $canDo->get('core.delete')) {
            ToolbarHelper::deleteList('JGLOBAL_CONFIRM_DELETE', 'versions.delete', 'JTOOLBAR_EMPTY_TRASH');
        } elseif ($canDo->get('core.edit.state')) {
            ToolbarHelper::trash('versions.trash');
        }

        // Add preferences button
        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            ToolbarHelper::preferences('com_swjprojects');
        }

        // Add GitHub button
        $link   = 'https://github.com/WebTolk/SWJProjects';
        $github = LayoutHelper::render(
            'components.swjprojects.toolbar.link',
            ['link' => $link, 'text' => 'GitHub', 'icon' => ' fab fa-github', 'new' => true]
        );
        $toolbar->appendButton('Custom', $github, 'github');
    }

    /**
     * Returns an array of fields the table can be sorted by.
     *
     * @return  array  Array containing the field name to sort by as the key and display text as value.
     *
     * @since  1.0.0
     */
    protected function getSortFields()
    {
        return [
            'v.state'     => Text::_('JSTATUS'),
            'v.id'        => Text::_('JGRID_HEADING_ID'),
            'title'       => Text::_('JGLOBAL_TITLE'),
            'p.element'   => Text::_('COM_SWJPROJECTS_ELEMENT'),
            'v.version'   => Text::_('COM_SWJPROJECTS_VERSION'),
            'v.tag'       => Text::_('COM_SWJPROJECTS_VERSION_TAG'),
            'v.downloads' => Text::_('COM_SWJPROJECTS_STATISTICS_DOWNLOADS'),
        ];
    }
}
