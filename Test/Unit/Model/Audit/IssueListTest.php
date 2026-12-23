<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Audit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Audit\IssueList;

#[CoversClass(IssueList::class)]
class IssueListTest extends TestCase
{
    public function testThePagesTogetherHoldEveryIssue(): void
    {
        $first = $this->fill(new IssueList(2, 0));
        $second = $this->fill(new IssueList(2, $first['next_offset']));

        $this->assertSame(2, $first['next_offset']);
        $this->assertNull($second['next_offset']);
        $this->assertSame([1, 2, 3], array_column([...$first['issues'], ...$second['issues']], 'id'));
    }

    public function testAFilterKeepsTheWholeSummary(): void
    {
        $result = $this->fill(new IssueList(10, 0, 'b'));

        $this->assertSame(['a' => 2, 'b' => 1], $result['summary']);
        $this->assertSame([3], array_column($result['issues'], 'id'));
        $this->assertSame(1, $result['total']);
    }

    private function fill(IssueList $issues): array
    {
        $issues->add('a', ['id' => 1]);
        $issues->add('a', ['id' => 2]);
        $issues->add('b', ['id' => 3]);

        return $issues->toArray();
    }
}
