<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\ContentAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_content.
 */
class AuditContentTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ContentAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, ContentAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_content';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds products and categories whose description, and CMS pages whose content, is missing, thin or the same as another page.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'missing_content',
            'thin_content',
            'duplicate_content',
        ];
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return parent::properties() + [
            'min_words' => ['type' => 'integer', 'description' => 'Fewer words than this is thin. Default 50.'],
        ];
    }

    /**
     * @inheritdoc
     */
    protected function options(array $arguments): array
    {
        return array_filter(['min_words' => $this->optionalInt($arguments, 'min_words')]);
    }
}
