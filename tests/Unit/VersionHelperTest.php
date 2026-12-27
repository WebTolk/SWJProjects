<?php

declare(strict_types=1);

namespace SWJProjects\Tests\Unit;

use Joomla\Component\SWJProjects\Administrator\Helper\VersionHelper;
use PHPUnit\Framework\TestCase;

final class VersionHelperTest extends TestCase
{
    /** @dataProvider versions */
    public function testReleaseNames(string $tag, int $stage, int $hotfix, string $expected): void
    {
        require_once dirname(__DIR__, 2) . '/com_swjprojects/admin/src/Helper/VersionHelper.php';
        $row = (object) (compact('tag', 'stage', 'hotfix') + ['major' => 2, 'minor' => 9, 'patch' => 0]);

        self::assertSame($expected, VersionHelper::number($row));
        self::assertSame(str_replace('-', ' ', $expected), VersionHelper::number($row, ' '));
    }

    public static function versions(): array
    {
        return [
            ['dev', 0, 0, '2.9.0-dev'],
            ['dev', 1, 0, '2.9.0-dev1'],
            ['dev', 2, 0, '2.9.0-dev2'],
            ['dev', 10, 0, '2.9.0-dev10'],
            ['alpha', 1, 0, '2.9.0-alpha1'],
            ['beta', 2, 0, '2.9.0-beta2'],
            ['rc', 3, 0, '2.9.0-rc3'],
            ['stable', 2, 0, '2.9.0'],
            ['stable', 0, 1, '2.9.0.1'],
        ];
    }
}
