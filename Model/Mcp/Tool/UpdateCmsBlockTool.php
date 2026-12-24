<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_cms_block.
 */
class UpdateCmsBlockTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_cms_block';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the title, content and status of CMS blocks. Read the current content with seo_get_entity first, and keep '
            . 'its {{widget}}, {{block}} and {{media}} directives. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return 'cms_block';
    }

    /**
     * @inheritdoc
     */
    protected function fields(): array
    {
        return [
            'title' => ['type' => 'string', 'description' => 'Only shown in the admin.'],
            'content' => ['type' => 'string', 'description' => 'HTML allowed. Replaces the whole content.'],
            'is_active' => ['type' => 'boolean', 'description' => 'False hides the block everywhere.'],
        ];
    }
}
