<?php

/**
 * @package       SW JProjects
 * @version       2.9.0-dev1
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

/** Resolves the button without changing the project's own documentation routes. */
final class DocumentationLink
{
    public static function get(object $project): string
    {
        $metadata = $project->metadata ?? null;
        if (!$metadata instanceof Registry) {
            $metadata = new Registry($metadata);
        }

        $source = $metadata->get('documentation_source');
        if (in_array($source, ['category', 'article'], true)) {
            return self::content($source, (int) $metadata->get('documentation_' . $source));
        }

        if (!empty($project->documentation)) {
            return $project->documentation;
        }

        foreach (ProjectLinksHelper::normalizeLinks($project->urls ?? []) as $link) {
            if ($link['type'] === 'documentation') {
                return $link['value'];
            }
        }

        return '';
    }

    private static function content(string $source, int $id): string
    {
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
