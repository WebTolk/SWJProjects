<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         2.7.1
 */

namespace Joomla\Component\SWJProjects\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Resolves the public latest version policy for project cards and direct project downloads.
 *
 * @since  2.7.1
 */
final class VersionResolver
{
    public const PARAM_ALLOW_UNSTABLE_LATEST_DOWNLOADS = 'allow_unstable_latest_downloads';

    /** A public release takes precedence even if a newer one requires login. */
    public static function shouldPromptGuestLogin(string $downloadType, bool $hasAccessibleRelease, bool $hasRestrictedRelease): bool
    {
        return $downloadType === 'free' && !$hasAccessibleRelease && $hasRestrictedRelease;
    }

    /** Select only the accessible release, using the same policy as project downloads. */
    public static function selectLatestVersion(DatabaseInterface $db, QueryInterface $query, string $projectAlias = 'p'): void
    {
        $subQuery = $db->getQuery(true);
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
            ->where('lv.project_id = ' . $db->quoteName($projectAlias . '.id'))
            ->where('lv.state = 1');
        self::applyLatestVersionSelection($subQuery, $db, 'lv');
        $subQuery->setLimit(1);
        ViewAccess::restrict($db, $subQuery, ['lv.access'], false);
        $query->select('(' . $subQuery->__toString() . ') as last_version');

        self::selectRestrictedRelease($db, $query, $projectAlias);
    }

    /** Guests need only an existence flag, never metadata from an inaccessible release. */
    public static function selectRestrictedRelease(DatabaseInterface $db, QueryInterface $query, string $projectAlias = 'p'): void
    {
        if (!Factory::getApplication()->getIdentity()->guest) {
            return;
        }

        $restricted = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__swjprojects_versions', 'rv'))
            ->where('rv.project_id = ' . $db->quoteName($projectAlias . '.id'))
            ->where('rv.state = 1');
        self::applyLatestVersionFilter($restricted, $db, 'rv');
        $restricted->where('NOT ' . ViewAccess::condition($db, $restricted, 'rv.access', false));
        $query->select('EXISTS (' . $restricted . ') AS has_restricted_release');
    }

    /**
     * Check whether public project latest version links may target unstable versions.
     *
     * @return  boolean
     *
     * @since  2.7.1
     */
    public static function allowUnstableLatestDownloads(): bool
    {
        return (bool) ComponentHelper::getParams('com_swjprojects')->get(
            self::PARAM_ALLOW_UNSTABLE_LATEST_DOWNLOADS,
            0
        );
    }

    /**
     * Apply the public latest-version filter.
     *
     * @param   object        $query            Database query.
     * @param   object        $db               Database driver.
     * @param   string        $versionAlias     Version table alias.
     * @param   boolean|null  $includeUnstable  Include unstable versions; null reads component params.
     *
     * @return  object
     *
     * @since  2.7.1
     */
    public static function applyLatestVersionFilter($query, $db, string $versionAlias = 'v', ?bool $includeUnstable = null)
    {
        $includeUnstable = $includeUnstable ?? self::allowUnstableLatestDownloads();

        if (!$includeUnstable) {
            $query->where($db->quoteName($versionAlias . '.tag') . ' = ' . $db->quote('stable'));
        }

        return $query;
    }

    /**
     * Apply the public latest-version ordering.
     *
     * @param   object        $query            Database query.
     * @param   object        $db               Database driver.
     * @param   string        $versionAlias     Version table alias.
     * @param   boolean|null  $includeUnstable  Include unstable versions; null reads component params.
     *
     * @return  object
     *
     * @since  2.7.1
     */
    public static function applyLatestVersionOrdering($query, $db, string $versionAlias = 'v', ?bool $includeUnstable = null)
    {
        $includeUnstable = $includeUnstable ?? self::allowUnstableLatestDownloads();

        $query->order($db->escape($versionAlias . '.major') . ' ' . $db->escape('desc'))
            ->order($db->escape($versionAlias . '.minor') . ' ' . $db->escape('desc'))
            ->order($db->escape($versionAlias . '.patch') . ' ' . $db->escape('desc'))
            ->order($db->escape($versionAlias . '.hotfix') . ' ' . $db->escape('desc'));

        if ($includeUnstable) {
            $query->order($db->escape($versionAlias . '.stability') . ' ' . $db->escape('desc'))
                ->order($db->escape($versionAlias . '.stage') . ' ' . $db->escape('desc'));
        }

        return $query;
    }

    /**
     * Apply the full public latest-version policy to a query.
     *
     * @param   object        $query            Database query.
     * @param   object        $db               Database driver.
     * @param   string        $versionAlias     Version table alias.
     * @param   boolean|null  $includeUnstable  Include unstable versions; null reads component params.
     *
     * @return  object
     *
     * @since  2.7.1
     */
    public static function applyLatestVersionSelection($query, $db, string $versionAlias = 'v', ?bool $includeUnstable = null)
    {
        self::applyLatestVersionFilter($query, $db, $versionAlias, $includeUnstable);

        return self::applyLatestVersionOrdering($query, $db, $versionAlias, $includeUnstable);
    }
}
