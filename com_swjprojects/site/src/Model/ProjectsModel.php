<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

namespace Joomla\Component\SWJProjects\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\SWJProjects\Administrator\Helper\ProjectLinksHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Component\SWJProjects\Site\Helper\ImagesHelper;
use Joomla\Component\SWJProjects\Site\Helper\KeysHelper;
use Joomla\Component\SWJProjects\Site\Helper\RouteHelper;
use Joomla\Component\SWJProjects\Site\Service\VersionResolver;
use Joomla\Component\SWJProjects\Site\Service\ViewAccess;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

use function array_filter;
use function array_merge;
use function array_pad;
use function array_unique;
use function explode;
use function implode;
use function is_array;
use function is_numeric;
use function nl2br;
use function serialize;

class ProjectsModel extends ListModel
{
    /**
     * Model context string.
     *
     * @var  string
     *
     * @since  1.0.0
     */
    protected $_context = 'com_swjprojects.projects';

    /**
     * An category.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    protected $_item = null;

    /**
     * Category parent object.
     *
     * @var  object
     *
     * @since  1.0.0
     */
    protected $_categoryParent = null;

    /**
     * Projects categories array
     *
     * @var  array
     *
     * @since  1.5.0
     */
    protected $_categories = null;

    /**
     * Translates languages.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    protected $translates = null;

    /**
     * Path to files.
     *
     * @var  array
     *
     * @since  1.0.0
     */
    protected $filesPath = null;

