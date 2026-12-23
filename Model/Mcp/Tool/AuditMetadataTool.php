<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Audit\MetadataAudit;
use UpturnStudio\Seo\Model\Mcp\AbstractAuditTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_audit_metadata.
 */
class AuditMetadataTool extends AbstractAuditTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param MetadataAudit $audit
     */
    public function __construct(ToolGuard $guard, StoreResolver $storeResolver, MetadataAudit $audit)
    {
        parent::__construct($guard, $storeResolver, $audit);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_audit_metadata';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Finds missing, duplicate, too long and too short meta titles and descriptions of the pages a store view shows. Start here to improve metadata, then use seo_propose_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function issues(): array
    {
        return [
            'missing_title',
            'missing_description',
            'duplicate_title',
            'duplicate_description',
            'long_title',
            'short_title',
            'long_description',
            'short_description',
        ];
    }
}
