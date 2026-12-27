<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\Component\SWJProjects\Administrator\Serverscheme\ServerschemePlugin;
use Joomla\Component\SWJProjects\Site\Service\DocumentationLink;
use Joomla\Registry\Registry;

if (PHP_SAPI !== 'cli' || !getenv('JOOMLA_ROOT')) {
    exit(1);
}

define('_JEXEC', 1);
define('JPATH_BASE', realpath(getenv('JOOMLA_ROOT')));
require JPATH_BASE . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

$component = dirname(__DIR__, 2) . '/com_swjprojects';
require $component . '/admin/src/Serverscheme/ServerschemePlugin.php';
require $component . '/admin/src/Helper/ProjectLinksHelper.php';
require $component . '/site/src/Service/DocumentationLink.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};

$badge = static function (string $type) use ($component): string {
    $displayData = ['item' => (object) ['joomla' => new Registry(['type' => $type])]];
    ob_start();
    require $component . '/layouts/project/icons/type.php';

    return trim(ob_get_clean());
};

$scheme = new class () extends ServerschemePlugin {
    public function __construct()
    {
        $this->name = 'COM_SWJPROJECTS_JOOMLA_TYPE_PLUGIN';
    }

    public function renderOutput(array $data): mixed
    {
        return null;
    }
};

foreach (['en-GB' => 'Plugin', 'ru-RU' => 'Плагин'] as $tag => $plugin) {
    Factory::$language = Language::getInstance($tag);
    $check(Factory::$language->load('com_swjprojects', $component . '/site', $tag, true, false), $tag);
    $check($scheme->getName() === $plugin, "Scheme translation in $tag");
    foreach (['component', 'file', 'language', 'library', 'module', 'package', 'plugin', 'template'] as $type) {
        $key   = 'COM_SWJPROJECTS_JOOMLA_TYPE_' . strtoupper($type);
        $label = Text::_($key);
        $check($label !== $key && str_contains($badge($type), "title=\"$label\">$label</span>"), "$type in $tag");
    }
    $check($badge('unknown') === '', 'Unknown type');
    echo "OK $tag badges and server scheme\n";
}

$project = (object) ['documentation' => '/project/docs', 'urls' => []];
$check(DocumentationLink::get($project) === '/project/docs', 'Internal documentation');
$project->documentation = false;
$project->urls          = [['type' => 'documentation', 'value' => 'https://example.org/docs']];
$check(DocumentationLink::get($project) === 'https://example.org/docs', 'Custom documentation URL');

foreach (['category', 'article'] as $source) {
    $project->metadata = new Registry(['documentation_source' => $source, 'documentation_' . $source => 0]);
    $check(DocumentationLink::get($project) === '', "Missing $source must not expose another destination");
}
echo "OK project documentation defaults and missing destinations\n";
