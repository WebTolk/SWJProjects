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

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;

use function defined;
use function implode;
use function is_numeric;
use function property_exists;
use function str_replace;
use function stripos;
use function substr;
use function trim;

class VersionsModel extends ListModel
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
                'id', 'v.id',
                'published', 'state', 'v.state',
                'version',
                'tag', 'v.tag', 'v.stability',
                'downloads', 'v.downloads',
                'project_id', 'v.project_id', 'p.id',
                'project_title', 'pl.title',
                'element', 'p.element',
            ];
        }

        parent::__construct($config);
    }

    /**
     * Method to get an array of versions data.
     *
     * @return  mixed  Versions objects array on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItems()
    {
        if ($items = parent::getItems()) {
            foreach ($items as &$item) {
                // Set project title
                $item->project_title = (empty($item->project_title)) ? $item->project_element : $item->project_title;

                // Set version & title
                $item->version = $item->major . '.' . $item->minor . '.' . $item->patch;
                if (property_exists($item, 'hotfix') && !empty($item->hotfix)) {
                    $item->version .= '.' . $item->hotfix;
                }
                $item->title = $item->project_title . ' ' . $item->version;
                if ($item->tag !== 'stable') {
                    $item->version .= ' ' . $item->tag;
                    $item->title .= ' ' . Text::_('COM_SWJPROJECTS_VERSION_TAG_' . $item->tag);
                    if ($item->tag !== 'dev' && !empty($item->stage)) {
                        $item->version .= $item->stage;
                        $item->title .= ' ' . $item->stage;
                    }
                }
            }
        }

        return $items;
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

        // Set project filter state
        $project = $this->getUserStateFromRequest($this->context . '.filter.project_id', 'filter_project_id', '');
        $this->setState('filter.project_id', $project);

        // Set tag filter state
        $tag = $this->getUserStateFromRequest($this->context . '.filter.tag', 'filter_tag', '');
        $this->setState('filter.tag', $tag);

        // List state information
        $ordering  = empty($ordering) ? 'v.date' : $ordering;
        $direction = empty($direction) ? 'desc' : $direction;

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
        $id .= ':' . $this->getState('filter.project_id');
        $id .= ':' . $this->getState('filter.tag');

        return parent::getStoreId($id);
    }

    /**
     * Build an sql query to load versions list.
     *
     * @return  DatabaseQuery  Database query to load versions list.
     *
     * @since  1.0.0
     */
    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select(['v.*', 'CONCAT(v.major, ".", v.minor, ".", v.patch) as version'])
            ->from($db->quoteName('#__swjprojects_versions', 'v'));

        // Join over the projects
        $query->select(['p.id as project_id', 'p.element as project_element'])
            ->leftJoin($db->quoteName('#__swjprojects_projects', 'p') . ' ON p.id = v.project_id');

        // Join over translates
        $translate = TranslationHelper::getCurrent();
        $query->select(['t_p.title as project_title'])
            ->leftJoin($db->quoteName('#__swjprojects_translate_projects', 't_p')
                . ' ON t_p.id = p.id AND ' . $db->quoteName('t_p.language') . ' = ' . $db->quote($translate));

        // Filter by published state
        $published = $this->getState('filter.published');
        if (is_numeric($published)) {
            $query->where('v.state = ' . (int) $published);
        } elseif ($published === '') {
            $query->where('(v.state = 0 OR v.state = 1)');
        }

        // Filter by project state
        $project = $this->getState('filter.project_id');
        if (is_numeric($project)) {
            $query->where('v.project_id = ' . (int) $project);
        }

        // Filter by tag state
        $tag = $this->getState('filter.tag');
        if (!empty($tag)) {
            $query->where($db->quoteName('v.tag') . ' = :tag')->bind(':tag', $tag);
        }

        // Filter by search
        $search = $this->getState('filter.search');
        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('v.id = ' . (int) substr($search, 3));
            } else {
                $sql     = [];
                $columns = ['v.tag', 'p.element', 't_p.title', 'ta_v.changelog'];

                foreach ($columns as $column) {
                    $sql[] = $db->quoteName($column) . ' LIKE '
                        . $db->quote('%' . str_replace(' ', '%', $db->escape(trim($search), true) . '%'));
                }

                $query->leftJoin($db->quoteName('#__swjprojects_translate_versions', 'ta_v') . ' ON ta_v.id = v.id')
                    ->where('(' . implode(' OR ', $sql) . ')');
            }
        }

        // Group by
        $query->group(['v.id']);

        // Add the list ordering clause
        $ordering  = $this->state->get('list.ordering', 'v.date');
        $direction = $this->state->get('list.direction', 'desc');

        if ($ordering == 'title') {
            $query->order($db->escape('project_title') . ' ' . $db->escape($direction))
                ->order($db->escape('major') . ' ' . $db->escape($direction))
                ->order($db->escape('minor') . ' ' . $db->escape($direction))
                ->order($db->escape('patch') . ' ' . $db->escape($direction))
                ->order($db->escape('hotfix') . ' ' . $db->escape($direction))
                ->order($db->escape('stability') . ' ' . $db->escape($direction))
                ->order($db->escape('stage') . ' ' . $db->escape($direction));
        } elseif ($ordering == 'version') {
            $query->order($db->escape('major') . ' ' . $db->escape($direction))
                ->order($db->escape('minor') . ' ' . $db->escape($direction))
                ->order($db->escape('patch') . ' ' . $db->escape($direction))
                ->order($db->escape('hotfix') . ' ' . $db->escape($direction))
                ->order($db->escape('stability') . ' ' . $db->escape($direction))
                ->order($db->escape('stage') . ' ' . $db->escape($direction));
        } else {
            $query->order($db->escape($ordering) . ' ' . $db->escape($direction));
        }

        return $query;
    }
}
