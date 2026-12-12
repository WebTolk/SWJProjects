<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Language-independent project groups. All mutations run in the caller's transaction.
 */
final class ProjectRelations
{
    public const MEMBERS = '#__swjprojects_project_relations';
    public const STATE   = '#__swjprojects_relation_state';

    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * The single state row serialises edits, deletions and migration. Lock it
     * before changing project rows, including saves through the legacy form.
     */
    public function isLegacy(bool $lock = false): bool
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('legacy'))
            ->from($this->db->quoteName(self::STATE))
            ->where('id = 1');

        $legacy = $this->db->setQuery((string) $query . ($lock ? ' FOR UPDATE' : ''))->loadResult();

        if ($legacy === null) {
            throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_SCHEMA_ERROR'));
        }

        return (bool) $legacy;
    }

    /** Indexed lookup for one project, excluding the project itself. */
    public function peers(int $id): array
    {
        if ($id < 1) {
            return [];
        }

        $db    = $this->db;
        $query = $db->createQuery()
            ->select('peer.project_id')
            ->from($db->quoteName(self::MEMBERS, 'source'))
            ->innerJoin($db->quoteName(self::MEMBERS, 'peer') . ' ON peer.group_key = source.group_key')
            ->where('source.project_id = :id')
            ->where('peer.project_id <> source.project_id')
            ->order('peer.project_id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /** Group keys by project, for the editor's existing project picker. */
    public function membership(?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->db->createQuery()
            ->select(['project_id', 'group_key'])
            ->from($this->db->quoteName(self::MEMBERS))
            ->order('project_id');

        if ($ids !== null) {
            $query->whereIn('project_id', $ids);
        }

        return $this->db->setQuery($query)->loadAssocList('project_id', 'group_key');
    }

    public static function revision(array $ids): string
    {
        if (count($ids) < 2) {
            return 'single';
        }

        sort($ids, SORT_NUMERIC);

        return md5(json_encode($ids, JSON_THROW_ON_ERROR));
    }

    private function membersOf(array $keys): array
    {
        if (!$keys) {
            return [];
        }

        $query = $this->db->createQuery()
            ->select(['project_id', 'group_key'])
            ->from($this->db->quoteName(self::MEMBERS))
            ->whereIn('group_key', $keys, ParameterType::STRING);

        return $this->db->setQuery($query)->loadAssocList('project_id', 'group_key');
    }

    /**
     * Rebuild the proposed merge using current membership, never the browser's
     * list of inferred members. Confirmation is for these exact groups only.
     */
    public function save(int $id, array $selected, string $revision, string $confirmed): void
    {
        $selected = array_values(array_unique(array_map('intval', $selected)));

        if (in_array($id, $selected, true) || ($selected && min($selected) < 1)) {
            throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_INVALID'));
        }

        if ($selected) {
            $query = $this->db->createQuery()
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__swjprojects_projects'))
                ->whereIn('id', $selected);

            if ((int) $this->db->setQuery($query)->loadResult() !== count($selected)) {
                throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_INVALID'));
            }
        }

        $membership = $this->membership([$id, ...$selected]);
        $current    = $membership[$id] ?? 'single';

        if ($current !== $revision) {
            throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_CHANGED'));
        }

        $keys     = array_values(array_unique($membership));
        $incoming = array_diff($keys, [$current]);
        sort($incoming, SORT_STRING);

        if ($confirmed !== implode(',', $incoming)) {
            throw new RuntimeException(Text::_($confirmed === ''
                ? 'COM_SWJPROJECTS_RELATIONS_CONFIRM_REQUIRED'
                : 'COM_SWJPROJECTS_RELATIONS_CHANGED'));
        }

        $old = array_keys($this->membersOf($keys));

        if (!$selected) {
            // Leaving a group must not dissolve the other members' relationships.
            $next = array_values(array_diff($old, [$id]));
        } elseif ($incoming) {
            $next = array_values(array_unique([$id, ...$selected, ...$old]));
        } else {
            $next = [$id, ...$selected];
        }

        if (!$incoming && self::revision($next) === $current) {
            return;
        }

        $this->remove($old);
        $this->insertGroup($next);
    }

    /** Remove only projects that the administrator model actually deleted. */
    public function detach(array $ids): void
    {
        $keys = array_values(array_unique($this->membership($ids)));
        $old  = $this->membersOf($keys);
        $this->remove(array_keys($old));

        foreach ($keys as $key) {
            $this->insertGroup(array_values(array_diff(array_keys($old, $key, true), $ids)));
        }
    }

    private function remove(array $ids): void
    {
        if ($ids) {
            $query = $this->db->createQuery()->delete($this->db->quoteName(self::MEMBERS))
                ->whereIn('project_id', $ids);
            $this->db->setQuery($query)->execute();
        }
    }

    /** Insert one row per member of a verified group. Also used by migration. */
    public function insertGroup(array $members): void
    {
        if (count($members) < 2) {
            return;
        }

        $key   = self::revision($members);
        $db    = $this->db;
        $query = $db->createQuery()->insert($db->quoteName(self::MEMBERS))
            ->columns($db->quoteName(['project_id', 'group_key']));

        foreach ($members as $id) {
            $query->values(implode(',', $query->bindArray([(int) $id, $key], [ParameterType::INTEGER, ParameterType::STRING])));
        }

        $db->setQuery($query)->execute();
    }
}
