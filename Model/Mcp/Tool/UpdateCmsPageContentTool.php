<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_cms_page_content.
 */
class UpdateCmsPageContentTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_cms_page_content';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the title, heading and content of CMS pages. Read the current content with seo_get_entity first. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return 'cms_page';
    }

    /**
     * @inheritdoc
     */
    protected function fields(): array
    {
        return [
            'title' => ['type' => 'string'],
            'content_heading' => ['type' => 'string'],
            'content' => ['type' => 'string', 'description' => 'HTML allowed. Replaces the whole content.'],
        ];
    }
}
