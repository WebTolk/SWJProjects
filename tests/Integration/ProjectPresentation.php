<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\SWJProjects\Administrator\Serverscheme\ServerschemePlugin;
use Joomla\Component\SWJProjects\Site\Service\AgentPrompt;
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
require $component . '/site/src/Service/AgentPrompt.php';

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

$_SERVER['HTTP_HOST']   = 'example.org';
$_SERVER['SCRIPT_NAME'] = '/catalog/index.php';
$_SERVER['REQUEST_URI'] = '/catalog/sample';
Uri::root(false, '/catalog');
$xml      = simplexml_load_file($component . '/admin/config.xml');
$template = (string) $xml->xpath('//field[@name="ai_prompt"]/initial')[0];
$settings = new Registry(['ai_prompt' => $template]);
$project  = (object) [
    'title'         => 'Sample &amp; Tools',
    'element'       => 'sample',
    'introtext'     => '<p>Read the <em>guide</em>.</p>',
    'link'          => '/catalog/sample',
    'versions'      => 'sample/versions',
    'download_type' => 'free',
    'download'      => '/get?id=42&amp;lang=en',
    'version'       => (object) ['version' => '2.0'],
    'documentation' => 'https://docs.example.org/start',
    'params'        => new Registry(['ai_prompt_override' => " \n "]),
];
$docs  = DocumentationLink::resolved($project);
$links = [['title' => 'Source', 'url' => 'https://example.org/repo']];
foreach (['javascript:alert(1)', 'mailto:test@example.org', 'https://a:b@example.org', '/get?download_key=123', '/x?a=1&amp;token=2'] as $url) {
    $links[] = ['title' => 'Omit', 'url' => $url];
}
$prompt = AgentPrompt::render($project, $settings, $docs, $links);
$check(str_starts_with($prompt, "Help me get started with Sample & Tools.\n\n") && stripos($prompt, 'joomla') === false, 'Neutral English default');
$check(str_contains($prompt, 'Read the guide.') && str_contains($prompt, 'Version — 2.0'), 'Plain project details');
$check(str_contains($prompt, 'http://example.org/catalog/sample/versions') && str_contains($prompt, 'http://example.org/get?id=42&lang=en'), 'Absolute URLs without HTML escapes');
$check(str_contains($prompt, $project->documentation) && str_contains($prompt, 'Source — https://example.org/repo'), 'Documentation and related links');
$check(!str_contains($prompt, 'Omit'), 'Omit unsupported and credential-bearing links');
$settings->set('ai_prompt', '');
$check(AgentPrompt::render($project, $settings, [], []) === '', 'No button without any template');
$project->params->set('ai_prompt_override', '{title} {element} {version} {download_url} {unknown}');
$project->title = 'My {version}';
$release        = (object) ['version' => (object) ['version' => '1.0'], 'download' => 'https://example.org/v1'];
$check(AgentPrompt::render($project, $settings, [], [], $release) === 'My {version} sample 1.0 https://example.org/v1 {unknown}', 'Exact release and nonrecursive substitution');
$project->params->set('ai_prompt_override', '{download_url}{resources}');
$project->download_login = true;
$check(!str_contains(AgentPrompt::render($project, $settings, [], []), '/get'), 'Omit login links');
$project->download_type = 'paid';
$check(!str_contains(AgentPrompt::render($project, $settings, [], [], $release), '/v1'), 'Never include personal downloads');
echo "OK agent prompt defaults, overrides, visible resources and privacy\n";
