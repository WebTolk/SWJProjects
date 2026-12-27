<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/** Update XML is shareable. Its signature grants no access levels or download credits. */
final class UpdateDownload
{
    public static function signature(int $projectId, int $versionId): string
    {
        $secret = (string) Factory::getApplication()->get('secret');
        if ($secret === '') {
            throw new \RuntimeException('Missing Joomla site secret.');
        }

        return hash_hmac('sha256', "com_swjprojects.update:$projectId:$versionId", $secret);
    }

    public static function matches(int $projectId, int $versionId, string $signature): bool
    {
        return $signature !== '' && hash_equals(self::signature($projectId, $versionId), $signature);
    }
}
