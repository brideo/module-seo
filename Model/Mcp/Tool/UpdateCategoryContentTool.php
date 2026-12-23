<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_category_content.
 */
class UpdateCategoryContentTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_category_content';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the name and description of categories in one store view. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return 'category';
    }

    /**
     * @inheritdoc
     */
    protected function fields(): array
    {
        return [
            'name' => ['type' => 'string'],
            'description' => ['type' => 'string', 'description' => 'HTML allowed. Replaces the whole description.'],
        ];
    }
}
