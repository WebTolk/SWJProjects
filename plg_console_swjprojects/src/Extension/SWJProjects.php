<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 * @license GNU/GPL3
 * @since   2.8.0
 */

namespace Joomla\Plugin\Console\SWJProjects\Extension;

\defined('_JEXEC') or die;

use Joomla\Application\ApplicationEvents;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\Console\SWJProjects\Command\RelationsCommand;

final class SWJProjects extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [ApplicationEvents::BEFORE_EXECUTE => 'registerCommands'];
    }

    public function registerCommands(): void
    {
        $this->getApplication()->addCommand(new RelationsCommand());
    }
}
