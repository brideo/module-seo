<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\IndexabilityAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_indexability.
 */
class AuditIndexabilityTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param IndexabilityAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, IndexabilityAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_indexability';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds settings that contradict each other about indexing: noindex pages in the sitemap or blocked by robots.txt, wanted pages blocked by robots.txt, canonical tags off, and a missing or old sitemap.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'whole_store_noindex',
            'indexable_page_blocked_by_robots_txt',
            'noindex_page_blocked_by_robots_txt',
            'noindex_page_in_sitemap',
            'page_without_url_rewrite',
            'product_canonical_tag_off',
            'category_canonical_tag_off',
            'robots_txt_file_overrides_settings',
            'robots_txt_empty',
            'sitemap_missing',
            'sitemap_old',
        ];
    }
}
