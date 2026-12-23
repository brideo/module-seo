<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Change;

use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UpturnStudio\Mcp\Model\Oauth\AdminAclChecker;
use UpturnStudio\Seo\Model\Change\ChangeService;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\ChangeStorage;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\PlainText;

/**
 * Uses a one-field "store" and an in-memory log, so the tests can follow a value through apply and revert.
 */
#[CoversClass(ChangeService::class)]
class ChangeServiceTest extends TestCase
{
    private FieldValue $live;
    private ?\Throwable $writeError = null;
    private bool $savesBeforeError = false;
    private bool $isAllowed = true;
    private array $batch = [];
    private array $changes = [];
    private ChangeService $service;
    private StoreInterface&Stub $store;

    protected function setUp(): void
    {
        $this->live = new FieldValue('Old', true);
        $this->store = $this->createConfiguredStub(StoreInterface::class, ['getId' => 1, 'getCode' => 'default']);

        $acl = $this->createStub(AdminAclChecker::class);
        $acl->method('isAllowed')->willReturnCallback(fn (): bool => $this->isAllowed);
        $this->service = new ChangeService(
            new HandlerPool(['product' => $this->handler()]),
            $this->storage(),
            $this->createConfiguredStub(StoreResolver::class, ['byId' => $this->store]),
            $acl,
            new PlainText(),
            $this->createConfiguredStub(DateTime::class, ['gmtDate' => '2026-01-01 00:00:00']),
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testAProposalLeavesTheStoreAlone(): void
    {
        $result = $this->propose('New');

        $this->assertSame('proposed', $result['status']);
        $this->assertSame('Old', $this->live->value);
    }

    public function testApplyThenRevertRestoresTheValue(): void
    {
        $this->propose('New');

        $this->assertSame('applied', $this->service->apply(1, 1)['status']);
        $this->assertSame('New', $this->live->value);
        $this->assertSame('reverted', $this->service->revert(1, 1)['status']);
        $this->assertSame('Old', $this->live->value);
    }

    public function testRevertRestoresInheritance(): void
    {
        $this->live = new FieldValue('Default', false);
        $this->propose('Own');
        $this->service->apply(1, 1);
        $this->service->revert(1, 1);

        $this->assertFalse($this->live->isSet);
    }

    public function testAValueEditedSinceTheProposalIsNotOverwritten(): void
    {
        $this->propose('New');
        $this->live = new FieldValue('Edited', true);

        $result = $this->service->apply(1, 1);

        $this->assertSame('Edited', $this->live->value);
        $this->assertSame(ChangeStorage::SKIPPED, $result['changes'][0]['status']);
    }

    public function testRevertLeavesALaterEditAlone(): void
    {
        $this->propose('New');
        $this->service->apply(1, 1);
        $this->live = new FieldValue('Edited', true);

        $result = $this->service->revert(1, 1);

        $this->assertSame('Edited', $this->live->value);
        $this->assertSame('partly_reverted', $result['status']);
    }

    public function testABatchIsAppliedOnlyOnce(): void
    {
        $this->propose('New');
        $this->service->apply(1, 1);

        $this->expectException(LocalizedException::class);
        $this->service->apply(1, 1);
    }

    public function testAFailedWriteIsReported(): void
    {
        $this->propose('New');
        $this->writeError = new \RuntimeException('secret detail');

        $result = $this->service->apply(1, 1);

        $this->assertSame('failed', $result['status']);
        $this->assertStringNotContainsString('secret detail', $result['changes'][0]['message']);
    }

    public function testAnErrorAfterTheValueWasSavedStillCountsAsApplied(): void
    {
        $this->propose('New');
        $this->writeError = new \RuntimeException('indexer');
        $this->savesBeforeError = true;

        $result = $this->service->apply(1, 1);

        $this->assertSame('applied', $result['status']);
        $this->assertStringContainsString('later step failed', $result['changes'][0]['message']);

        $this->writeError = null;
        $this->service->revert(1, 1);
        $this->assertSame('Old', $this->live->value);
    }

    public function testApplyingNeedsThePermissionsOfTheChanges(): void
    {
        $this->propose('New');
        $this->isAllowed = false;

        try {
            $this->service->apply(2, 1);
            $this->fail('An admin without the permission must be refused.');
        } catch (AuthorizationException) {
            $this->assertSame('Old', $this->live->value);
            $this->assertSame('proposed', $this->batch['status']);
        }
    }

    public function testAnUnchangedValueMakesNoBatch(): void
    {
        $this->assertNull($this->propose('Old')['batch_id']);
    }

    public function testTheSameFieldTwiceIsRejected(): void
    {
        $result = $this->service->propose(1, $this->store, [$this->request('A'), $this->request('B')], 'test');

        $this->assertCount(1, $result['changes']);
        $this->assertCount(1, $result['rejected']);
    }

    public function testTooManyChangesAreRefused(): void
    {
        $this->expectException(InputException::class);
        $this->service->propose(1, $this->store, array_fill(0, 201, $this->request('A')), 'test');
    }

    private function propose(string $value): array
    {
        return $this->service->propose(1, $this->store, [$this->request($value)], 'test');
    }

    private function request(string $value): array
    {
        return ['entity_type' => 'product', 'reference' => ['id' => 5], 'field' => 'meta_title', 'value' => $value];
    }

    private function handler(): HandlerInterface
    {
        $handler = $this->createStub(HandlerInterface::class);
        $handler->method('getFields')->willReturn(['meta_title']);
        $handler->method('getAclResources')->willReturn(['some_resource']);
        $handler->method('resolveKey')->willReturn('5');
        $handler->method('getLabel')->willReturn('Bag');
        $handler->method('getWarnings')->willReturn([]);
        $handler->method('normalise')->willReturnArgument(2);
        $handler->method('read')->willReturnCallback(fn (): FieldValue => $this->live);
        $handler->method('write')->willReturnCallback(
            function (string $key, string $field, FieldValue $value): void {
                if ($this->writeError === null || $this->savesBeforeError) {
                    $this->live = $value;
                }
                if ($this->writeError !== null) {
                    throw $this->writeError;
                }
            }
        );

        return $handler;
    }

    private function storage(): ChangeStorage
    {
        $storage = $this->createStub(ChangeStorage::class);
        $storage->method('create')->willReturnCallback(function (array $batch, array $changes): int {
            $this->batch = $batch;
            foreach ($changes as $index => $change) {
                $this->changes[$index + 1] = $change + ['change_id' => $index + 1, 'message' => null];
            }

            return 1;
        });
        $storage->method('getBatch')->willReturnCallback(fn (): array => $this->batch);
        $storage->method('getChanges')->willReturnCallback(fn (): array => array_values($this->changes));
        $storage->method('claim')->willReturnCallback(function (int $id, string $from, string $to): bool {
            if ($this->batch['status'] !== $from) {
                return false;
            }
            $this->batch['status'] = $to;

            return true;
        });
        $storage->method('updateBatch')->willReturnCallback(function (int $id, array $data): void {
            $this->batch = array_merge($this->batch, $data);
        });
        $storage->method('updateChange')->willReturnCallback(
            function (int $id, string $status, ?string $message = null): void {
                $this->changes[$id] = ['status' => $status, 'message' => $message] + $this->changes[$id];
            }
        );

        return $storage;
    }
}
