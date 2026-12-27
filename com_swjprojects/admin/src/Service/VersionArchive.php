<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Filesystem\Folder;

final class VersionArchive
{
    /** Use the same eligibility check in the editor, feeds and download endpoints. */
    public static function find(int $id): ?string
    {
        $root = ComponentHelper::getParams('com_swjprojects')->get('files_folder');
        if (!$root || $id < 1) {
            return null;
        }

        $path = $root . '/versions/' . $id;
        if (!is_dir($path) || !is_readable($path)) {
            return null;
        }

        foreach (Folder::files($path, '^download\.[a-zA-Z0-9.]+$', false, true) as $file) {
            if (is_file($file) && is_readable($file) && @filesize($file) > 0) {
                return $file;
            }
        }

        return null;
    }
}
