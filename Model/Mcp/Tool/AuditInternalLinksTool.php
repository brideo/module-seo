<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\LinkAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_internal_links.
 */
class AuditInternalLinksTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param LinkAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, LinkAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_internal_links';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds broken links, and links to redirects, in descriptions and CMS content, and visible products that are in no category.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'broken_link',
            'link_to_redirect',
            'product_in_no_category',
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
