<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Handler;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Handler\StoreAssignment;
use UpturnStudio\Seo\Model\StoreResolver;

#[CoversClass(StoreAssignment::class)]
class StoreAssignmentTest extends TestCase
{
    private StoreInterface $english;
    private StoreAssignment $assignment;

    protected function setUp(): void
    {
        $this->english = $this->createConfiguredStub(StoreInterface::class, ['getId' => 1, 'getCode' => 'en']);
        $german = $this->createConfiguredStub(StoreInterface::class, ['getId' => 2, 'getCode' => 'de']);
        $stores = $this->createStub(StoreResolver::class);
        $stores->method('all')->willReturn([$this->english, $german]);
        $stores->method('byId')->willReturnMap([[1, $this->english], [2, $german]]);
        $this->assignment = new StoreAssignment($stores);
    }

    public function testZeroMeansEveryStoreView(): void
    {
        $this->assertSame([1, 2], $this->assignment->storeIds(['0']));
        $this->assertTrue($this->assignment->includes(['0'], $this->english));
        $this->assertFalse($this->assignment->includes(['2'], $this->english));
    }

    public function testASharedEntityNeedsConsent(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('also shown in: de');

        $this->assignment->requireConsent('Block', [0], $this->english, ['change_all_store_views' => 'yes']);
    }

    public function testConsentOrASingleStoreViewIsEnough(): void
    {
        $this->assignment->requireConsent('Block', [0], $this->english, ['change_all_store_views' => true]);
        $this->assignment->requireConsent('Block', [1], $this->english, []);

        $this->assertSame([], $this->assignment->getWarnings([1], $this->english));
    }
}
