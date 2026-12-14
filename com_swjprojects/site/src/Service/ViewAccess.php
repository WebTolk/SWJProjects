<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\StatefulModelInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Apply Joomla viewing levels while preserving unrestricted legacy records.
 */
final class ViewAccess
{
    // Joomla Access::getAuthorisedViewLevels() grants Public (1) to every identity.
    public const PUBLIC_LEVEL = 1;

    public static function showGuestTeasersByDefault(): bool
    {
        return (int) ComponentHelper::getParams('com_swjprojects')->get('show_noauth', 0) === 1;
    }

    /** Apply the same editor permissions to the toolbar and the site request. */
    public static function canPreview(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user && !$user->guest
            && $user->authorise('core.login.admin')
            && ($user->authorise('core.edit', 'com_swjprojects')
                || $user->authorise('core.edit.state', 'com_swjprojects'));
    }

    public static function isPreview(?int $debug = null): bool
    {
        $requested = $debug ?? Factory::getApplication()->getInput()->get('debug', 0, 'raw');

        return ($requested === '1' || $requested === 1) && self::canPreview();
    }

    /** Set publication state after Joomla has populated any list filters. */
    public static function applyPublicationState(StatefulModelInterface $model): void
    {
        $preview = self::isPreview();
        $model->setState('debug', (int) $preview);
        $model->setState('filter.published', $preview ? [0, 1] : 1);
    }

    /** The Finder link can carry one non-public viewing level. */
    public static function finderRestrictions(int ...$levels): array
    {
        return array_values(array_unique(array_diff($levels, [0, self::PUBLIC_LEVEL])));
    }

    public static function levels(): array
    {
        return array_values(array_unique(array_map('intval', Factory::getApplication()->getIdentity()->getAuthorisedViewLevels())));
    }

    /**
     * Apply restrictions for every supplied item in the category/project/child chain.
     *
     * Projection subqueries are embedded as SQL by the existing models. Joomla's
     * count queries can discard them, so they use integer-only level literals.
     */
    public static function restrict(DatabaseInterface $db, QueryInterface $query, array $columns, bool $bind = true): void
    {
        foreach ($columns as $column) {
            $query->where(self::condition($db, $query, $column, $bind));
        }
    }

    public static function condition(DatabaseInterface $db, QueryInterface $query, string $column, bool $bind = true): string
    {
        $levels    = self::levels();
        $column    = $db->quoteName($column);
        $condition = $column . ' IS NULL OR ' . $column . ' = 0';

        if ($levels) {
            $keys = $bind ? $query->bindArray($levels) : $levels;
            $condition .= ' OR ' . $column . ' IN (' . implode(',', $keys) . ')';
        }

        return '(' . $condition . ')';
    }

    public static function restrictCategory(DatabaseInterface $db, QueryInterface $query, string $alias = 'c', bool $bind = true): void
    {
        self::restrict($db, $query, [$alias . '.access'], $bind);

        $ancestors = self::ancestors($db, $alias);
        $ancestors->where('NOT ' . self::condition($db, $ancestors, 'ancestor.access', false));
        $query->where('NOT EXISTS (' . $ancestors . ')');
    }

    /**
     * Only a published category with published ancestors can expose a teaser.
     */
    public static function publishedCategoryCondition(DatabaseInterface $db, string $alias): string
    {
        $ancestors = self::ancestors($db, $alias);
        $ancestors->where($db->quoteName('ancestor.state') . ' <> 1');

        return '(' . $db->quoteName($alias . '.state') . ' = 1 AND NOT EXISTS (' . $ancestors . '))';
    }

    private static function ancestors(DatabaseInterface $db, string $alias): QueryInterface
    {
        return $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__swjprojects_categories', 'ancestor'))
            ->where($db->quoteName('ancestor.lft') . ' < ' . $db->quoteName($alias . '.lft'))
            ->where($db->quoteName('ancestor.rgt') . ' > ' . $db->quoteName($alias . '.rgt'));
    }

    /**
     * Finder stores one level. Return the first and last explicitly assigned
     * category levels so callers can spot a path requiring several levels.
     */
    public static function selectCategoryLevels(DatabaseInterface $db, QueryInterface $query, string $alias = 'c'): void
    {
        $ancestors = $db->createQuery()
            ->from($db->quoteName('#__swjprojects_categories', 'ancestor'))
            ->where($db->quoteName('ancestor.lft') . ' <= ' . $db->quoteName($alias . '.lft'))
            ->where($db->quoteName('ancestor.rgt') . ' >= ' . $db->quoteName($alias . '.rgt'))
            ->where($db->quoteName('ancestor.access') . ' > ' . self::PUBLIC_LEVEL);

        foreach (['MIN' => 'first_category_access', 'MAX' => 'last_category_access'] as $function => $name) {
            $level = (clone $ancestors)->select($function . '(' . $db->quoteName('ancestor.access') . ')');
            $query->select('(' . $level . ') AS ' . $db->quoteName($name));
        }
    }
}
