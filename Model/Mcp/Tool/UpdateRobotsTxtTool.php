<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_update_robots_txt.
 */
class UpdateRobotsTxtTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_robots_txt';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Replaces the robots.txt instructions. They belong to the website, so every store view in it is affected. Read the current ones with seo_list_store_views first. Refuses rules that block the home page. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['instructions' => ['type' => 'string', 'description' => 'The complete rules, not only what is new.']];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['instructions'];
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
        return [[
            'entity_type' => 'robots_txt',
            'field' => 'instructions',
            'value' => $arguments['instructions'] ?? null,
        ]];
    }
}
