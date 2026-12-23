<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_update_url_key.
 */
class UpdateUrlKeyTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_url_key';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Changes the address of products, categories or CMS pages and redirects the old address with a 301. Changing a category also changes everything below it. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['items' => ['type' => 'array', 'items' => $this->object([
            'entity_type' => ['type' => 'string', 'enum' => self::PAGE_TYPES],
            'id' => ['type' => 'integer'],
            'sku' => ['type' => 'string', 'description' => 'In place of a product ID.'],
            'identifier' => ['type' => 'string', 'description' => 'In place of a CMS page ID.'],
            'url_key' => ['type' => 'string', 'description' => 'Without suffix, such as "blue-shirt".'],
            'change_all_store_views' => [
                'type' => 'boolean',
                'description' => 'Must be true to change a CMS page that other store views show too.',
            ],
        ], ['entity_type', 'url_key'])]];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['items'];
    }

    /**
     * @inheritdoc
     */
    protected function aclResources(): array
    {
        return [self::ACL_EDIT_URLS];
    }

    /**
     * @inheritdoc
     */
    protected function requests(array $arguments): array
    {
        return array_map(static fn (array $item): array => [
            'entity_type' => $item['entity_type'] ?? null,
            'reference' => $item,
            'field' => 'url_key',
            'value' => $item['url_key'] ?? null,
        ], $this->rows($arguments, 'items'));
    }
}
