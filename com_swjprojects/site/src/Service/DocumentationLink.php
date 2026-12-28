<?php

/**
 * @package       SW JProjects
 * @version       2.9.0-dev6
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         2.9.0
 */

namespace Joomla\Component\SWJProjects\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\ProjectLinksHelper;
use Joomla\Component\SWJProjects\Administrator\Helper\TranslationHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** Keep earlier per-translation destinations active until the project is saved. */
final class DocumentationLink
{
    public static function rows(object $project): array
    {
        $metadata = $project->metadata ?? [];
        $metadata = $metadata instanceof Registry ? $metadata : new Registry($metadata);
        $legacy   = ProjectLinksHelper::translatedDocumentation($metadata->toArray(), '*');
        if ($legacy !== null) {
            return [$legacy];
        }

        $links = array_filter(
            ProjectLinksHelper::normalizeLinks($project->urls ?? []),
            static fn (array $link): bool => $link['type'] === 'documentation'
        );

        if (!$links && !empty($project->documentation)) {
            $links[] = ['value' => $project->documentation, 'title' => ''];
        }

        return array_values($links);
    }

    public static function get(object $project): string
    {
        return self::url(self::rows($project)[0] ?? []);
    }

    /** Resolve once for both the buttons and the agent prompt. */
    public static function resolved(object $project): array
    {
        $links = [];
        foreach (self::rows($project) as $row) {
            $url = self::url($row);
            if ($url !== '') {
                $links[] = ['title' => $row['title'] ?? '', 'url' => $url];
            }
        }

        return $links;
    }

    /** Resolve each selected target independently, with the current visitor's viewing access. */
    public static function url(array $link): string
    {
        $source = $link['source'] ?? 'url';
        if ($source === 'url') {
            return $link['value'] ?? '';
        }

        if (!in_array($source, ['category', 'article'], true)) {
            return '';
        }

        $id = (int) ($link[$source] ?? 0);
        if ($id < 1 || !ComponentHelper::isEnabled('com_content')) {
            return '';
        }

        $app      = Factory::getApplication();
        $language = TranslationHelper::getCurrent();
        $category = $id;

        if ($source === 'article') {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $now   = $db->quote(Factory::getDate()->toSql());
            $query = $db->getQuery(true);
            $query->select($query->concatenate(['id', 'alias'], ':') . ' AS slug')
                ->select($db->quoteName('catid'))
                ->from($db->quoteName('#__content'))
                ->where('id = ' . $id)
                ->where('state = 1')
                ->whereIn($db->quoteName('access'), $app->getIdentity()->getAuthorisedViewLevels())
                ->where($db->quoteName('language') . ' IN (' . $db->quote('*') . ', ' . $db->quote($language) . ')')
                ->where('(publish_up IS NULL OR publish_up <= ' . $now . ')')
                ->where('(publish_down IS NULL OR publish_down >= ' . $now . ')');

            $article = $db->setQuery($query)->loadObject();
            if (!$article) {
                return '';
            }

            $category = (int) $article->catid;
        }

        // Joomla filters the category tree by language, publication and viewing access.
        /** @var CategoryServiceInterface $content */
        $content = $app->bootComponent('com_content');
        $node    = $content->getCategory()->get($category);
        if (!$node || !in_array($node->language, ['*', $language], true)) {
            return '';
        }

        // The language filter keeps the current language, including for all-language content.
        return Route::_(isset($article)
            ? RouteHelper::getArticleRoute($article->slug, $category)
            : RouteHelper::getCategoryRoute($category));
    }
}
