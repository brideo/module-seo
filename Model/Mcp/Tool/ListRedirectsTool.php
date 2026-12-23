<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Url\RedirectStorage;

/**
 * MCP tool: seo_list_redirects.
 */
class ListRedirectsTool extends AbstractTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param RedirectStorage $redirects
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly RedirectStorage $redirects
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_list_redirects';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Lists a store view\'s redirects, newest first, optionally only those with a text in either path.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['search' => ['type' => 'string', 'description' => 'Part of the old or new path.']]
            + $this->pagingProperties();
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        return ['store_code' => $store->getCode()] + $this->redirects->search(
            (int) $store->getId(),
            $this->optionalString($arguments, 'search'),
            $this->limit($arguments),
            $this->offset($arguments)
        );
    }
}
