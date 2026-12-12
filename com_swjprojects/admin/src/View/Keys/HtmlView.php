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

namespace Joomla\Component\SWJProjects\Administrator\View\Keys;

defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\KeysHelper;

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
     * @since  1.3.0
     */
    protected $state;

    /**
     * Keys array.
     *
     * @var  array
     *
     * @since  1.3.0
     */
    protected $items;

    /**
     * Pagination object.
     *
     * @var  Pagination
     *
     * @since  1.3.0
     */
    protected $pagination;

    /**
     * Form object for search filters.
     *
     * @var  Form
     *
     * @since  1.3.0
     */
    public $filterForm;

    /**
     * The active search filters.
     *
     * @var  array
     *
     * @since  1.3.0
     */
    public $activeFilters;

    /**
     * View sidebar.
     *
     * @var  string
     *
     * @since  1.3.0
     */
    public $sidebar;

    /**
     * Display the view.
     *
     * @param   string  $tpl  The name of the template file to parse.
     *
     * @throws  \Exception
     *
     * @return  mixed  A string if successful, otherwise an Error object.
     *
     * @since  1.3.0
     */
    public function display($tpl = null)
    {
        if (!KeysHelper::can($this->getCurrentUser())) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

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
     * @since  1.3.0
     */
    protected function addToolbar()
    {
        $user    = $this->getCurrentUser();
        $toolbar = $this->getDocument()->getToolbar();

        // Set page title
        ToolbarHelper::title(Text::_('COM_SWJPROJECTS') . ': ' . Text::_('COM_SWJPROJECTS_KEYS'), 'cube');

        // Add create button
        if (KeysHelper::can($user, 'create')) {
            ToolbarHelper::addNew('key.add');
        }

        // Add publish & unpublish buttons
        if (KeysHelper::can($user, 'edit.state')) {
            ToolbarHelper::publish('keys.publish', 'JTOOLBAR_PUBLISH', true);
            ToolbarHelper::unpublish('keys.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        }

        // Add delete/trash buttons
        if ($this->state->get('filter.published') == -2 && KeysHelper::can($user, 'delete')) {
            ToolbarHelper::deleteList('JGLOBAL_CONFIRM_DELETE', 'keys.delete', 'JTOOLBAR_EMPTY_TRASH');
        } elseif (KeysHelper::can($user, 'edit.state')) {
            ToolbarHelper::trash('keys.trash');
        }

        // Add preferences button
        if ($user->authorise('core.admin', 'com_swjprojects') || $user->authorise('core.options', 'com_swjprojects')) {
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
     * @since  1.3.0
     */
    protected function getSortFields()
    {
        return [
            'k.state'      => Text::_('JSTATUS'),
            'k.id'         => Text::_('JGRID_HEADING_ID'),
            'k.email'      => Text::_('JGLOBAL_EMAIL'),
            'k.date_start' => Text::_('COM_SWJPROJECTS_DATE_START'),
            'k.date_end'   => Text::_('COM_SWJPROJECTS_DATE_END'),
        ];
    }
}
