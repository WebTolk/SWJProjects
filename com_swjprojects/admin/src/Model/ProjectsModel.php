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

namespace Joomla\Component\SWJProjects\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;

use function implode;
use function is_numeric;
use function str_replace;
use function stripos;
use function substr;
use function trim;

class ProjectsModel extends ListModel
{
    /**
     * Constructor.
     *
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @since  1.0.0
     */
    public function __construct($config = [])
    {
        // Add the ordering filtering fields whitelist
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'p.id',
                'title',
                'published', 'state', 'p.state','p.visible',
                'category', 'category_id', 'c.id', 'p.catid', 'catid', 'category_title', 'cl.title',
                'maintainer', 'maintainer_id', 'm.id', 'p.maintainer_id', 'maintainer_title', 't_m.title',
                'download_type', 'p.download_type',
                'downloads', 'p.downloads',
                'hits', 'p.hits',
                'ordering', 'p.ordering',
            ];
        }
        parent::__construct($config);
    }

    /**
     * Method to auto-populate the model state.
     *
     * @param   string  $ordering   An optional ordering field.
     * @param   string  $direction  An optional direction (asc|desc).
     *
     * @since  1.0.0
     */
    protected function populateState($ordering = null, $direction = null)
    {
        // Set search filter state
        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        // Set published filter state
        $published = $this->getUserStateFromRequest($this->context . '.filter.published', 'filter_published', '');
        $this->setState('filter.published', $published);

        // Set project vislble filter state
        $project_visible = $this->getUserStateFromRequest($this->context . '.filter.visible', 'filter_visible', '');
        $this->setState('filter.visible', $project_visible);

        // Set category filter state
        $category = $this->getUserStateFromRequest($this->context . '.filter.category  ', 'filter_category', '');
        $this->setState('filter.category  ', $category);

        // Set maintainer filter state
        $maintainer = $this->getUserStateFromRequest($this->context . '.filter.maintainer', 'filter_maintainer', '');
        $this->setState('filter.maintainer', $maintainer);

        // Set download_type filter state
        $download_type = $this->getUserStateFromRequest($this->context . '.filter.download_type  ', 'filter_download_type', '');
        $this->setState('filter.download_type  ', $download_type);

        // List state information
        $ordering  = empty($ordering) ? 'p.ordering' : $ordering;
        $direction = empty($direction) ? 'asc' : $direction;

        parent::populateState($ordering, $direction);
    }

    /**
     * Method to get a store id based on model configuration state.
     *
     * @param   string  $id  A prefix for the store id.
     *
     * @return  string  A store id.
     *
     * @since  1.0.0
     */
    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.published');
        $id .= ':' . $this->getState('filter.category');
        $id .= ':' . $this->getState('filter.maintainer');
        $id .= ':' . $this->getState('filter.download_type');

        return parent::getStoreId($id);
    }

    /**
     * Build an sql query to load projects list.
     *
     * @return  DatabaseQuery  Database query to load projects list.
     *
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select(['p.*'])
            ->from($db->quoteName('#__swjprojects_projects', 'p'));

        // Join over the categories
        $query->select(['c.id as category_id', 'c.alias as category_alias'])
            ->leftJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = p.catid');

        // Join over translates
        $translate = TranslationHelper::getCurrent();
        $query->select(['t_p.title as title'])
            ->leftJoin($db->quoteName('#__swjprojects_translate_projects', 't_p')
                . ' ON t_p.id = p.id AND ' . $db->quoteName('t_p.language') . ' = ' . $db->quote($translate));

        $query->select(['t_c.title as category_title'])
            ->leftJoin($db->quoteName('#__swjprojects_translate_categories', 't_c')
                . ' ON t_c.id = c.id AND ' . $db->quoteName('t_c.language') . ' = ' . $db->quote($translate));

        $query->select(['m.id as maintainer_id', 'm.alias as maintainer_alias', 't_m.title as maintainer_title'])
            ->leftJoin($db->quoteName('#__swjprojects_maintainers', 'm') . ' ON m.id = p.maintainer_id')
            ->leftJoin($db->quoteName('#__swjprojects_translate_maintainers', 't_m')
                . ' ON t_m.id = m.id AND ' . $db->quoteName('t_m.language') . ' = ' . $db->quote($translate));

        // Count over versions for download counter
        $subQuerySumDownloads = $db->getQuery(true);
        $subQuerySumDownloads
            ->select('SUM(' . $db->quoteName('vd.downloads') . ')')
            ->from($db->quoteName('#__swjprojects_versions', 'vd'))
            ->where($db->quoteName('vd.project_id') . ' = ' . $db->quoteName('p.id'))
            ->where($db->quoteName('vd.state') . ' = ' . $db->quote('1'));
        $query->select('(' . (string) $subQuerySumDownloads . ') AS ' . $db->quoteName('downloads'));

        // Filter by published state
        $published = $this->getState('filter.published');
        if (is_numeric($published)) {
            $query->where('p.state = ' . (int) $published);
        } elseif ($published === '') {
            $query->where('(p.state = 0 OR p.state = 1)');
        }

        $project_visible = $this->getState('filter.visible');
        if (is_numeric($project_visible)) {
            $query->where('p.visible = ' . (int) $project_visible);
        } elseif ($project_visible === '') {
            $query->where('(p.visible = 0 OR p.visible = 1)');
        }

        // Filter by category state
        $category = $this->getState('filter.category');
        if (is_numeric($category)) {
            $query->where('p.catid = ' . (int) $category);
        }

        // Filter by maintainer state
        $maintainer = $this->getState('filter.maintainer');
        if (is_numeric($maintainer)) {
            $query->where('p.maintainer_id = ' . (int) $maintainer);
        }

        // Filter by download_type state
        $download_type = $this->getState('filter.download_type');
        if (!empty($download_type) && !empty($download_type = trim($download_type))) {
            $query->where($db->quoteName('p.download_type') . ' = ' . $db->quote($download_type));
        }

        // Filter by search
        $search = $this->getState('filter.search');
        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('p.id = ' . (int) substr($search, 3));
            } else {
                $sql     = [];
                $columns = ['p.element', 'c.alias', 't_c.title', 'ta_p.title', 'm.alias', 'ta_m.title'];

                foreach ($columns as $column) {
                    $sql[] = $db->quoteName($column) . ' LIKE '
                        . $db->quote('%' . str_replace(' ', '%', $db->escape(trim($search), true) . '%'));
                }

                $query->leftJoin($db->quoteName('#__swjprojects_translate_projects', 'ta_p') . ' ON ta_p.id = p.id')
                    ->leftJoin($db->quoteName('#__swjprojects_translate_maintainers', 'ta_m') . ' ON ta_m.id = m.id')
                    ->where('(' . implode(' OR ', $sql) . ')');
            }
        }

        // Group by
        $query->group(['p.id']);

        // Add the list ordering clause
        $ordering  = $this->state->get('list.ordering', 'p.ordering');
        $direction = $this->state->get('list.direction', 'asc');
        $query->order($db->escape($ordering) . ' ' . $db->escape($direction));

        return $query;
    }

    /**
     * Method to get an array of projects data.
     *
     * @return  mixed  Projects objects array on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItems()
    {
        if ($items = parent::getItems()) {
            foreach ($items as &$item) {
                // Set title
                $item->title = (empty($item->title)) ? $item->element : $item->title;

                // Set category title
                $item->category_title = (empty($item->category_title)) ? $item->category_alias : $item->category_title;

                // Set maintainer title
                $item->maintainer_title = (empty($item->maintainer_title)) ? $item->maintainer_alias : $item->maintainer_title;
            }
        }

        return $items;
    }
}
