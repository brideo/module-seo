<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_update_image_alt.
 */
class UpdateImageAltTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_image_alt';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the alt text of product images in one store view. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['items' => ['type' => 'array', 'items' => $this->object([
            'id' => ['type' => 'integer', 'description' => 'Product ID; or give "sku".'],
            'sku' => ['type' => 'string'],
            'image_id' => ['type' => 'integer', 'description' => 'From seo_audit_images or seo_get_entity.'],
            'alt' => ['type' => 'string', 'description' => 'What the image shows, up to about 125 characters.'],
        ], ['image_id', 'alt'])]];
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
        return array_map(static fn (array $item): array => [
            'entity_type' => 'product_image',
            'reference' => $item,
            'field' => 'alt',
            'value' => $item['alt'] ?? null,
        ], $this->rows($arguments, 'items'));
    }
}
