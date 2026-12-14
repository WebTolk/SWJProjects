<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

namespace Joomla\Plugin\Console\SWJProjects\Command;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Console\Command\AbstractCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class RelationsCommand extends AbstractCommand
{
    protected static $defaultName = 'swjprojects:relations';

    protected function configure(): void
    {
        $this->setDescription('Preview, apply or roll back the SW JProjects group migration.');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show groups and new neighbours without writing (default).');
        $this->addOption('apply', null, InputOption::VALUE_REQUIRED, 'Apply the reviewed plan using its token.');
        $this->addOption('rollback', null, InputOption::VALUE_REQUIRED, 'Restore the backup using its rollback token.');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Return a machine-readable report.');
    }

    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        $apply    = $input->getOption('apply');
        $rollback = $input->getOption('rollback');
        $json     = $input->getOption('json');

        try {
            if ((int) ($apply !== null) + (int) ($rollback !== null) + (int) $input->getOption('dry-run') > 1) {
                throw new \InvalidArgumentException('Choose only one of --dry-run, --apply or --rollback.');
            }

            $app = $this->getApplication();
            $app->getLanguage()->load('com_swjprojects', JPATH_ADMINISTRATOR);
            $component = $app->bootComponent('com_swjprojects');
            $migration = $component->getRelationMigration();
            $report    = $migration->preview();
            $action    = 'preview';

            if ($rollback !== null || ($apply !== null && $report['legacy'])) {
                $model = $component->getMVCFactory()->createModel('Project', 'Administrator', ['ignore_request' => true]);

                if ($rollback !== null) {
                    $migration->rollback($rollback);
                    $action = 'rollback';
                } else {
                    $migration->apply($apply);
                    $action = 'apply';
                }

                $model->clearRelationCache();
                $report = $migration->preview();
            }

            if ($json) {
                $this->printJson($output, ['action' => $action] + $report);
            } else {
                if ($action !== 'preview') {
                    $output->writeln(Text::_($action === 'apply'
                        ? 'COM_SWJPROJECTS_RELATIONS_APPLIED' : 'COM_SWJPROJECTS_RELATIONS_RESTORED'));
                }

                $this->printReport($output, $report);
            }

            return empty($report['errors']) ? 0 : 1;
        } catch (Throwable $e) {
            if ($json) {
                $this->printJson($output, ['errors' => [$e->getMessage()]]);
            } else {
                $output->writeln($e->getMessage(), OutputInterface::OUTPUT_RAW);
            }

            return 1;
        }
    }

    private function printJson(OutputInterface $output, array $report): void
    {
        $output->writeln(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
    }

    private function printReport(OutputInterface $output, array $report): void
    {
        if (!$report['legacy']) {
            $output->writeln(Text::_('COM_SWJPROJECTS_RELATIONS_ACTIVE'));

            if ($report['rollback']) {
                $output->writeln('  --rollback=' . $report['rollback']);
            }

            return;
        }

        $output->writeln($report['summary']);

        foreach ($report['groups'] as $index => $group) {
            $output->writeln(Text::sprintf('COM_SWJPROJECTS_RELATIONS_NUMBER', $index + 1, count($group)));

            foreach ($group as $id => $row) {
                $output->writeln(sprintf(
                    '  %d %s (%s) [%s] + [%s]',
                    $id,
                    $row['title'],
                    $row['element'],
                    implode(', ', $row['before']),
                    implode(', ', $row['added'])
                ), OutputInterface::OUTPUT_RAW);
            }
        }

        foreach (array_merge($report['warnings'], $report['errors']) as $message) {
            $output->writeln($message, OutputInterface::OUTPUT_RAW);
        }

        if (!$report['errors']) {
            $output->writeln('  --apply=' . $report['token']);
        }
    }
}
