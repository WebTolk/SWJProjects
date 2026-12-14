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

namespace Joomla\Plugin\Finder\Swjprojects\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder as FinderEvent;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Component\SWJProjects\Site\Helper\ImagesHelper;
use Joomla\Component\SWJProjects\Site\Helper\RouteHelper;
use Joomla\Component\SWJProjects\Site\Service\ViewAccess;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseQuery;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

use function array_merge;
use function defined;

// phpcs:disable PSR1.Files.SideEffects
defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Smart Search adapter for com_swjprojects.
 *
 * @since  2.5
 */
final class Swjprojects extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The plugin identifier.
     *
     * @var    string
     * @since  2.5
     */
    protected $context = 'Swjprojects';

    /**
     * The extension name.
     *
     * @var    string
     * @since  2.5
     */
    protected $extension = 'com_swjprojects';

    /**
     * The sublayout to use when rendering the results.
     *
     * @var    string
     * @since  2.5
     */
    protected $layout = 'project';

    /**
     * The type of content that the adapter indexes.
     *
     * @var    string
     * @since  2.5
     */
    protected $type_title = 'Project';

    /**
     * The table name.
     *
     * @var    string
     * @since  2.5
     */
    protected $table = '#__swjprojects_projects';

    /**
     * Load the language file on instantiation.
     *
     * @var    boolean
     * @since  3.1
     */
    protected $autoloadLanguage = true;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   5.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return array_merge([
            'onFinderCategoryChangeState' => 'onFinderCategoryChangeState',
            'onFinderChangeState'         => 'onFinderChangeState',
            'onFinderAfterDelete'         => 'onFinderAfterDelete',
            'onFinderBeforeSave'          => 'onFinderBeforeSave',
            'onFinderAfterSave'           => 'onFinderAfterSave',
        ], parent::getSubscribedEvents());
    }

    /**
     * Method to update the item link information when the item category is
     * changed. This is fired when the item category is published or unpublished
     * from the list view.
     *
     * @param   FinderEvent\AfterCategoryChangeStateEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     */
    public function onFinderCategoryChangeState(FinderEvent\AfterCategoryChangeStateEvent $event)
    {
        $context = 'com_swjprojects.category';
        if ($event->getExtension() !== 'com_swjprojects') {
            return;
        }

        foreach ($event->getPks() as $id) {
            $this->refreshIndex($context, (int) $id);
        }
    }

    /**
     * Method to remove the link information for items that have been deleted.
     *
     * @param   FinderEvent\AfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @throws  \Exception on database error.
     * @since   2.5
     */
    public function onFinderAfterDelete(FinderEvent\AfterDeleteEvent $event): void
    {
        if ($event->getContext() !== 'com_swjprojects.project') {
            return;
        }

        $this->remove((int) $event->getItem()->id);
    }

    /**
     * Remove the Finder link and every URL indexed for its translations.
     */
    protected function remove($id, $removeTaxonomies = true)
    {
        $url           = $this->getUrl((int) $id, $this->extension, $this->layout);
        $db            = $this->getDatabase();
        $translatedUrl = $db->escape($url, true) . '&lang=%';
        $query         = $db->createQuery()->select($db->quoteName('link_id'))
            ->from($db->quoteName('#__finder_links'))
            ->where([$db->quoteName('url') . ' = :url', $db->quoteName('url') . ' LIKE :translated'], 'OR')
            ->bind(':url', $url)->bind(':translated', $translatedUrl);

        foreach ($db->setQuery($query)->loadColumn() as $linkId) {
            $this->indexer->remove((int) $linkId, $removeTaxonomies);
        }

        return true;
    }

    /**
     * Smart Search after save content method.
     * Reindexes the link information for an project that has been saved.
     * It also makes adjustments if the access level of an item or the
     * category to which it belongs has changed.
     *
     * @param   FinderEvent\AfterSaveEvent  $event  The event instance.
     *
     * @return  void
     *
     * @throws  \Exception on database error.
     * @since   2.5
     */
    public function onFinderAfterSave(FinderEvent\AfterSaveEvent $event): void
    {
        $context = $event->getContext();
        $id      = (int) ($event->getItem()->id ?? 0);

        if ($id < 1 || !in_array($context, ['com_swjprojects.project.translations', 'com_swjprojects.category'], true)) {
            return;
        }

        $this->refreshIndex(str_replace('.translations', '', $context), $id);
    }

    private function refreshIndex(string $context, int $id): void
    {
        $ids = [$id];
        if ($context !== 'com_swjprojects.project') {
            $db    = $this->getDatabase();
            $query = $db->createQuery()->select($db->quoteName('p.id'))
                ->from($db->quoteName('#__swjprojects_projects', 'p'));
            $filter = 'p.id';
            if ($context === 'com_swjprojects.category') {
                $query->innerJoin($db->quoteName('#__swjprojects_categories', 'c'), 'c.id = p.catid')
                    ->innerJoin($db->quoteName('#__swjprojects_categories', 'ancestor'), 'ancestor.lft <= c.lft AND ancestor.rgt >= c.rgt');
                $filter = 'ancestor.id';
            }
            $query->where($db->quoteName($filter) . ' = :itemId')->bind(':itemId', $id, \Joomla\Database\ParameterType::INTEGER);
            $ids = $db->setQuery($query)->loadColumn();
        }

        foreach ($ids as $itemId) {
            $this->remove((int) $itemId, false);
            $this->reindex((int) $itemId);
        }
    }

    /**
     * Smart Search before content save method.
     * This event is fired before the data is actually saved.
     *
     * @param   FinderEvent\BeforeSaveEvent  $event  The event instance.
     *
     * @return  boolean  True on success.
     *
     * @throws  \Exception on database error.
     * @since   2.5
     */
    public function onFinderBeforeSave(FinderEvent\BeforeSaveEvent $event)
    {
        //      $context = $event->getContext();
        //      $row     = $event->getItem();
        //      $isNew   = $event->getIsNew();
        //
        //      // We only want to handle projects here.
        //      if ($context === 'com_swjprojects.project' || $context === 'com_swjprojects.form')
        //      {
        //          // Query the database for the old access level if the item isn't new.
        //          if (!$isNew)
        //          {
        //              $this->checkItemAccess($row);
        //          }
        //      }
        //
        //      // Check for access levels from the category.
        //      if ($context === 'com_categories.category')
        //      {
        //          // Query the database for the old access level if the item isn't new.
        //          if (!$isNew)
        //          {
        //              $this->checkCategoryAccess($row);
        //          }
        //      }
        //
        //      return true;
    }

    /**
     * Method to update the link information for items that have been changed
     * from outside the edit screen. This is fired when the item is published,
     * unpublished, archived, or unarchived from the list view.
     *
     * @param   FinderEvent\AfterChangeStateEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     */
    public function onFinderChangeState(FinderEvent\AfterChangeStateEvent $event)
    {
        $context = $event->getContext();
        if (!in_array($context, ['com_swjprojects.project', 'com_swjprojects.category'], true)) {
            return;
        }

        foreach ($event->getPks() as $id) {
            $this->refreshIndex($context, (int) $id);
        }
    }

    /**
     * Method to setup the indexer to be run.
     *
     * @return  boolean  True on success.
     *
     * @since   2.5
     */
    protected function setup()
    {
        return true;
    }

    /**
     * Method to index an item. The item must be a Result object.
     *
     * @param   Result  $item  The item to index as a Result object.
     *
     * @return  void
     *
     * @throws  \Exception on database error.
     * @since   2.5
     */
    protected function index(Result $item)
    {
        /**
         * Таксономии: разобраться с категориями. Добавить extension_type - плагин, модуль, компонент и т.д.
         */
        // Check if the extension is enabled.
        if (ComponentHelper::isEnabled($this->extension) === false) {
            return;
        }

        // Initialise the item parameters.
        $registry     = new Registry($item->params);
        $item->params = clone ComponentHelper::getParams('com_swjprojects', true);
        $item->params->merge($registry);
        $item->context = 'com_swjprojects.project';
        $lang_codes    = LanguageHelper::getLanguages('lang_code');

        $translates = $this->getTranslateProjects($item->id, $item->catid);

        // Translate the state. projects should only be published if the category is published.
        $item->state = $this->translateState($item->state, $item->cat_state);
        if ((int) $item->visible !== 1) {
            $item->state = 0;
        }

        // Get taxonomies to display
        $taxonomies = $this->params->get('taxonomies', ['type', 'category', 'language']);

        // Add the type taxonomy data.
        if (\in_array('type', $taxonomies)) {
            $item->addTaxonomy('Type', 'Project');
        }

        $levels = ViewAccess::finderRestrictions(
            (int) $item->item_access,
            (int) $item->first_category_access,
            (int) $item->last_category_access
        );
        $item->access = $levels[0] ?? ViewAccess::PUBLIC_LEVEL;
        if (count($levels) > 1) {
            // Finder stores one access level. A link requiring both levels must not leak.
            $item->state = 0;
        }
        foreach ($translates as $translate) {
            $item->language = $translate->language;
            $item->title    = $translate->title;
            // Trigger the onContentPrepare event.
            $item->summary = Helper::prepareContent($translate->introtext, $item->params, $item);
            $item->body    = Helper::prepareContent($translate->fulltext, $item->params, $item);

            $metadata       = new Registry($translate->metadata);
            $item->metakey  = $metadata->get('keywords', '');
            $item->metadesc = $metadata->get('description', $translate->introtext);
            // Add the metadata processing instructions.
            $item->addInstruction(Indexer::META_CONTEXT, 'metakey');
            $item->addInstruction(Indexer::META_CONTEXT, 'metadesc');

            $lang = '';

            if (Multilanguage::isEnabled()) {
                foreach ($lang_codes as $lang_code) {
                    if ($translate->language == $lang_code->lang_code) {
                        $lang = $lang_code->sef;
                    }
                }
            }
            // Create a URL as identifier to recognise items again.
            $item->url = $this->getUrl($item->id, $this->extension, $this->layout, $lang);

            // Build the necessary route and path information.
            $item->route = RouteHelper::getProjectRoute($item->id, $item->catid);

            // Get the menu title if it exists.
            $title = $this->getItemMenuTitle($item->route);

            // Adjust the title if necessary.
            if (!empty($title) && $this->params->get('use_menu_title', true)) {
                $item->title = $title;
            }

            // Add the category taxonomy data.
            if (count($levels) < 2 && \in_array('category', $taxonomies)) {
                $item->addTaxonomy('Category', $translate->category ?? '', 1, (int) ($item->first_category_access ?: ViewAccess::PUBLIC_LEVEL), $item->language);
            }

            // Add the language taxonomy data.
            if (\in_array('language', $taxonomies)) {
                $item->addTaxonomy('Language', $item->language, 1, 1, $item->language);
            }


            $item->metadata = new Registry($item->metadata);

            $icon = ImagesHelper::getImage('projects', $item->id, 'icon', $item->language);

            // Add the image.
            if (!empty($icon)) {
                $item->imageUrl = $icon;
                $item->imageAlt = $item->title;
            }

            // Add the meta author.
            //        $item->metaauthor = $item->metadata->get('author');


            // Get content extras.
            //        Helper::getContentExtras($item);
            //        Helper::addCustomFields($item, 'com_swjprojects.project');

            // Index the item.
            $this->indexer->index($item);
        }
    }

    /**
     * Get the project translates by project id
     *
     * @param   int  $project_id
     *
     * @return mixed
     *
     * @since 2.1.0
     */
    private function getTranslateProjects(int $project_id, int $cat_id)
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName([
                't_p.title',
                't_p.introtext',
                't_p.fulltext',
                't_p.language',
                't_p.metadata',
            ]))
            ->select($db->quoteName('t_c.title', 'category'))
            ->from($db->quoteName('#__swjprojects_translate_projects', 't_p'))
            ->where($db->quoteName('t_p.id') . ' = ' . $db->quote($project_id))
            ->leftJoin(
                $db->quoteName('#__swjprojects_translate_categories', 't_c'),
                $db->quoteName('t_c.id') . ' = ' . $db->quote($cat_id) . ' AND ' . $db->quoteName('t_p.language') . ' = ' . $db->quoteName('t_c.language')
            );


        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * @param   int     $id
     * @param   string  $extension
     * @param   string  $view
     * @param   string  $lang  Language SEF code like `ru`, `en` etc
     *
     * @return string
     *
     * @since 2.1.0
     */
    public function getUrl($id, $extension, $view, $lang = '')
    {

        $url = 'index.php?option=' . $extension . '&view=' . $view . '&id=' . $id;

        if (!empty($lang)) {
            $url .= '&lang=' . $lang;
        }

        return $url;
    }

    /**
     * Method to get the SQL query used to retrieve the list of content items.
     *
     * @param   mixed  $query  A DatabaseQuery object or null.
     *
     * @return  DatabaseQuery  A database object.
     *
     * @since   2.5
     */
    protected function getListQuery($query = null)
    {
        $db = $this->getDatabase();

        // Check if we can use the supplied SQL query.
        $query = $query instanceof DatabaseQuery ? $query : $db->getQuery(true)
            ->select($db->quoteName([
                'a.id',
                'a.element',
                'a.alias',
                'a.joomla',
                'a.state',
                'a.catid',
                'a.additional_categories',
                'a.visible',
                'a.params',
            ]))
            ->select($db->quoteName('c.state', 'cat_state'))
            ->select($db->quoteName('a.access', 'item_access'))
            ->from($db->quoteName('#__swjprojects_projects', 'a'))
            ->innerJoin($db->quoteName('#__swjprojects_categories', 'c'), 'a.catid = c.id');

        ViewAccess::selectCategoryLevels($db, $query);

        return $query;
    }
}
