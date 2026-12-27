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
use Joomla\Component\SWJProjects\Administrator\Helper\VersionHelper;
use Joomla\Component\SWJProjects\Administrator\Service\VersionArchive;
use Joomla\Database\DatabaseDriver;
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

    /** Rows are already ordered and access-filtered by the caller. */
    private static function candidates(DatabaseInterface $db, QueryInterface $query): iterable
    {
        $db->setQuery($query);

        // DatabaseInterface does not require the driver's lazy iterator.
        return $db instanceof DatabaseDriver ? $db->getIterator() : $db->loadObjectList();
    }

    public static function firstAvailable(DatabaseInterface $db, QueryInterface $query): ?object
    {
        foreach (self::candidates($db, $query) as $version) {
            if (VersionArchive::find((int) $version->id) !== null) {
                return $version;
            }
        }

        return null;
    }

    /** Fetch candidates once for the current page, skipping missing archives without crossing access levels. */
    public static function latestByProject(DatabaseInterface $db, array $projectIds, ?bool $includeUnstable = null): array
    {
        if (!$projectIds) {
            return [];
        }

        $query = $db->getQuery(true)
            ->select('v.id, v.project_id, v.alias, v.major, v.minor, v.patch, v.hotfix, v.tag, v.stage')
            ->from($db->quoteName('#__swjprojects_versions', 'v'))
            ->whereIn('v.project_id', array_map('intval', $projectIds))
            ->where('v.state = 1');
        ViewAccess::restrict($db, $query, ['v.access']);
        self::applyLatestVersionSelection($query, $db, 'v', $includeUnstable);

        $latest = [];
        foreach (self::candidates($db, $query) as $row) {
            if (!isset($latest[$row->project_id]) && VersionArchive::find((int) $row->id) !== null) {
                $latest[$row->project_id] = $row;
            }
        }

        return $latest;
    }

    public static function attachLatestVersions(DatabaseInterface $db, array $projects): void
    {
        $versions = self::latestByProject($db, array_column($projects, 'id'));
        foreach ($projects as $project) {
            $version = $versions[$project->id] ?? null;
            // Keep the existing field format for template overrides.
            $project->last_version = $version ? implode('|', [
                $version->id . ':' . $version->alias, VersionHelper::number($version, ' '), $version->tag, $version->stage,
            ]) : null;
        }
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
