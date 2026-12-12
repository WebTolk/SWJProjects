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
use Joomla\CMS\User\User;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * Read the legacy subforms once, including unpublished projects. Neither the
 * preview nor its confirmation contains the owners' private external URLs.
 */
final class ProjectRelationMigration
{
    public function __construct(private DatabaseInterface $db, private ProjectRelations $relations)
    {
    }

    /** A site-wide change to projects needs both configuration and editing rights. */
    public static function canMigrate(User $user): bool
    {
        return $user->authorise('core.admin', 'com_swjprojects')
            && $user->authorise('core.edit', 'com_swjprojects');
    }

    private function projects(): array
    {
        $query = $this->db->createQuery()
            ->select(['id', 'element', 'relations'])
            ->from($this->db->quoteName('#__swjprojects_projects'))
            ->order('id');

        return $this->db->setQuery($query)->loadAssocList('id');
    }

    /** Keep the CLI and the administrator preview in the default site language. */
    private function titles(): array
    {
        $language = TranslationHelper::getDefault() ?? 'en-GB';
        $query    = $this->db->createQuery()
            ->select(['id', 'title'])
            ->from($this->db->quoteName('#__swjprojects_translate_projects'))
            ->where($this->db->quoteName('language') . ' = :language')
            ->bind(':language', $language);

        return $this->db->setQuery($query)->loadAssocList('id', 'title');
    }

    private function state(): object
    {
        $query = $this->db->createQuery()
            ->select(['legacy', 'backup', 'fingerprint'])
            ->from($this->db->quoteName(ProjectRelations::STATE))
            ->where('id = 1');

        return $this->db->setQuery($query)->loadObject();
    }

    public function preview(): array
    {
        $state      = $this->state();
        $projects   = $this->projects();
        $membership = $this->relations->membership();

        if (!$state->legacy) {
            $canRestore = $state->backup !== null && $state->fingerprint === $this->fingerprint($projects, $membership);

            return [
                'legacy'   => false,
                'groups'   => count(array_unique($membership)),
                'members'  => count($membership),
                'rollback' => $canRestore ? $state->fingerprint : null,
            ];
        }

        return $this->analyse($projects, $membership)['report'];
    }

    private function fingerprint(array $projects, array $membership): string
    {
        return hash('sha256', json_encode([$projects, $membership], JSON_THROW_ON_ERROR));
    }

