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
 * MCP tool: seo_list_changes.
 */
class ListChangesTool extends AbstractTool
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
        return 'seo_list_changes';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Lists batches of SEO changes in a store view, newest first, with who made them and when. '
            . 'Give a batch_id for the full old and new values of one batch.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return [
            'batch_id' => ['type' => 'integer'],
            'status' => ['type' => 'string', 'enum' => ChangeService::STATUSES],
        ] + $this->pagingProperties();
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $batchId = $this->optionalInt($arguments, 'batch_id');
        if ($batchId === null) {
            return ['store_code' => $store->getCode(), 'batches' => $this->changeService->list(
                (int) $store->getId(),
                $this->optionalString($arguments, 'status'),
                $this->limit($arguments),
                $this->offset($arguments)
            )];
        }
        $batch = $this->changeService->describe($batchId, true);
        if ($batch['store_code'] !== $store->getCode()) {
            throw new InputException(__('Batch %1 belongs to another store view.', $batchId));
        }

        return $batch;
    }
}
