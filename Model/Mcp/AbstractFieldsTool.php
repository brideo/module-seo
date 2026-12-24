<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp;

use Magento\Framework\Exception\InputException;

/**
 * Base for tools that set several fields of one kind of entity.
 */
abstract class AbstractFieldsTool extends AbstractChangeTool
{
    private const REFERENCES = [
        'product' => [
            'id' => ['type' => 'integer', 'description' => 'Product ID; or give "sku".'],
            'sku' => ['type' => 'string'],
        ],
        'category' => [
            'id' => ['type' => 'integer', 'description' => 'Category ID.'],
        ],
        'cms_page' => [
            'id' => ['type' => 'integer', 'description' => 'CMS page ID; or give "identifier".'],
            'identifier' => ['type' => 'string'],
            'change_all_store_views' => [
                'type' => 'boolean',
                'description' => 'Must be true to change a page that other store views show too.',
            ],
        ],
        'cms_block' => [
            'id' => ['type' => 'integer', 'description' => 'CMS block ID; or give "identifier".'],
            'identifier' => ['type' => 'string'],
            'change_all_store_views' => [
                'type' => 'boolean',
                'description' => 'Must be true to change a block that other store views show too.',
            ],
        ],
        'widget' => [
            'id' => ['type' => 'integer', 'description' => 'Widget ID; see seo_list_widgets.'],
            'change_all_store_views' => [
                'type' => 'boolean',
                'description' => 'Must be true to change a widget that other store views show too.',
            ],
        ],
    ];

    /**
     * Entity type the tool changes.
     *
     * @return string
     */
    abstract protected function entityType(): string;

    /**
     * Fields it can set, as JSON schema properties.
     *
     * @return array<string, array>
     */
    abstract protected function fields(): array;

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return ['items' => [
            'type' => 'array',
            'description' => 'What to change. Only the fields given are touched.',
            'items' => $this->object(self::REFERENCES[$this->entityType()] + $this->fields()),
        ]];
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
    protected function requests(array $arguments): array
    {
        $references = self::REFERENCES[$this->entityType()];
        $fields = $this->fields();
        $requests = [];
        foreach ($this->rows($arguments, 'items') as $item) {
            $unknown = array_diff_key($item, $references, $fields);
            if ($unknown) {
                throw new InputException(__(
                    'This tool cannot set "%1". It can set: %2.',
                    implode('", "', array_keys($unknown)),
                    implode(', ', array_keys($fields))
                ));
            }
            foreach (array_intersect_key($item, $fields) as $field => $value) {
                $requests[] = [
                    'entity_type' => $this->entityType(),
                    'reference' => array_intersect_key($item, $references),
                    'field' => $field,
                    'value' => $value,
                ];
            }
        }

        return $requests;
    }

    /**
     * Schema of the three metadata fields.
     *
     * @return array<string, array>
     */
    protected function metaFields(): array
    {
        return [
            'meta_title' => ['type' => 'string', 'description' => 'Aim for 30 to 60 characters.'],
            'meta_description' => ['type' => 'string', 'description' => 'Aim for 70 to 160 characters.'],
            'meta_keywords' => ['type' => 'string', 'description' => 'Google ignores these.'],
        ];
    }
}