    /** Work out the report and the replacement JSON in the same pass. */
    private function analyse(array $projects, array $membership): array
    {
        $graph  = $outgoing = $before = $after = [];
        $report = [
            'legacy' => true, 'token' => $this->fingerprint($projects, $membership),
            'groups' => [], 'members' => 0, 'external' => 0, 'links' => 0,
            'pairs'  => 0, 'newPairs' => 0, 'changed' => 0, 'warnings' => [], 'errors' => [],
        ];

        if ($membership) {
            $report['errors'][] = Text::_('COM_SWJPROJECTS_RELATIONS_NOT_EMPTY');
        }

        foreach ($projects as $id => $project) {
            $json = trim((string) $project['relations']);
            $rows = $json === '' ? [] : json_decode($json, true);

            if (!is_array($rows)) {
                $report['errors'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_BAD_JSON', $id);
                continue;
            }

            $external = [];

            foreach ($rows as $name => $row) {
                $target = $row['project'] ?? null;
                $target = is_string($target) || is_int($target) ? filter_var($target, FILTER_VALIDATE_INT) : false;

                if ($target === -1) {
                    $external[$name] = $row;
                    $report['external']++;
                    continue;
                }

                if ($target === false || $target < 1) {
                    $report['errors'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_BAD_ROW', $id, $name);
                    continue;
                }

                if ($target === $id) {
                    $report['errors'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_SELF', $id, $name);
                    continue;
                }

                if (!isset($projects[$target])) {
                    $report['errors'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_MISSING', $id, $name, $target);
                    continue;
                }

                if (!empty($row['title']) || !empty($row['link']) || !empty($row['icon'])) {
                    $report['warnings'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_EXTRA_FIELDS', $id, $target);
                }

                if (isset($outgoing[$id][$target])) {
                    $report['warnings'][] = Text::sprintf('COM_SWJPROJECTS_RELATIONS_DUPLICATE', $id, $target);
                    continue;
                }

                $report['links']++;
                $report['pairs'] += (int) !isset($graph[$id][$target]);
                $graph[$id][$target] = $graph[$target][$id] = $outgoing[$id][$target] = true;
            }

            if (isset($outgoing[$id])) {
                $before[$id] = $project['relations'];
                $after[$id]  = json_encode((object) $external, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        }

        // Every connected component becomes one group, including one-way links.
        $titles = $this->titles();
        $seen   = [];
        $pairs  = 0;
        ksort($graph, SORT_NUMERIC);

        foreach (array_keys($graph) as $first) {
            if (isset($seen[$first])) {
                continue;
            }

            $queue        = [$first];
            $seen[$first] = true;

            for ($i = 0; $i < count($queue); $i++) {
                foreach ($graph[$queue[$i]] as $next => $_) {
                    if (!isset($seen[$next])) {
                        $seen[$next] = true;
                        $queue[]     = $next;
                    }
                }
            }

            sort($queue, SORT_NUMERIC);
            $group = [];
            $pairs += intdiv(count($queue) * (count($queue) - 1), 2);

            foreach ($queue as $id) {
                $old        = array_keys($outgoing[$id] ?? []);
                $added      = array_values(array_diff($queue, [$id], $old));
                $group[$id] = [
                    'element' => $projects[$id]['element'],
                    'title'   => ($titles[$id] ?? '') ?: $projects[$id]['element'],
                    'before'  => $old,
                    'added'   => $added,
                ];
                $report['changed'] += (int) (bool) $added;
            }

            $report['groups'][] = $group;
        }

        $report['members']  = count($seen);
        $report['newPairs'] = $pairs - $report['pairs'];
        $report['summary']  = Text::sprintf(
            'COM_SWJPROJECTS_RELATIONS_SUMMARY',
            count($report['groups']),
            $report['members'],
            $report['pairs'],
            $pairs,
            $report['newPairs'],
            $report['changed'],
            $report['external']
        );

        return compact('report', 'before', 'after');
    }

    public function apply(string $token): void
    {
        $this->change($token, false);
    }

    public function rollback(string $token): void
    {
        $this->change($token, true);
    }

    /** The caller must clear site caches only after the commit succeeds. */
    private function change(string $token, bool $restore): void
    {
        $db = $this->db;
        $db->transactionStart(true);

        try {
            $legacy     = $this->relations->isLegacy(true);
            $state      = $this->state();
            $projects   = $this->projects();
            $membership = $this->relations->membership();

            if ($restore) {
                if (
                    $legacy || $state->backup === null || $token !== $state->fingerprint
                    || $this->fingerprint($projects, $membership) !== $token
                ) {
                    throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_NO_ROLLBACK'));
                }

                $original = json_decode($state->backup, true, 512, JSON_THROW_ON_ERROR);
                $db->setQuery($db->createQuery()->delete($db->quoteName(ProjectRelations::MEMBERS)))->execute();
                $this->writeRelations($original);
                $this->writeState(true, null, null);
            } else {
                $plan = $this->analyse($projects, $membership);

                if (!$legacy || $plan['report']['errors'] || $token !== $plan['report']['token']) {
                    throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_PLAN_CHANGED'));
                }

                $expected = [];

                foreach ($plan['report']['groups'] as $group) {
                    $ids = array_keys($group);
                    $this->relations->insertGroup($ids);
                    $expected += array_fill_keys($ids, ProjectRelations::revision($ids));
                }

                ksort($expected, SORT_NUMERIC);
                $this->writeRelations($plan['after']);

                foreach ($plan['after'] as $id => $value) {
                    $projects[$id]['relations'] = $value;
                }

                $fingerprint = $this->fingerprint($projects, $expected);

                if ($this->fingerprint($this->projects(), $this->relations->membership()) !== $fingerprint) {
                    throw new RuntimeException(Text::_('COM_SWJPROJECTS_RELATIONS_PLAN_CHANGED'));
                }

                $backup = json_encode($plan['before'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $this->writeState(false, $backup, $fingerprint);
            }

            $db->transactionCommit(true);
        } catch (Throwable $e) {
            $db->transactionRollback(true);
            throw $e;
        }
    }

    private function writeRelations(array $values): void
    {
        $db = $this->db;

        foreach ($values as $id => $value) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__swjprojects_projects'))
                ->set($db->quoteName('relations') . ' = :json')
                ->where('id = :id')
                ->bind(':json', $value)
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }
    }

    private function writeState(bool $legacy, ?string $backup, ?string $fingerprint): void
    {
        $row = (object) ['id' => 1, 'legacy' => (int) $legacy, 'backup' => $backup, 'fingerprint' => $fingerprint];
        $this->db->updateObject(ProjectRelations::STATE, $row, 'id', true);
    }
}
