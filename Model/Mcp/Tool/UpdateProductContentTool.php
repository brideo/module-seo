<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_product_content.
 */
class UpdateProductContentTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_product_content';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the name, short description and description of products in one store view. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return 'product';
    }

    /**
     * @inheritdoc
     */
    protected function fields(): array
    {
        return [
            'name' => ['type' => 'string'],
            'short_description' => ['type' => 'string', 'description' => 'HTML allowed.'],
            'description' => ['type' => 'string', 'description' => 'HTML allowed. Replaces the whole description.'],
        ];
    }
}
