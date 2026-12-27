<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2025 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

namespace Joomla\Plugin\Content\Swjprojects\Extension;

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\SWJProjects\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

use function array_combine;
use function defined;
use function file_exists;
use function ob_end_clean;
use function ob_get_contents;
use function ob_start;
use function preg_match;
use function preg_match_all;
use function preg_replace_callback;
use function property_exists;
use function stripos;

defined('_JEXEC') or die('Restricted access');

final class Swjprojects extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * If true, language files will be loaded automatically.
     *
     * @var    boolean
     * @since  3.9.0
     */
    protected $autoloadLanguage = true;

    protected $allowLegacyListeners = false;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   4.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'onContentPrepare',
        ];
    }

    /**
     * Render project shortcodes using the layout selected for each occurrence.
     *
     * @return  void
     *
     * @since   1.6
     */

    public function onContentPrepare(ContentPrepareEvent $event)
    {

        // Don't run if in the API Application
        // Don't run this plugin when the content is being indexed
        if (!$this->getApplication()->isClient('site') || $event->getContext() === 'com_finder.indexer') {
            return;
        }

        // Get content item
        $project = $event->getItem();

        // If the item does not have a text property there is nothing to do
        if (!property_exists($project, 'text')) {
            return;
        }

        if (stripos($project->text, 'swjproject') === false) {
            return;
        }

        $project->text = preg_replace_callback(
            '/\{swjprojects\s+([^{}]*)\}/i',
            fn (array $match): string => $this->renderShortcode($match[1]),
            $project->text
        );

        $this->doSefLink($project);
    }

    private function renderShortcode(string $settings): string
    {
        preg_match_all('/(?:^|\s)(\w+)=([^\s]+)/', $settings, $pairs);
        $short_code_params = array_combine($pairs[1], $pairs[2]);
        $id                = (int) ($short_code_params['project_id'] ?? 0);
        if ($id < 1) {
            return '';
        }

        try {
            $insert_project = $this->getProject($id);
        } catch (Exception) {
            return '';
        }

        if (!$insert_project) {
            return '';
        }

        $folder = JPATH_SITE . '/plugins/content/swjprojects/tmpl/';
        $tmpl   = $short_code_params['tmpl'] ?? 'default';
        if (!preg_match('/^[\w-]+$/D', $tmpl) || !file_exists($folder . $tmpl . '.php')) {
            $tmpl = 'default';
        }

        ob_start();
        try {
            require $folder . $tmpl . '.php';

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @param   int  $pk  project id
     *
     * @return bool|object
     *
     * @throws Exception
     * @since 2.0.1
     * @see   \Joomla\Component\SWJProjects\Site\Model\ProjectModel
     */
    private function getProject(int $pk)
    {
        $model  = $this->getApplication()
            ->bootComponent('com_swjprojects')
            ->getMVCFactory()
            ->createModel('Project', 'Site', ['ignore_request' => true]);
        $params = ComponentHelper::getParams('com_swjprojects');
        $model->setState('params', $params);
        $model->setState('filter.published', 1);

        return $model->getItem($pk);
    }

    /**
     * Do SEF links from index.php?option=com_swjprojects.....
     *
     * @param $project
     *
     * @return mixed
     *
     * @since 2.0.0
     */
    private function doSefLink($project)
    {
        $prefix = $this->getApplication()->getDocument()->getType() === 'feed' ? Uri::root() : '';

        $pattern       = '~\bhref=(["\'])(' . preg_quote($prefix, '~') . 'index\.php\?option=com_swjprojects(?:&[^"\']*)?)\1~i';
        $project->text = preg_replace_callback($pattern, static function (array $match) use ($prefix): string {
            $uri = new Uri(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($uri->getVar('view') !== 'project' || (int) $uri->getVar('id') < 1) {
                return $match[0];
            }

            $link = RouteHelper::getProjectRoute((int) $uri->getVar('id'), (int) $uri->getVar('catid'));

            return 'href=' . $match[1] . $prefix . Route::_($link) . $match[1];
        }, $project->text);

        return $project;
    }
}
