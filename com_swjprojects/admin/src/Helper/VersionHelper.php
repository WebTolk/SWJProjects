<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

final class VersionHelper
{
    /** Preserve legacy hotfixes and unnumbered prereleases. */
    public static function number(object $version, string $separator = '-'): string
    {
        $base = self::base($version);
        $tag  = $version->tag_key ?? $version->tag;

        return $tag === 'stable' ? $base : $base . $separator . $tag . ($version->stage ?: '');
    }

    public static function title(object $version): string
    {
        $title = $version->project_title . ' ' . self::base($version);
        $tag   = $version->tag_key ?? $version->tag;
        if ($tag === 'stable') {
            return $title;
        }

        return $title . ' ' . Text::_('COM_SWJPROJECTS_VERSION_TAG_' . $tag)
            . ($version->stage ? ' ' . $version->stage : '');
    }

    private static function base(object $version): string
    {
        $number = $version->major . '.' . $version->minor . '.' . $version->patch;

        return empty($version->hotfix) ? $number : $number . '.' . $version->hotfix;
    }
}
