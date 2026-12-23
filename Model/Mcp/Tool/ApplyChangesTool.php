<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Framework\Exception\InputException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\ChangeService;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_apply_changes.
 */
class ApplyChangesTool extends AbstractTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ChangeService $changeService
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly ChangeService $changeService
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_apply_changes';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Applies a batch from seo_propose_changes. A value that was changed since the proposal is skipped, not overwritten. '
            . 'Only call this after the user has approved the batch.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['batch_id' => ['type' => 'integer']];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['batch_id'];
    }

    /**
     * Which permissions a batch needs depends on what is in it, so the change service checks them.
     *
     * @return string[]
     */
    protected function aclResources(): array
    {
        return [self::ACL_READ];
    }

    /**
     * @inheritdoc
     */
    protected function changesData(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $batchId = $this->optionalInt($arguments, 'batch_id');
        if ($batchId === null) {
            throw new InputException(__('"batch_id" is required.'));
        }
        if ($this->changeService->describe($batchId)['store_code'] !== $store->getCode()) {
            throw new InputException(__('Batch %1 belongs to another store view.', $batchId));
        }

        return $this->changeService->apply($adminUserId, $batchId);
    }
}
