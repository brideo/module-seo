<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_save_redirect.
 */
class SaveRedirectTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_save_redirect';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Creates redirects, or replaces the ones at the same path. Refuses loops and paths where a live page is. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['redirects' => ['type' => 'array', 'items' => $this->object([
            'request_path' => ['type' => 'string', 'description' => 'The old path, such as "old-page.html".'],
            'target_path' => ['type' => 'string', 'description' => 'A path in this store view, or a full address.'],
            'redirect_type' => ['type' => 'integer', 'enum' => [301, 302], 'description' => 'Default 301, permanent.'],
            'description' => ['type' => 'string', 'description' => 'A note for admins.'],
        ], ['request_path', 'target_path'])]];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['redirects'];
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
        return array_map(static fn (array $redirect): array => [
            'entity_type' => 'redirect',
            'reference' => ['request_path' => $redirect['request_path'] ?? null],
            'field' => 'redirect',
            'value' => $redirect,
        ], $this->rows($arguments, 'redirects'));
    }
}
