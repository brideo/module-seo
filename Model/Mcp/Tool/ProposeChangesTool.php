<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Framework\Exception\InputException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\ChangeService;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_propose_changes.
 */
class ProposeChangesTool extends AbstractTool
{
    private const ENTITY_TYPES = [...self::PAGE_TYPES, ...self::ELEMENT_TYPES, 'product_image'];

    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ChangeService $changeService
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly ChangeService $changeService
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_propose_changes';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Saves up to 200 changes for review and returns each old and new value with advice, without touching the store. '
            . 'Show the result to the user, then apply it with seo_apply_changes. Prefer this to the seo_update_ tools '
            . 'for more than a few changes.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return [
            'changes' => ['type' => 'array', 'items' => $this->object([
                'entity_type' => ['type' => 'string', 'enum' => self::ENTITY_TYPES],
                'id' => ['type' => 'integer', 'description' => 'ID of the entity.'],
                'sku' => ['type' => 'string', 'description' => 'In place of a product ID.'],
                'identifier' => ['type' => 'string', 'description' => 'In place of a CMS page or block ID.'],
                'image_id' => ['type' => 'integer', 'description' => 'For product_image, with the product ID or SKU.'],
                'field' => [
                    'type' => 'string',
                    'description' => 'Products, categories and CMS pages: meta_title, meta_description, meta_keywords, url_key, noindex, nofollow, '
                        . 'noarchive. Products also: name, short_description, description. Categories also: name, '
                        . 'description. CMS pages also: title, content_heading, content. '
                        . 'CMS blocks: title, content, is_active. Widgets: title, sort_order, parameters. Images: alt.',
                ],
                'value' => [
                    'type' => ['string', 'boolean', 'integer', 'object'],
                    'description' => 'True or false for noindex, is_active and the like; an object for parameters.',
                ],
                'use_default' => ['type' => 'boolean', 'description' => 'Remove the store view value instead.'],
                'change_all_store_views' => [
                    'type' => 'boolean',
                    'description' => 'Must be true to change a CMS page, block or widget that other store views show too.',
                ],
            ], ['entity_type', 'field'])],
            'note' => ['type' => 'string', 'description' => 'What the batch is for.'],
        ];
    }

    /**
     * @inheritdoc
     */
    protected function required(): array
    {
        return ['changes'];
    }

    /**
     * @inheritdoc
     */
    protected function isReadOnly(): bool
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $requests = [];
        foreach ($this->rows($arguments, 'changes') as $change) {
            if (!in_array($change['entity_type'] ?? null, self::ENTITY_TYPES, true)) {
                throw new InputException(__('"entity_type" must be one of: %1.', implode(', ', self::ENTITY_TYPES)));
            }
            $requests[] = ['reference' => $change]
                + array_intersect_key($change, array_flip(['entity_type', 'field', 'value', 'use_default']));
        }

        return $this->changeService->propose(
            $adminUserId,
            $store,
            $requests,
            $this->getName(),
            $this->optionalString($arguments, 'note')
        );
    }
}