    /**
     * Constructor.
     *
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function __construct($config = [])
    {
        $params = ComponentHelper::getParams('com_swjprojects');

        // Set files paths
        $root            = $params->get('files_folder');
        $this->filesPath = [
            'root'     => $root,
            'versions' => $root . '/versions',
        ];

        // Set translates
        $this->translates = [
            'current' => TranslationHelper::getCurrent(),
            'default' => TranslationHelper::getDefault(),
        ];

        parent::__construct($config);
    }

    /**
     * Method to auto-populate the model state.
     *
     * @param   string  $ordering   An optional ordering field.
     * @param   string  $direction  An optional direction (asc|desc).
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function populateState($ordering = null, $direction = null)
    {
        $app = Factory::getApplication('site');

        // Set request states
        $this->setState('category.id', $app->getInput()->getInt('id', 1));

        // Merge global and menu item params into new object
        $params     = $app->getParams();
        $menuParams = new Registry();
        $menu       = $app->getMenu()->getActive();
        if ($menu) {
            $menuParams->loadString($menu->getParams());
        }
        $mergedParams = clone $menuParams;
        $mergedParams->merge($params);

        // Set params state
        $this->setState('params', $mergedParams);

        parent::populateState($ordering, $direction);
        ViewAccess::applyPublicationState($this);

        // List state information

        $ordering  = empty($ordering) ? $mergedParams->get('ordering', 'p.ordering') : $ordering;
        $direction = empty($direction) ? $mergedParams->get('direction', '1', 'uint') : $direction;
        $direction = ($direction == 1) ? 'DESC' : 'ASC';

        // Set ordering for query
        $this->setState('list.ordering', $ordering);

        $this->setState('list.direction', $direction);

        // Set limit & start for query
        $this->setState('list.limit', $params->get('projects_limit', 10));
        $input = $app->getInput();
        $this->setState('list.start', $input->getUInt('start', $input->getUInt('limitstart')));

        // Project types
        $this->setState('download_type_filter', $mergedParams->get('download_type_filter', 'all'));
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
        $id .= ':' . $this->getState('category.id');
        $id .= ':' . serialize($this->getState('filter.published'));
        $id .= ':' . (int) $this->getState('list.show_noauth', false);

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
        $db          = $this->getDatabase();
        $showTeasers = $this->getState('list.show_noauth', false);
        $projects    = '#__swjprojects_projects';
        $query       = $db->createQuery()->from($db->quoteName($projects, 'p'));

        // Join over the categories
        $query->leftJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = p.catid');

        // Keep full project data and related records out of the teaser rows.
        $details = 'p';
        if ($showTeasers) {
            $details = 'details';
            $query->leftJoin(
                $db->quoteName($projects, $details) . ' ON details.id = p.id AND '
                . ViewAccess::condition($db, $query, 'p.access')
            )
                ->select($db->quoteName(
                    ['p.id', 'p.alias', 'p.catid', 'c.alias'],
                    ['teaser_id', 'teaser_alias', 'teaser_catid', 'teaser_category_alias']
                ))
                ->select('CASE WHEN details.id IS NULL THEN 1 ELSE 0 END AS is_teaser')
                ->where('(details.id IS NOT NULL OR (p.show_noauth = 1 AND p.state = 1 AND '
                    . ViewAccess::publishedCategoryCondition($db, 'c') . '))');
        } else {
            ViewAccess::restrict($db, $query, ['p.access']);
        }
        $query->select($details . '.*');

        // Join over current translates
        $current = $this->translates['current'];
        $query->select(['t_p.title', 't_p.introtext'])
              ->leftJoin(
                  $db->quoteName('#__swjprojects_translate_projects', 't_p')
                  . ' ON t_p.id = p.id AND ' . $db->quoteName('t_p.language') . ' = ' . $db->quote($current)
              );
        foreach (['language', 'fulltext', 'gallery', 'payment', 'metadata'] as $field) {
            $column = $db->quoteName('t_p.' . $field);
            $query->select($showTeasers ? 'CASE WHEN details.id IS NOT NULL THEN ' . $column . ' END AS ' . $db->quoteName($field) : $column);
        }

        // Join over default translates
        $default = $this->translates['default'];
        if ($current != $default) {
            $query->select('td_p.title AS default_title')
                  ->select($showTeasers ? 'CASE WHEN details.id IS NOT NULL THEN td_p.payment END AS default_payment' : 'td_p.payment AS default_payment')
                  ->leftJoin(
                      $db->quoteName('#__swjprojects_translate_projects', 'td_p')
                      . ' ON td_p.id = p.id AND ' . $db->quoteName('td_p.language') . ' = ' . $db->quote($default)
                  );
        }

        // Join over versions for last version
        $subQuery = $db->createQuery();
        $version  = $subQuery->concatenate(['lv.major', 'lv.minor', 'lv.patch'], '.');
        $hotfix   = 'CASE WHEN lv.hotfix != 0 THEN ' . $subQuery->concatenate([$db->quote('.'), 'lv.hotfix'])
            . ' ELSE ' . $db->quote('') . ' END';
        $stage = 'CASE WHEN lv.tag != ' . $db->quote('dev') . ' AND lv.stage != 0 THEN '
            . $subQuery->concatenate([$db->quote(''), 'lv.stage']) . ' ELSE ' . $db->quote('') . ' END';
        $tag = 'CASE WHEN lv.tag != ' . $db->quote('stable') . ' THEN '
            . $subQuery->concatenate([$db->quote(' '), 'lv.tag', $stage]) . ' ELSE ' . $db->quote('') . ' END';
        $subQuery->select($subQuery->concatenate(['lv.id', $db->quote(':'), 'lv.alias', $db->quote('|'),
            $version, $hotfix, $tag, $db->quote('|'), 'lv.tag', $db->quote('|'), 'lv.stage']))
            ->from($db->quoteName('#__swjprojects_versions', 'lv'))
            ->where('lv.project_id = ' . $db->quoteName($details . '.id'))
            ->where($db->quoteName('lv.state') . ' = ' . $db->quote(1));
        VersionResolver::applyLatestVersionSelection($subQuery, $db, 'lv');
        $subQuery->setLimit(1);
        ViewAccess::restrict($db, $subQuery, ['lv.access'], false);
        $query->select('(' . $subQuery->__toString() . ') as last_version');

        // Count over versions for download counter
        $subQuerySumDownloads = $db->getQuery(true);
        $subQuerySumDownloads
            ->select('SUM(' . $db->quoteName('dc.downloads') . ')')
            ->from($db->quoteName('#__swjprojects_versions', 'dc'))
            ->where($db->quoteName('dc.project_id') . ' = ' . $db->quoteName($details . '.id'))
            ->where($db->quoteName('dc.state') . ' = ' . $db->quote('1'));
        ViewAccess::restrict($db, $subQuerySumDownloads, ['dc.access'], false);
        $query->select('(' . (string) $subQuerySumDownloads . ') AS ' . $db->quoteName('downloads'));

        // Check for documentation without multiplying the catalogue rows.
        $documentation = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__swjprojects_documentation', 'd'))
            ->where('d.project_id = ' . $db->quoteName($details . '.id'))
            ->where('d.state = 1');
        ViewAccess::restrict($db, $documentation, ['d.access'], false);
        $query->select('CASE WHEN EXISTS (' . $documentation . ') THEN 1 ELSE 0 END AS documentation');

        // Filter by published state
        ViewAccess::restrictCategory($db, $query, 'c');
        $published = $this->getState('filter.published');
        if (is_numeric($published)) {
            $query->where('p.state = ' . (int) $published)
                  ->where('c.state = ' . (int) $published);
        } elseif (is_array($published)) {
            $published = ArrayHelper::toInteger($published);
            $published = implode(',', $published);

            $query->where('p.state IN (' . $published . ')')
                  ->where('c.state IN (' . $published . ')');
        }

        $download_type = $this->getState('download_type_filter', 'all');
        if ($download_type !== 'all') {
            $query->where($db->quoteName('p.download_type') . ' = ' . $db->quote($download_type));
        }


        $query->where($db->quoteName('p.visible') . ' = ' . $db->quote(1));


        // Filter by category state
        $category = $this->getState('category.id');
        if (is_numeric($category) && $category > 1) {
            $categories = $db->createQuery()
                ->select($db->quoteName('sub.id'))
                ->from($db->quoteName('#__swjprojects_categories', 'sub'))
                ->innerJoin(
                    $db->quoteName('#__swjprojects_categories', 'selected'),
                    $db->quoteName('sub.id') . ' = ' . $db->quoteName('selected.id')
                    . ' OR (' . $db->quoteName('sub.lft') . ' > ' . $db->quoteName('selected.lft')
                    . ' AND ' . $db->quoteName('sub.rgt') . ' < ' . $db->quoteName('selected.rgt') . ')'
                )
                ->where($db->quoteName('selected.id') . ' = ' . (int) $category);
            ViewAccess::restrictCategory($db, $categories, 'sub', false);
            if ($showTeasers) {
                $categories->where('(details.id IS NOT NULL OR ' . ViewAccess::publishedCategoryCondition($db, 'sub') . ')');
            }

            $additional = $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__swjprojects_projects_categories', 'pc'))
                ->where($db->quoteName('pc.project_id') . ' = ' . $db->quoteName('p.id'))
                ->where($db->quoteName('pc.category_id') . ' IN (' . $categories . ')');

            $query->where('(' . $db->quoteName('c.id') . ' IN (' . $categories . ') OR EXISTS (' . $additional . '))');
        }

        // Add the list ordering clause
        $ordering  = $this->getState('list.ordering', 'p.ordering');
        $direction = $this->getState('list.direction', 'ASC');
        $query->order($db->escape($ordering) . ' ' . $db->escape($direction));
        if ($showTeasers) {
            $query->order($db->quoteName('p.id') . ' ASC');
        }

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
            $projects   = array_filter($items, static fn ($item) => empty($item->is_teaser));
            $categories = $projects ? $this->getCategories(
                implode(
                    ',',
                    array_merge(
                        ArrayHelper::getColumn($projects, 'catid'),
                        ArrayHelper::getColumn($projects, 'additional_categories')
                    )
                )
            ) : [];
            $login = null;
            foreach ($items as &$item) {
                if (!empty($item->is_teaser)) {
                    if ($login === null) {
                        $menu  = Factory::getApplication()->getMenu()->getActive();
                        $login = Route::_('index.php?option=com_users&view=login' . ($menu ? '&Itemid=' . $menu->id : ''), false);
                    }

                    $link = new Uri($login);
                    $link->setVar('return', base64_encode(RouteHelper::getProjectRoute(
                        $item->teaser_id . ':' . $item->teaser_alias,
                        $item->teaser_catid . ':' . $item->teaser_category_alias
                    )));
                    $item = (object) [
                        'is_teaser' => true,
                        'title'     => $item->title ?: ($item->default_title ?? ''),
                        'introtext' => $item->introtext,
                        'link'      => $link->toString(),
                    ];
                    continue;
                }

                // Set default translates data
                if ($this->translates['current'] != $this->translates['default']) {
                    $item->title = (empty($item->title)) ? $item->default_title : $item->title;
                }

                // Set title
                $item->title = (empty($item->title)) ? $item->element : $item->title;

                // Set categories
                $item->category = (!empty($categories[$item->catid])) ? $categories[$item->catid] : false;
                if (!empty($item->additional_categories)) {
                    $item->categories = [$item->catid => $item->category];
                    foreach (explode(',', $item->additional_categories) as $catid) {
                        if (!empty($categories[$catid])) {
                            $item->categories[$catid] = $categories[$catid];
                        }
                    }

                    $item->categories = ArrayHelper::sortObjects($item->categories, 'lft');
                }

                // Set introtext
                $item->introtext = nl2br($item->introtext ?? '');

                // Set payment
                $item->payment = new Registry($item->payment);
                if ($item->download_type === 'paid' && $this->translates['current'] != $this->translates['default']) {
                    $item->default_payment = new Registry($item->default_payment);
                    if (!$item->payment->get('link')) {
                        $item->payment->set('link', $item->default_payment->get('link'));
                    }
                    if (!$item->payment->get('price')) {
                        $item->payment->set('price', $item->default_payment->get('price'));
                    }
                }

                // Set joomla
                $item->joomla = new Registry($item->joomla);
                if (!$item->joomla->get('type')) {
                    $item->joomla = false;
                }

                // Set urls
                $item->urls = ProjectLinksHelper::normalizeLinks($item->urls);

                // Set images
                $item->images = new Registry();
                $item->images->set(
                    'icon',
                    ImagesHelper::getImage('projects', $item->id, 'icon', $item->language)
                );
                $item->images->set(
                    'cover',
                    ImagesHelper::getImage('projects', $item->id, 'cover', $item->language)
                );

                // Set link
                $downloadKey         = $item->download_type === 'paid' ? KeysHelper::getUserProjectKey(
                    (int) $item->id
                ) : null;
                $item->can_download  = $downloadKey !== null;
                $item->slug          = $item->id . ':' . $item->alias;
                $item->cslug         = ($item->category) ? $item->category->slug : $item->catid;
                $item->link          = Route::_(RouteHelper::getProjectRoute($item->slug, $item->cslug));
                $item->versions      = Route::_(RouteHelper::getVersionsRoute($item->slug, $item->cslug));
                $item->download      = Route::_(
                    RouteHelper::getDownloadRoute(null, null, $item->element, $downloadKey)
                );
                $item->documentation = (!$item->documentation) ? false :
                    Route::_(RouteHelper::getDocumentationRoute($item->slug, $item->cslug));
                foreach ($item->urls as $link) {
                    if ($link['type'] === 'documentation') {
                        $item->documentation = false;
                        break;
                    }
                }

                // Set version
                $item->version = false;
                if (!empty($item->last_version)) {
                    $item->version                                                                                  = new \stdClass();
                    [$item->version->slug, $item->version->version, $item->version->tag_key, $item->version->stage] = array_pad(
                        explode('|', $item->last_version, 4),
                        4,
                        ''
                    );
                    [$item->version->id, $item->version->alias] = explode(':', $item->version->slug, 2);
                    $item->version->link                        = Route::_(
                        RouteHelper::getVersionRoute(
                            $item->version->slug,
                            $item->slug,
                            $item->cslug
                        )
                    );
                }
            }
        }

        return $items;
    }

    /**
     * Method to get category data.
     *
     * @param   integer  $pk  The id of the category.
     *
     * @throws  \Exception
     *
     * @return  object|boolean|\Exception  Category object on success, false or \Exception on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : (int) $this->getState('category.id');

        if ($this->_item === null) {
            $this->_item = [];
        }

        if (!isset($this->_item[$pk])) {
            try {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                            ->select(['c.*'])
                            ->from($db->quoteName('#__swjprojects_categories', 'c'))
                            ->where('c.id = ' . (int) $pk);

                // Join over current translates
                $current = $this->translates['current'];
                $query->select(['t_c.*', 'c.id as id'])
                      ->leftJoin(
                          $db->quoteName('#__swjprojects_translate_categories', 't_c')
                          . '  ON t_c.id = c.id AND ' . $db->quoteName('t_c.language') . ' = ' . $db->quote($current)
                      );

                // Join over default translates
                $default = $this->translates['default'];
                if ($current != $default) {
                    $query->select(['td_c.title as default_title'])
                          ->leftJoin(
                              $db->quoteName('#__swjprojects_translate_categories', 'td_c')
                              . ' ON td_c.id = c.id AND ' . $db->quoteName('td_c.language') . ' = ' . $db->quote(
                                  $default
                              )
                          );
                }

                // Filter by published state
                ViewAccess::restrictCategory($db, $query, 'c');
                $published = $this->getState('filter.published');
                if (is_numeric($published)) {
                    $query->where('c.state = ' . (int) $published);
                } elseif (is_array($published)) {
                    $published = ArrayHelper::toInteger($published);
                    $published = implode(',', $published);

                    $query->where('c.state IN (' . $published . ')');
                }

                $data = $db->setQuery($query)->loadObject();

                if (empty($data)) {
                    throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_CATEGORY_NOT_FOUND'), 404);
                }

                // Set default translates data
                if ($this->translates['current'] != $this->translates['default']) {
                    $data->title = (empty($data->title)) ? $data->default_title : $data->title;
                }

                // Set title
                $data->title = (empty($data->title)) ? $data->alias : $data->title;

                // Set description
                $data->description = (!empty($data->description) ? nl2br($data->description) : '');

                // Set link
                $data->slug = $data->id . ':' . $data->alias;
                $data->link = Route::_(RouteHelper::getProjectsRoute($data->slug));

                // Set params
                $params       = new Registry($data->params);
                $data->params = clone $this->getState('params');
                $data->params->merge($params);

                // Set metadata
                $data->metadata = new Registry($data->metadata);
                $data->metadata->set(
                    'image',
                    ImagesHelper::getImage('categories', $data->id, 'meta', $data->language)
                );

                $this->_item[$pk] = $data;
            } catch (\Exception $e) {
                if ($e->getCode() == 404) {
                    throw new ResourceNotFound(Text::_($e->getMessage()), 404);
                } else {
                    $this->setError($e);
                    $this->_item[$pk] = false;
                }
            }
        }

        return $this->_item[$pk];
    }

    /**
     * Method to get category parent data.
     *
     * @param   integer  $pk  The id of the category.
     *
     * @throws  \Exception
     *
     * @return  object|boolean|\Exception  Category object on success, false or \Exception on failure.
     *
     * @since  1.0.0
     */
    public function getCategoryParent($pk = null)
    {
        if (empty($pk)) {
            return false;
        }

        if ($this->_categoryParent === null) {
            $this->_categoryParent = [];
        }

        if (!isset($this->_categoryParent[$pk])) {
            try {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                            ->select(['c.id', 'c.alias'])
                            ->from($db->quoteName('#__swjprojects_categories', 'child'))
                            ->innerJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = child.parent_id')
                            ->where('child.id = ' . (int) $pk);

                // Join over current translates
                $current = $this->translates['current'];
                $query->select(['t_c.title as title'])
                      ->leftJoin(
                          $db->quoteName('#__swjprojects_translate_categories', 't_c')
                          . '  ON t_c.id = c.id AND ' . $db->quoteName('t_c.language') . ' = ' . $db->quote($current)
                      );

                // Join over default translates
                $default = $this->translates['default'];
                if ($current != $default) {
                    $query->select(['td_c.title as default_title'])
                          ->leftJoin(
                              $db->quoteName('#__swjprojects_translate_categories', 'td_c')
                              . ' ON td_c.id = c.id AND ' . $db->quoteName('td_c.language') . ' = ' . $db->quote(
                                  $default
                              )
                          );
                }

                // Filter by published state
                ViewAccess::restrictCategory($db, $query, 'child');
                $published = $this->getState('filter.published');
                if (is_numeric($published)) {
                    $query->where('c.state = ' . (int) $published)
                          ->where('child.state = ' . (int) $published);
                } elseif (is_array($published)) {
                    $published = ArrayHelper::toInteger($published);
                    $published = implode(',', $published);

                    $query->where('c.state IN (' . $published . ')')
                          ->where('child.state IN (' . $published . ')');
                }

                $data = $db->setQuery($query)->loadObject();

                if (empty($data)) {
                    throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_CATEGORY_NOT_FOUND'), 404);
                }

                // Set default translates data
                if ($this->translates['current'] != $this->translates['default']) {
                    $data->title = (empty($data->title)) ? $data->default_title : $data->title;
                }

                // Set link
                $data->link = Route::_(RouteHelper::getProjectsRoute($data->id . ':' . $data->alias));

                // Set title
                $data->title = (!empty($data->title)) ? $data->title : $data->alias;

                $this->_categoryParent[$pk] = $data;
            } catch (\Exception $e) {
                if ($e->getCode() == 404) {
                    throw new ResourceNotFound(Text::_($e->getMessage()), 404);
                } else {
                    $this->setError($e);
                    $this->_categoryParent[$pk] = false;
                }
            }
        }

        return $this->_categoryParent[$pk];
    }

