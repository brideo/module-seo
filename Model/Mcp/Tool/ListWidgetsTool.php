<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\ResourceModel\ContentElements;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_list_widgets.
 */
class ListWidgetsTool extends AbstractTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ContentElements $contentElements
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly ContentElements $contentElements
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_list_widgets';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Lists the widgets under Content > Widgets for a store view, with their parameters and where they are shown. Widgets placed inside the text of a page or block are part of that content instead.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['search' => ['type' => 'string', 'description' => 'Text in the title, type or parameters.']]
            + $this->pagingProperties();
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        return ['store_code' => $store->getCode()] + $this->contentElements->getWidgets(
            $store,
            $this->optionalString($arguments, 'search'),
            $this->limit($arguments),
            $this->offset($arguments)
        );
    }
}
