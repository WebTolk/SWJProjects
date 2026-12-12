<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Console\SWJProjects\Extension\SWJProjects;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container) {
            $plugin = new SWJProjects(
                $container->get(DispatcherInterface::class),
                (array) PluginHelper::getPlugin('console', 'swjprojects')
            );
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }
};
