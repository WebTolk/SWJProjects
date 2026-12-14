<?php

declare(strict_types=1);

namespace SWJProjects\Tests\Unit;

use Joomla\Component\SWJProjects\Site\Service\VersionResolver;
use PHPUnit\Framework\TestCase;

final class ProjectDownloadTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/com_swjprojects/site/src/Service/VersionResolver.php';
    }

    public function testGuestNeedsLoginOnlyWhenAllEligibleFreeReleasesAreRestricted(): void
    {
        self::assertTrue(VersionResolver::shouldPromptGuestLogin('free', false, true));
        self::assertFalse(VersionResolver::shouldPromptGuestLogin('free', true, true));
        self::assertFalse(VersionResolver::shouldPromptGuestLogin('free', true, false));
        self::assertFalse(VersionResolver::shouldPromptGuestLogin('free', false, false));
    }

    public function testPurchaseIsNotReplacedByLogin(): void
    {
        self::assertFalse(VersionResolver::shouldPromptGuestLogin('paid', false, true));
        self::assertFalse(VersionResolver::shouldPromptGuestLogin('paid', true, false));
    }
}
