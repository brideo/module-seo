<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_reset_to_default.
 */
class ResetToDefaultTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_reset_to_default';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Removes a store view\'s own values so the default ones apply again. For products, categories and product images; CMS pages have no values per store view. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['items' => ['type' => 'array', 'items' => $this->object([
            'entity_type' => ['type' => 'string', 'enum' => ['product', 'category', 'product_image']],
            'id' => ['type' => 'integer', 'description' => 'Product or category ID.'],
            'sku' => ['type' => 'string', 'description' => 'In place of a product ID.'],
            'image_id' => ['type' => 'integer', 'description' => 'For product_image.'],
            'fields' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => 'Such as meta_title or description; "alt" for product_image.',
            ],
        ], ['entity_type', 'fields'])]];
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
        return [self::ACL_EDIT];
    }

    /**
     * @inheritdoc
     */
    protected function requests(array $arguments): array
    {
        $requests = [];
        foreach ($this->rows($arguments, 'items') as $item) {
            foreach ((array) ($item['fields'] ?? []) as $field) {
                $requests[] = [
                    'entity_type' => $item['entity_type'] ?? null,
                    'reference' => $item,
                    'field' => $field,
                    'use_default' => true,
                ];
            }
        }

        return $requests;
    }
}
