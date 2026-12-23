<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractChangeTool;

/**
 * MCP tool: seo_set_robots_meta.
 */
class SetRobotsMetaTool extends AbstractChangeTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_set_robots_meta';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets noindex, nofollow and noarchive on products, categories or CMS pages. Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['items' => ['type' => 'array', 'items' => $this->object([
            'entity_type' => ['type' => 'string', 'enum' => self::PAGE_TYPES],
            'id' => ['type' => 'integer'],
            'sku' => ['type' => 'string', 'description' => 'In place of a product ID.'],
            'identifier' => ['type' => 'string', 'description' => 'In place of a CMS page ID.'],
            'noindex' => ['type' => 'boolean', 'description' => 'True keeps the page out of search results.'],
            'nofollow' => ['type' => 'boolean'],
            'noarchive' => ['type' => 'boolean'],
            'change_all_store_views' => [
                'type' => 'boolean',
                'description' => 'Must be true to change a CMS page that other store views show too.',
            ],
        ], ['entity_type'])]];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['items'];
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
        $requests = [];
        foreach ($this->rows($arguments, 'items') as $item) {
            foreach (array_intersect_key($item, ['noindex' => 1, 'nofollow' => 1, 'noarchive' => 1]) as $field => $value) {
                $requests[] = [
                    'entity_type' => $item['entity_type'] ?? null,
                    'reference' => $item,
                    'field' => $field,
                    'value' => $value,
                ];
            }
        }

        return $requests;
    }
}
