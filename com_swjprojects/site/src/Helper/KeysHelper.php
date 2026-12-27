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

namespace Joomla\Component\SWJProjects\Site\Helper;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

use function defined;
use function md5;
use function strlen;

defined('_JEXEC') or die;

class KeysHelper
{
    /**
     * Key checks results.
     *
     * @var  array
     *
     * @since  1.3.0
     */
    protected static $checkResults = [];

    /**
     * User project key lookup results.
     *
     * @var  array
     *
     * @since  2.7.1
     */
    protected static $userProjectKeys = [];

    /**
     * Method to check key.
     *
     * @param   int     $project_id  The id of the project.
     * @param   string  $key         The key value.
     *
     * @return bool|int Database ID, true for the master key, or a falsy value on failure.
     *
     * @since  1.3.0
     */
    public static function checkKey(?int $project_id = null, ?string $key = null)
    {
        if (empty($key)) {
            return false;
        }

        $hash = md5(($project_id ?: -1) . ':' . $key);
        if (!isset(self::$checkResults[$hash])) {
            $length = strlen($key);
            if ($length < 8) {
                // Check min length
                $result = false;
            } elseif ($length === 128) {    // Check master key
                $masterKey = ComponentHelper::getParams('com_swjprojects')->get('key_master');

                $result = ($key === $masterKey);
            } else {
                // Check database
                $db = Factory::getContainer()->get(DatabaseInterface::class);

                $query = $db->createQuery()
                    ->select('k.id')
                    ->from($db->quoteName('#__swjprojects_keys', 'k'))
                    ->where($db->quoteName('k.key') . ' = :downloadKey')
                    ->bind(':downloadKey', $key)
                    ->order('k.id ASC')
                    ->setLimit(1);
                self::restrictActiveKeys($db, $query, $project_id);
                $result = (int) $db->setQuery($query)->loadResult();
            }

            self::$checkResults[$hash] = $result;
        }

        return self::$checkResults[$hash];
    }

    /**
     * Get the current user's valid download key for a paid project.
     *
     * @param   int|null  $project_id  The id of the project.
     *
     * @return  string|null  Key on success, null on failure.
     *
     * @since  2.7.1
     */
    public static function getUserProjectKey(?int $project_id = null): ?string
    {
        $user = Factory::getApplication()->getIdentity();

        if (empty($project_id) || empty($user->id)) {
            return null;
        }

        $projectId = (int) $project_id;
        $userId    = (int) $user->id;
        $cacheKey  = $userId . ':' . $projectId;

        if (!isset(self::$userProjectKeys[$cacheKey])) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            $query = $db->createQuery()
                ->select($db->quoteName('key'))
                ->from($db->quoteName('#__swjprojects_keys', 'k'))
                ->where($db->quoteName('user') . ' = ' . $userId)
                ->where('CHAR_LENGTH(' . $db->quoteName('key') . ') >= 8')
                ->order('CASE WHEN FIND_IN_SET(' . $projectId . ', ' . $db->quoteName('projects') . ') THEN 0 ELSE 1 END ASC')
                ->order($db->quoteName('limit') . ' ASC')
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit(1);

            self::restrictActiveKeys($db, $query, $projectId);
            $key = (string) $db->setQuery($query)->loadResult();

            self::$userProjectKeys[$cacheKey] = $key !== '' ? $key : null;
        }

        return self::$userProjectKeys[$cacheKey];
    }

    /** Apply the same licence rules to lookups and to the atomic download update (alias k). */
    public static function restrictActiveKeys(DatabaseInterface $db, QueryInterface $query, ?int $projectId): void
    {
        $projects = 'FIND_IN_SET(-1, k.projects)';
        if ($projectId) {
            $projects .= ' OR FIND_IN_SET(' . $projectId . ', k.projects)';
        }

        $limit = $db->quoteName('k.limit');
        $now   = Factory::getDate()->toSql();
        $query->where('(' . $projects . ')')
            ->where('k.state = 1')
            ->where('(' . $limit . ' = 0 OR (' . $limit . ' = 1 AND k.limit_count > 0))')
            ->where('(k.date_start IS NULL OR k.date_start <= :keyStartNow)')
            ->where('(k.date_end IS NULL OR k.date_end >= :keyEndNow)')
            ->bind(':keyStartNow', $now)
            ->bind(':keyEndNow', $now);
    }
}
