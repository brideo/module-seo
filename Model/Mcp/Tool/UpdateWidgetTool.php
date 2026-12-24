<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use UpturnStudio\Seo\Model\Mcp\AbstractFieldsTool;

/**
 * MCP tool: seo_update_widget.
 */
class UpdateWidgetTool extends AbstractFieldsTool
{
    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_update_widget';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Sets the title, order and parameters of widgets under Content > Widgets, without moving them. '
            . 'Recorded, and can be undone with seo_revert_changes.';
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return 'widget';
    }

    /**
     * @inheritdoc
     */
    protected function fields(): array
    {
        return [
            'title' => ['type' => 'string', 'description' => 'Only shown in the admin.'],
            'sort_order' => ['type' => 'integer', 'description' => 'Order within the same container.'],
            'parameters' => [
                'type' => 'object',
                'description' => 'Parameters to change, such as title, block_id or products_count. Others are kept.',
            ],
        ];
    }
}
