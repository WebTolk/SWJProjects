<?php

declare(strict_types=1);

namespace SWJProjects\Tests\Unit;

use Joomla\Component\SWJProjects\Administrator\Helper\ProjectLinksHelper;
use PHPUnit\Framework\TestCase;

final class ProjectLinksTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $helpers = dirname(__DIR__, 2) . '/com_swjprojects/admin/src/Helper/';
        require_once $helpers . 'MaintainerLinksHelper.php';
        require_once $helpers . 'ProjectLinksHelper.php';
    }

    public function testEachRowPersistsOnlyItsActiveDestination(): void
    {
        $input = [
            'urls3' => ['type' => 'demo', 'source' => 'url', 'value' => '/demo', 'article' => 999],
            'urls0' => ['type' => 'documentation', 'source' => 'article', 'article' => '73', 'category' => 999, 'value' => '/old'],
            'urls5' => ['type' => 'documentation', 'title' => 'API', 'source' => 'category', 'category' => '9'],
        ];
        $stored = ProjectLinksHelper::toJson($input);
        self::assertSame([
            ['type' => 'demo', 'title' => '', 'value' => '/demo'],
            ['type' => 'documentation', 'title' => '', 'source' => 'article', 'article' => 73],
            ['type' => 'documentation', 'title' => 'API', 'source' => 'category', 'category' => 9],
        ], ProjectLinksHelper::normalizeLinks($stored));
        self::assertSame($stored, ProjectLinksHelper::toJson($stored));
    }

    public function testInvalidTargetDoesNotExposeAStaleAddress(): void
    {
        foreach (['article', 'category', 'unknown'] as $source) {
            self::assertNull(ProjectLinksHelper::normalizeLink(['type' => 'documentation', 'source' => $source, 'value' => '/old']));
        }
        self::assertNull(ProjectLinksHelper::normalizeLink(['type' => 'demo', 'value' => '  ']));
    }

    public function testTranslatedDocumentationOverridesOnlyItsOwnLanguage(): void
    {
        $shared = ProjectLinksHelper::normalizeLinks(['support' => '/help', 'documentation' => '/docs']);
        $ru     = ProjectLinksHelper::translatedDocumentation(['documentation_source' => 'article', 'documentation_article' => 44], 'ru-RU');
        self::assertNull(ProjectLinksHelper::translatedDocumentation(['documentation_source' => 'project'], 'en-GB'));
        $all = ProjectLinksHelper::toJson([...$shared, $ru]);
        self::assertSame([$shared[0], $ru], ProjectLinksHelper::forLanguage($all, 'ru-RU'));
        self::assertSame($shared, ProjectLinksHelper::forLanguage($all, 'en-GB'));
        self::assertSame('[]', ProjectLinksHelper::toJson([]));
    }
}
