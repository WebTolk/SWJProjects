<?php
/**
 * @package       SW JProjects
 * @version       2.6.2
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2025 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

namespace Joomla\Component\SWJProjects\Site\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\SWJProjects\Site\Helper\RouteHelper;
use function defined;
use function preg_match;
use function strtolower;
use function urldecode;

defined('_JEXEC') or die;

class DisplayController extends BaseController
{
	/**
	 * The default view.
	 *
	 * @var  string
	 *
	 * @since  1.0.0
	 */
	protected $default_view = 'projects';

	/**
	 * Typical view method for MVC based architecture.
	 *
	 * @param   boolean  $cachable   If true, the view output will be cached
	 * @param   array    $urlparams  An array of safe URL parameters and their variable types.
	 *
	 * @throws  \Exception
	 *
	 * @return  BaseController  A BaseController object to support chaining.
	 *
	 * @since  1.0.0
	 */
	public function display($cachable = false, $urlparams = [])
	{
		$cachable = false;

		$view = strtolower($this->input->getCmd('view', $this->default_view));
		$task = strtolower($this->input->getCmd('task', ''));
		// Duplicates protection
		if ($this->app->get('sef') && $this->app->getParams()->get('duplicates_protection', 1))
		{

			$id           = $this->input->get('id', 0, 'raw');
			$catid        = $this->input->get('catid', 1, 'raw');
			$project_id   = $this->input->get('project_id', 0, 'raw');
			$element      = $this->input->get('element', '', 'raw');
			$download_key = $this->input->get('download_key', '', 'raw');
			$link         = false;

			if ($view == 'version')
			{
				$link = RouteHelper::getVersionRoute($id, $project_id, $catid);
			}

			if ($view == 'versions')
			{
				$link = RouteHelper::getVersionsRoute($id, $catid);
			}

			if ($view == 'document')
			{
				$link = RouteHelper::getDocumentRoute($id, $project_id, $catid);
			}

			if ($view == 'documentation')
			{
				$link = RouteHelper::getDocumentationRoute($id, $catid);
			}

			if ($view == 'project')
			{

				$link = RouteHelper::getProjectRoute($id, $catid);
			}

			if ($view == 'projects')
			{
				$link = RouteHelper::getProjectsRoute($id);
			}

			if ($view == 'jupdate')
			{
				$link = RouteHelper::getJUpdateRoute($project_id, $element, $download_key);
			}

			if ($view == 'jchangelog')
			{
				$link = RouteHelper::getJChangelogRoute($project_id, $element);
			}

			if ($view == 'userkeys')
			{
				$link = RouteHelper::getUserkeysRoute();
			}

			if ($link)
			{
				$uri       = Uri::getInstance();
				$root      = $uri->toString(['scheme', 'host', 'port']);
				$canonical = Route::_($link, false);
				$current   = $uri->toString(array('path', 'query', 'fragment'));

				if ($current !== $canonical)
				{
					$this->app
						->getDocument()
						->addCustomTag('<link href="' . htmlspecialchars($root . $canonical, ENT_QUOTES, 'UTF-8') . '" rel="canonical"/>');

					$redirect = new Uri($canonical);
					foreach ($uri->getQuery(true) as $key => $value)
					{
						if (!empty($value) && (preg_match('#^utm_#', $key) || $key == 'start' || $key == 'limitstart' || $key == 'debug'))
						{
							$redirect->setVar($key, $value);
						}
					}
					$redirect = $redirect->toString(array('path', 'query', 'fragment'));

					if (urldecode($current) != urldecode($redirect))
					{
						$this->app->redirect($redirect, 301);
					}
				}
			}
		}

		// Cache
		if ($this->app->get('caching') >= 1 && $this->input->getMethod() === 'GET'
			&& !in_array($view, ['jchangelog', 'jupdate', 'download', 'userkeys'], true)
			&& $task !== 'download' && $this->app->getDocument()->getType() === 'html')
		{
			$user = $this->app->getIdentity();
			$groups = array_map('intval', $user->getAuthorisedGroups());
			$levels = array_map('intval', $user->getAuthorisedViewLevels());
			sort($groups, SORT_NUMERIC);
			sort($levels, SORT_NUMERIC);

			// Joomla's view cache hashes registered input values. Supply this one from
			// the identity, keeping every partition in the component's purgeable group.
			$scope = hash('sha256', serialize([(int) $user->id, $groups, $levels, $this->app->getLanguage()->getTag()]));
			$this->app->getInput()->set('swjprojects_cache_scope', $scope);
			$cachable = true;
			$urlparams = [
				'id'            => 'INT',
				'catid'         => 'INT',
				'project_id'    => 'INT',
				'element'       => 'STRING',
				'limit'         => 'UINT',
				'limitstart'    => 'UINT',
				'start'         => 'UINT',
				'showall'       => 'INT',
				'return'        => 'BASE64',
				'filter'        => 'STRING',
				'filter-search' => 'STRING',
				'lang'          => 'CMD',
				'Itemid'        => 'INT',
				'debug'         => 'INT',
				'swjprojects_cache_scope' => 'CMD'
			];
		}

		parent::display($cachable, $urlparams);
		return $this;
	}

	/**
	 * Redirect to download view.
	 *
	 * @throws  \Exception
	 *
	 * @since  1.2.0
	 */
	public function download()
	{
		Factory::getApplication()->redirect(
			RouteHelper::getDownloadRoute(
				$this->input->get('version_id', null, 'int'),
				$this->input->get('project_id', null, 'int'),
				$this->input->get('element', null, 'raw'),
				$this->input->get('download_key', null, 'cmd')
			)
		);
	}
}
