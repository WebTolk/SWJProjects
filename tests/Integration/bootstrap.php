<?php

declare(strict_types=1);

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

// Use the installed package and the same local test site as DownloadQuota.php.
if (PHP_SAPI !== 'cli' || !getenv('SWJ_TEST_ROOT')) {
    exit(1);
}

define('_JEXEC', 1);
define('JPATH_BASE', realpath(getenv('SWJ_TEST_ROOT')));
require JPATH_BASE . '/configuration.php';
$config = new JConfig();
$host   = parse_url($config->live_site, PHP_URL_HOST);
if (!$host || !str_starts_with(gethostbyname($host), '127.') || !str_starts_with(gethostbyname($config->host), '127.')) {
    throw new RuntimeException('Use a local Joomla test site and database on loopback.');
}

$_SERVER['HTTP_HOST']      = $host;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME']    = '/index.php';
$_SERVER['REQUEST_URI']    = '/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();
$container->alias('session.web', 'session.web.site')
    ->alias('session', 'session.web.site')
    ->alias(Joomla\Session\SessionInterface::class, 'session.web.site');
$app = Factory::$application = $container->get(SiteApplication::class);
$app->loadIdentity(new User());
$app->createExtensionNamespaceMap();
$language = ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
$app->loadLanguage(Factory::$language = Language::getInstance($language));
$app->getInput()->set('option', 'com_swjprojects');
$app->loadDocument();
$app->bootComponent('com_swjprojects');
$db = $container->get(DatabaseInterface::class);

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }

    echo "OK $message\n";
};
