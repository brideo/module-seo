<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Handler;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Cms\Model\Block;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Handler\CmsBlockHandler;
use UpturnStudio\Seo\Model\Handler\StoreAssignment;
use UpturnStudio\Seo\Model\Text\ValueValidator;

#[CoversClass(CmsBlockHandler::class)]
class CmsBlockHandlerTest extends TestCase
{
    public function testABlockOfAnotherStoreViewIsNotFound(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->handler(false)->resolveKey(['id' => 5], $this->createStub(StoreInterface::class));
    }

    public function testABlockIsFoundByIdentifier(): void
    {
        $key = $this->handler(true)->resolveKey(['identifier' => 'footer'], $this->createStub(StoreInterface::class));

        $this->assertSame('5', $key);
    }

    public function testDirectivesInContentAreKept(): void
    {
        $content = '<p>{{widget type="X" block_id="4"}}</p>';

        $this->assertSame($content, $this->handler(true)->normalise(
            '5',
            'content',
            $content,
            $this->createStub(StoreInterface::class),
            []
        ));
    }

    public function testScriptsAreRefused(): void
    {
        $this->expectException(InputException::class);
        $this->handler(true)->normalise(
            '5',
            'content',
            '<script>x</script>',
            $this->createStub(StoreInterface::class),
            []
        );
    }

    public function testHidingABlockIsPointedOut(): void
    {
        $warnings = $this->handler(true)->getWarnings(
            '5',
            'is_active',
            new FieldValue('0', true),
            $this->createStub(StoreInterface::class)
        );

        $this->assertStringContainsString('disappears', $warnings[0]);
    }

    private function handler(bool $isInStore): CmsBlockHandler
    {
        $block = $this->createConfiguredStub(Block::class, ['getId' => 5, 'getStores' => [1]]);

        return new CmsBlockHandler(
            $this->createConfiguredStub(BlockRepositoryInterface::class, ['getById' => $block]),
            $this->createConfiguredStub(GetBlockByIdentifierInterface::class, ['execute' => $block]),
            $this->createConfiguredStub(StoreAssignment::class, ['includes' => $isInStore]),
            new ValueValidator()
        );
    }
}
