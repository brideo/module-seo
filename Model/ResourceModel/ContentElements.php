<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Store\Api\Data\StoreInterface;

/**
 * Lists the CMS blocks and widgets of a store view.
 */
class ContentElements
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * CMS blocks, active or not.
     *
     * @param StoreInterface $store
     * @param string|null $search Part of the identifier, title or content
     * @param int $limit
     * @param int $offset
     * @return array{total: int, blocks: array[]}
     */
    public function getBlocks(StoreInterface $store, ?string $search, int $limit, int $offset): array
    {
        $connection = $this->resource->getConnection();
        $inStore = $connection->select()
            ->from(['s' => $this->resource->getTableName('cms_block_store')], [new \Zend_Db_Expr('1')])
            ->where('s.block_id = b.block_id')
            ->where('s.store_id IN (?)', [0, (int) $store->getId()]);
        $select = $connection->select()
            ->from(
                ['b' => $this->resource->getTableName('cms_block')],
                [
                    'id' => 'block_id',
                    'identifier',
                    'title',
                    'is_active',
                    'content_length' => new \Zend_Db_Expr('CHAR_LENGTH(b.content)'),
                ]
            )
            ->where('EXISTS (?)', $inStore);
        $this->search($select, ['b.identifier', 'b.title', 'b.content'], $search);

        $blocks = [];
        foreach ($connection->fetchAll((clone $select)->order('b.block_id ASC')->limit($limit, $offset)) as $row) {
            $blocks[] = [
                'id' => (int) $row['id'],
                'identifier' => $row['identifier'],
                'title' => $row['title'],
                'is_active' => (bool) $row['is_active'],
                'content_length' => (int) $row['content_length'],
            ];
        }

        return ['total' => $this->count($select), 'blocks' => $blocks];
    }

    /**
     * Widgets, with the places each is shown in.
     *
     * @param StoreInterface $store
     * @param string|null $search Part of the title, type or parameters
     * @param int $limit
     * @param int $offset
     * @return array{total: int, widgets: array[]}
     */
    public function getWidgets(StoreInterface $store, ?string $search, int $limit, int $offset): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['w' => $this->resource->getTableName('widget_instance')])
            ->where('FIND_IN_SET(0, w.store_ids) OR FIND_IN_SET(?, w.store_ids)', (int) $store->getId());
        $this->search($select, ['w.title', 'w.instance_type', 'w.widget_parameters'], $search);

        $widgets = [];
        foreach ($connection->fetchAll((clone $select)->order('w.instance_id ASC')->limit($limit, $offset)) as $row) {
            $widgets[(int) $row['instance_id']] = [
                'id' => (int) $row['instance_id'],
                'title' => $row['title'],
                'type' => $row['instance_type'],
                'sort_order' => (int) $row['sort_order'],
                'parameters' => json_decode((string) $row['widget_parameters'], true) ?: (object) [],
                'shown_in' => [],
            ];
        }
        if ($widgets) {
            $places = $connection->select()
                ->from($this->resource->getTableName('widget_instance_page'))
                ->where('instance_id IN (?)', array_keys($widgets));
            foreach ($connection->fetchAll($places) as $place) {
                $widgets[(int) $place['instance_id']]['shown_in'][] = array_filter([
                    'pages' => $place['page_group'],
                    'layout_handle' => $place['layout_handle'],
                    'container' => $place['block_reference'],
                    'only_ids' => $place['entities'],
                ]);
            }
        }

        return ['total' => $this->count($select), 'widgets' => array_values($widgets)];
    }

    /**
     * Only keep rows with a text in one of the columns.
     *
     * @param Select $select
     * @param string[] $columns
     * @param string|null $search
     * @return void
     */
    private function search(Select $select, array $columns, ?string $search): void
    {
        if ($search === null || $search === '') {
            return;
        }
        $like = $this->resource->getConnection()->quote('%' . addcslashes($search, '\\%_') . '%');
        $select->where(implode(' LIKE ' . $like . ' OR ', $columns) . ' LIKE ' . $like);
    }

    /**
     * How many rows there are in all.
     *
     * @param Select $select
     * @return int
     */
    private function count(Select $select): int
    {
        $count = (clone $select)->reset(Select::COLUMNS)->columns([new \Zend_Db_Expr('COUNT(*)')]);

        return (int) $this->resource->getConnection()->fetchOne($count);
    }
}
