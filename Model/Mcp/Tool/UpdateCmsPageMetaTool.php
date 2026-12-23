<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_cms_page_meta.
 */
class UpdateCmsPageMetaTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_cms_page_meta';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets meta title, description and keywords of CMS pages. Recorded, and can be undone with seo_revert_changes.';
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
        return $this->metaFields();
    }
}
