<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Traits;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\Exception\CacheExceptionInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;

/**
 * The administrator and site can use different cache directories.
 */
trait CleanSiteCacheTrait
{
    protected function cleanCache($group = null)
    {
        parent::cleanCache($group);

        try {
            $cache = $this->getCacheControllerFactory()->createCacheController('output', [
                'cachebase'    => Factory::getApplication()->get('cache_path') ?: JPATH_SITE . '/cache',
                'defaultgroup' => $group ?: 'com_swjprojects',
            ]);
            foreach ([$group ?: 'com_swjprojects', 'page', 'com_finder', 'mod_swjprojects_categories', 'mod_swjprojects_projects', 'mod_swjprojects_versions'] as $cacheGroup) {
                $cache->clean($cacheGroup);
            }
        } catch (CacheExceptionInterface $e) {
            Log::add($e->getMessage(), Log::WARNING, 'com_swjprojects');
        }
    }
}
