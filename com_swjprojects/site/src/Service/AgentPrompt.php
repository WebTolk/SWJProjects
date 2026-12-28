<?php

/**
 * @package       SW JProjects
 * @version       2.9.0-dev7
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Joomla\Component\SWJProjects\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

/** Build plain text from the same project and visible links as the button row. */
final class AgentPrompt
{
    public static function render(
        object $project,
        Registry $settings,
        array $documentation,
        array $links,
        ?object $release = null
    ): string {
        $params   = $project->params ?? [];
        $params   = $params instanceof Registry ? $params : new Registry($params);
        $override = trim((string) $params->get('ai_prompt_override', ''));
        $template = $override !== '' ? $override : trim((string) $settings->get('ai_prompt', ''));
        if ($template === '' || !str_contains($template, '{')) {
            return $template;
        }

        $target   = $release ?? $project;
        $number   = self::plain($target->version->version ?? '');
        $summary  = self::plain($project->introtext ?? '');
        $page     = self::url($project->link ?? '');
        $versions = self::url($project->versions ?? '');
        // A paid download URL can contain the signed-in visitor's licence key.
        $download = ($project->download_type ?? '') === 'free' && empty($target->download_login)
            ? self::url($target->download ?? '') : '';
        $docs  = self::linkLines($documentation);
        $other = self::linkLines($links);

        $resources = [];
        $details   = [
            'Project'  => $page,
            'Overview' => $summary,
            'Version'  => $number,
            'Versions' => $versions,
            'Download' => $download,
        ];
        foreach ($details as $label => $value) {
            if ($value !== '') {
                $resources[] = $label . ' — ' . $value;
            }
        }
        if ($docs !== '') {
            $resources[] = "Documentation\n" . $docs;
        }
        if ($other !== '') {
            $resources[] = "Related links\n" . $other;
        }

        // A single pass leaves braces in user-authored text and inserted values intact.
        return trim(strtr($template, [
            '{title}'         => self::plain($project->title ?? ''),
            '{element}'       => self::plain($project->element ?? ''),
            '{description}'   => $summary,
            '{version}'       => $number,
            '{project_url}'   => $page,
            '{versions_url}'  => $versions,
            '{download_url}'  => $download,
            '{documentation}' => $docs,
            '{links}'         => $other,
            '{resources}'     => implode("\n", $resources),
        ]));
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function linkLines(array $links): string
    {
        $lines = [];
        foreach ($links as $link) {
            $url = self::url($link['url']);
            if ($url === '') {
                continue;
            }

            $title   = self::plain($link['title']);
            $lines[] = '- ' . ($title !== '' ? $title . ' — ' : '') . $url;
        }

        return implode("\n", array_unique($lines));
    }

    private static function url(string $value): string
    {
        $url = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (
            $url === '' || str_starts_with($url, '#') || preg_match('/[\x00-\x20\\\\]/', $url)
            || preg_match('/[?&#;](?:download_key|update_signature|token|access_token|api_key|password)=/i', rawurldecode($url))
        ) {
            return '';
        }

        if (str_starts_with($url, '//')) {
            $url = parse_url(Uri::root(), PHP_URL_SCHEME) . ':' . $url;
        } elseif (str_starts_with($url, '/')) {
            $url = Uri::getInstance(Uri::root())->toString(['scheme', 'host', 'port']) . $url;
        } elseif (parse_url($url, PHP_URL_SCHEME) === null) {
            $url = Uri::root() . $url;
        }

        $parts = parse_url($url);
        if (empty($parts['host']) || isset($parts['user']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return '';
        }

        return $url;
    }
}
