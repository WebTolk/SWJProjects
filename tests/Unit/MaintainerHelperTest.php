<?php

declare(strict_types=1);

namespace SWJProjects\Tests\Unit;

use Joomla\Component\SWJProjects\Site\Helper\MaintainerHelper;
use PHPUnit\Framework\TestCase;

final class MaintainerHelperTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/com_swjprojects/site/src/Helper/MaintainerHelper.php';
    }

    public function testMissingMaintainerHasNoCard(): void
    {
        self::assertNull(MaintainerHelper::buildProjection());
        self::assertNull(MaintainerHelper::buildProjection(-1, title: 'Unused'));
    }

    public function testTitleFallsBackToDefaultTranslationAndThenAlias(): void
    {
        $card = MaintainerHelper::buildProjection(7, 'alias', ' Title ', fallbackTitle: 'Default');
        self::assertSame('Title', $card->title);
        $card = MaintainerHelper::buildProjection(7, 'alias', ' ', fallbackTitle: ' Default ');
        self::assertSame('Default', $card->title);
        $card = MaintainerHelper::buildProjection(7, 'alias', ' ', fallbackTitle: '');
        self::assertSame('alias', $card->title);
    }

    public function testLinksRetainKeysAndOrderInBothInputFormats(): void
    {
        $links = ['docs' => 'https://example.org/docs', 'home' => 'https://example.org/'];

        foreach ([$links, json_encode($links, JSON_THROW_ON_ERROR)] as $input) {
            $card = MaintainerHelper::buildProjection(7, 'alias', 'Name', 'site', 'image', $input);
            self::assertSame($links, $card->links);
            self::assertSame(7, $card->id);
            self::assertSame('site', $card->website);
            self::assertSame('image', $card->image);
        }
    }

    public function testMissingOrInvalidLinksAreEmpty(): void
    {
        foreach ([null, '', '{'] as $input) {
            self::assertSame([], MaintainerHelper::buildProjection(7, links: $input)->links);
        }
    }
}
