<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Mcp\Tool;

use Magento\Framework\App\State;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Mcp\Api\ToolExecutionException;
use UpturnStudio\Mcp\Model\Oauth\AdminAclChecker;
use UpturnStudio\Seo\Model\Change\ChangeService;
use UpturnStudio\Seo\Model\Config;
use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;
use UpturnStudio\Seo\Model\Mcp\Tool\ApplyChangesTool;
use UpturnStudio\Seo\Model\Mcp\Tool\DeleteRedirectTool;
use UpturnStudio\Seo\Model\Mcp\Tool\ProposeChangesTool;
use UpturnStudio\Seo\Model\Mcp\Tool\ResetToDefaultTool;
use UpturnStudio\Seo\Model\Mcp\Tool\RevertChangesTool;
use UpturnStudio\Seo\Model\Mcp\Tool\SetRobotsMetaTool;
use UpturnStudio\Seo\Model\Mcp\Tool\UpdateProductMetaTool;
use UpturnStudio\Seo\Model\Mcp\Tool\UpdateUrlKeyTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

#[CoversClass(AbstractFieldsTool::class)]
class ToolsTest extends TestCase
{
    public function testEachGivenFieldBecomesOneChange(): void
    {
        $sent = null;
        $this->tool(UpdateProductMetaTool::class, $sent)->execute(1, ['store_code' => 'default', 'items' => [
            ['sku' => 'A', 'meta_title' => 'T', 'meta_description' => 'D'],
        ]]);

        $this->assertSame(['meta_title', 'meta_description'], array_column($sent, 'field'));
        $this->assertSame([['sku' => 'A'], ['sku' => 'A']], array_column($sent, 'reference'));
    }

    public function testAFieldTheToolDoesNotOfferIsRefused(): void
    {
        $sent = null;
        $this->expectException(ToolExecutionException::class);
        $this->expectExceptionMessage('cannot set "price"');

        $this->tool(UpdateProductMetaTool::class, $sent)
            ->execute(1, ['store_code' => 'default', 'items' => [['sku' => 'A', 'price' => 1]]]);
    }

    public function testResetAsksForTheDefault(): void
    {
        $sent = null;
        $this->tool(ResetToDefaultTool::class, $sent)->execute(1, ['store_code' => 'default', 'items' => [
            ['entity_type' => 'category', 'id' => 3, 'fields' => ['name', 'description']],
        ]]);

        $this->assertSame([true, true], array_column($sent, 'use_default'));
        $this->assertSame(['name', 'description'], array_column($sent, 'field'));
    }

    public function testDeletingARedirectSetsItToNothing(): void
    {
        $sent = null;
        $this->tool(DeleteRedirectTool::class, $sent)
            ->execute(1, ['store_code' => 'default', 'request_paths' => ['old.html']]);

        $this->assertNull($sent[0]['value']);
        $this->assertSame(['request_path' => 'old.html'], $sent[0]['reference']);
    }

    #[DataProvider('definitions')]
    public function testDefinitionsSayWhatAToolDoes(string $class, bool $isReadOnly, bool $mentionsSwitch): void
    {
        $sent = null;
        $definition = $this->tool($class, $sent)->getDefinition();

        $this->assertSame($isReadOnly, $definition['annotations']['readOnlyHint']);
        $this->assertSame($mentionsSwitch, str_contains($definition['description'], 'switched on'));
        $this->assertContains('store_code', $definition['inputSchema']['required']);
    }

    public static function definitions(): array
    {
        return [
            [ProposeChangesTool::class, false, false],
            [ApplyChangesTool::class, false, true],
            [RevertChangesTool::class, false, true],
            [SetRobotsMetaTool::class, false, true],
            [UpdateUrlKeyTool::class, false, true],
        ];
    }

    public function testABatchOfAnotherStoreViewIsRefused(): void
    {
        $service = $this->createMock(ChangeService::class);
        $service->method('describe')->willReturn(['store_code' => 'german']);
        $service->expects($this->never())->method('apply');

        $this->expectException(ToolExecutionException::class);
        $this->expectExceptionMessage('another store view');

        (new ApplyChangesTool($this->guard(), $this->stores(), $service))
            ->execute(1, ['store_code' => 'default', 'batch_id' => 4]);
    }

    private function tool(string $class, ?array &$sent): object
    {
        $service = $this->createStub(ChangeService::class);
        $service->method('change')->willReturnCallback(
            static function (int $adminUserId, StoreInterface $store, array $requests) use (&$sent): array {
                $sent = $requests;

                return [];
            }
        );

        return new $class($this->guard(), $this->stores(), $service);
    }

    private function guard(): ToolGuard
    {
        return new ToolGuard(
            $this->createConfiguredStub(AdminAclChecker::class, ['isAllowed' => true]),
            $this->createConfiguredStub(Config::class, ['isMcpWriteAllowed' => true]),
            $this->createStub(State::class)
        );
    }

    private function stores(): StoreResolver
    {
        $store = $this->createConfiguredStub(StoreInterface::class, ['getCode' => 'default', 'getId' => 1]);

        return $this->createConfiguredStub(StoreResolver::class, ['byCode' => $store]);
    }
}
