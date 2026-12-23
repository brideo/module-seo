<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\ChangeService;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * Base for tools that change the store at once. What they do is recorded and can be reverted like any batch.
 */
abstract class AbstractChangeTool extends AbstractTool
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
     * Turn the arguments into change requests.
     *
     * @param array $arguments
     * @return array[]
     */
    abstract protected function requests(array $arguments): array;

    /**
     * @inheritdoc
     */
    protected function aclResources(): array
    {
        return [self::ACL_EDIT];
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
        return $this->changeService->change($adminUserId, $store, $this->requests($arguments), $this->getName());
    }
}
