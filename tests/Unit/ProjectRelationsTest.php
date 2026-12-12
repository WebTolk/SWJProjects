<?php

declare(strict_types=1);

namespace SWJProjects\Tests\Unit;

use Joomla\Component\SWJProjects\Administrator\Service\ProjectRelations;
use PHPUnit\Framework\TestCase;

final class ProjectRelationsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/com_swjprojects/admin/src/Service/ProjectRelations.php';
    }

    public function testUngroupedProjectsHaveTheSingleRevision(): void
    {
        self::assertSame('single', ProjectRelations::revision([]));
        self::assertSame('single', ProjectRelations::revision([73]));
    }

    public function testMembershipOrderDoesNotChangeTheStoredGroupKey(): void
    {
        $expected = md5('[2,10,31]');
        self::assertSame($expected, ProjectRelations::revision([31, 2, 10]));
        self::assertSame($expected, ProjectRelations::revision([10, 31, 2]));
    }

    public function testMembershipChangesInvalidateAnOpenEditorRevision(): void
    {
        $revision = ProjectRelations::revision([4, 5, 6]);
        self::assertNotSame($revision, ProjectRelations::revision([4, 6]));
        self::assertNotSame($revision, ProjectRelations::revision([4, 5, 6, 8]));
    }
}
