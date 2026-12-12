<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Exception\CacheExceptionInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;

return new class () implements InstallerScriptInterface, DatabaseAwareInterface {
    use DatabaseAwareTrait;

    public function install(InstallerAdapter $adapter): bool
    {
        // Enable the new command once. Respect subsequent administrator choices.
        $plugin = (object) [
            'type' => 'plugin', 'folder' => 'console', 'element' => 'swjprojects', 'enabled' => 1,
        ];

        return $this->getDatabase()->updateObject(
            '#__extensions',
            $plugin,
            ['type', 'folder', 'element']
        );
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        // A CLI upgrade may have cached the public plugin list before the install.
        try {
            Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('callback', ['defaultgroup' => 'com_plugins'])
                ->clean();
        } catch (CacheExceptionInterface $error) {
            Log::add($error->getMessage(), Log::WARNING, 'com_swjprojects');
        }

        return true;
    }
};
