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

use Joomla\CMS\Association\AssociationExtensionInterface;
use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\HTML\Registry;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\SWJProjects\Administrator\Extension\SWJProjectsComponent;
use Joomla\Component\SWJProjects\Administrator\Helper\AssociationsHelper;
use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelationMigration;
use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelations;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

defined('_JEXEC') or die;

/**
 * The SWJProjects service provider.
 *
 * @since  4.0.0
 */
return new class () implements ServiceProviderInterface {
    /**
     * Registers the service provider with a DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function register(Container $container)
    {
        $container->set(AssociationExtensionInterface::class, new AssociationsHelper());
        $container->share(
            ProjectRelations::class,
            static fn (Container $c) => new ProjectRelations($c->get(DatabaseInterface::class))
        );
        $container->share(
            ProjectRelationMigration::class,
            static fn (Container $c) => new ProjectRelationMigration($c->get(DatabaseInterface::class), $c->get(ProjectRelations::class))
        );
        $container->registerServiceProvider(new MVCFactory('\\Joomla\\Component\\SWJProjects'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Joomla\\Component\\SWJProjects'));
        $container->registerServiceProvider(new RouterFactory('\\Joomla\\Component\\SWJProjects'));

        $container->set(
            ComponentInterface::class,
            function (Container $container) {
                $component = new SWJProjectsComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setRegistry($container->get(Registry::class));
                $component->setProjectRelations(
                    $container->get(ProjectRelations::class),
                    $container->get(ProjectRelationMigration::class)
                );
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));
                $component->setAssociationExtension($container->get(AssociationExtensionInterface::class));
                $component->setRouterFactory($container->get(RouterFactoryInterface::class));

                return $component;
            }
        );
    }
};
