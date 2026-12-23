<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_delete_redirect.
 */
class DeleteRedirectTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_delete_redirect';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Deletes redirects. Their old addresses then show "not found". Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['request_paths' => ['type' => 'array', 'items' => ['type' => 'string']]];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['request_paths'];
    }

    /**
     * @inheritdoc
     */
    protected function aclResources(): array
    {
        return [self::ACL_EDIT_URLS];
    }

    /**
     * @inheritdoc
     */
    protected function requests(array $arguments): array
    {
        return array_map(static fn (mixed $path): array => [
            'entity_type' => 'redirect',
            'reference' => ['request_path' => $path],
            'field' => 'redirect',
            'value' => null,
        ], array_values((array) ($arguments['request_paths'] ?? [])));
    }
}
