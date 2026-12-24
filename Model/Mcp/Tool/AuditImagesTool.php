<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\ImageAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_images.
 */
class AuditImagesTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ImageAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, ImageAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_images';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds product gallery images, and images in descriptions and CMS content, without alt text. Fix gallery images with seo_update_image_alt.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'gallery_image_without_alt',
            'content_image_without_alt',
        ];
    }

    /**
     * @inheritdoc
     */
    protected function entityTypes(): array
    {
        return [...self::PAGE_TYPES, 'cms_block'];
    }
}
