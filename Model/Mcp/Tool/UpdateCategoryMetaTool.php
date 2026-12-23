<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_category_meta.
 */
class UpdateCategoryMetaTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_category_meta';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets meta title, description and keywords of categories in one store view. Recorded, and can be undone with seo_revert_changes.';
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
        return $this->metaFields();
    }
}
