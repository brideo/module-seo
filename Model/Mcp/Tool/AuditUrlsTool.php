<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\UrlAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_urls.
 */
class AuditUrlsTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param UrlAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, UrlAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_urls';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds redirects that go through other redirects, loop, or end at a page that does not exist. Fix them with seo_save_redirect and seo_delete_redirect.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'redirect_loop',
            'redirect_to_missing_page',
            'redirect_chain',
        ];
    }

    /**
     * @inheritdoc
     */
    protected function hasEntityTypes(): bool
    {
        return false;
    }
}