    /**
     * Method to get Categories.
     *
     * @param   string|array  $pks  The id of the categories.
     *
     * @return  object[] Direction array.
     *
     * @since  1.5.0
     */
    public function getCategories($pks = null)
    {
        if ($this->_categories === null) {
            $this->_categories = [];
        }

        // Prepare ids
        $categories = [];
        if (!is_array($pks)) {
            $pks = array_unique(ArrayHelper::toInteger(explode(',', $pks)));
        }
        if (empty($pks)) {
            return $categories;
        }

        // Check loaded categories
        $get = [];
        foreach ($pks as $pk) {
            if (isset($this->_categories[$pk])) {
                $categories[$pk] = $this->_categories[$pk];
            } else {
                $get[] = $pk;
            }
        }

        // Get categories
        if (!empty($get)) {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                        ->select(['c.id', 'c.alias', 'c.lft'])
                        ->from($db->quoteName('#__swjprojects_categories', 'c'))
                        ->where('c.id  IN (' . implode(',', $get) . ')');

            // Join over current translates
            $current = $this->translates['current'];
            $query->select(['t_c.title'])
                  ->leftJoin(
                      $db->quoteName('#__swjprojects_translate_categories', 't_c')
                      . '  ON t_c.id = c.id AND ' . $db->quoteName('t_c.language') . ' = ' . $db->quote($current)
                  );

            // Join over default translates
            $default = $this->translates['default'];
            if ($current != $default) {
                $query->select(['td_c.title as default_title'])
                      ->leftJoin(
                          $db->quoteName('#__swjprojects_translate_categories', 'td_c')
                          . ' ON td_c.id = c.id AND ' . $db->quoteName('td_c.language') . ' = ' . $db->quote($default)
                      );
            }

            // Filter by published state
            ViewAccess::restrictCategory($db, $query, 'c');
            $published = $this->getState('filter.published');
            if (is_numeric($published)) {
                $query->where('c.state = ' . (int) $published);
            } elseif (is_array($published)) {
                $published = ArrayHelper::toInteger($published);
                $published = implode(',', $published);

                $query->where('c.state IN (' . $published . ')');
            }

            if ($rows = $db->setQuery($query)->loadObjectList()) {
                foreach ($rows as $row) {
                    // Set default translates data
                    if ($this->translates['current'] != $this->translates['default']) {
                        $row->title = (empty($row->title)) ? $row->default_title : $row->title;
                    }

                    // Set title
                    $row->title = (empty($row->title)) ? $row->alias : $row->title;

                    $row->slug = $row->id . ':' . $row->alias;
                    $row->link = Route::_(RouteHelper::getProjectsRoute($row->slug));

                    $this->_categories[$row->id] = $row;
                    $categories[$row->id]        = $row;
                }
            }
        }

        return $categories;
    }
}
