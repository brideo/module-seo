<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\ResourceModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Cms\Helper\Page as CmsPageHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;

/**
 * Streams the pages a store view shows to visitors, with the fields an audit asks for.
 *
 * Reads tables rather than models, so a large catalogue does not have to fit in memory.
 */
class PageSource
{
    /**
     * @param ResourceConnection $resource
     * @param AttributeValues $attributeValues
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AttributeValues $attributeValues,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Visible pages, or active CMS blocks, of one type.
     *
     * Fields are attribute codes for products and categories, and column names for CMS pages and blocks. A field the store
     * does not have comes back as null.
     *
     * @param string $type
     * @param StoreInterface $store
     * @param string[] $fields
     * @return \Generator<int, array>
     */
    public function getPages(string $type, StoreInterface $store, array $fields): \Generator
    {
        $select = match ($type) {
            HandlerPool::PRODUCT => $this->products($store, $fields),
            HandlerPool::CATEGORY => $this->categories($store, $fields),
            HandlerPool::CMS_BLOCK => $this->cmsBlocks($store, $fields),
            default => $this->cmsPages($store, $fields),
        };

        $statement = $this->resource->getConnection()->query($select);
        while ($row = $statement->fetch()) {
            $row['entity_type'] = $type;
            $row['id'] = (int) $row['id'];
            yield $row + array_fill_keys($fields, null);
        }
    }

    /**
     * Paths of a type's pages by entity ID.
     *
     * @param string $type
     * @param StoreInterface $store
     * @param int[] $ids Empty for all
     * @return array<int, string>
     */
    public function getPaths(string $type, StoreInterface $store, array $ids = []): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('url_rewrite'), ['entity_id', 'request_path'])
            ->where('entity_type = ?', $type === HandlerPool::CMS_PAGE ? 'cms-page' : $type)
            ->where('store_id = ?', (int) $store->getId())
            ->where('redirect_type = 0')
            ->where('metadata IS NULL')
            ->order('url_rewrite_id DESC');
        if ($ids) {
            $select->where('entity_id IN (?)', $ids);
        }
        $paths = $connection->fetchPairs($select);

        if ($type === HandlerPool::CMS_PAGE) {
            $home = $this->configuredPage(CmsPageHelper::XML_PATH_HOME_PAGE, $store);
            foreach ($paths as $id => $path) {
                if ($path === $home) {
                    $paths[$id] = '';
                }
            }
        }

        return $paths;
    }

    /**
     * Visible products that are in no category of the store view.
     *
     * @param StoreInterface $store
     * @return \Generator<int, array>
     */
    public function getProductsWithoutCategory(StoreInterface $store): \Generator
    {
        $connection = $this->resource->getConnection();
        $inStore = $connection->select()
            ->from(['cp' => $this->resource->getTableName('catalog_category_product')], [new \Zend_Db_Expr('1')])
            ->join(['c' => $this->resource->getTableName('catalog_category_entity')], 'c.entity_id = cp.category_id', [])
            ->where('cp.product_id = e.entity_id')
            ->where('c.path LIKE ?', '1/' . (int) $store->getRootCategoryId() . '/%');
        $select = $this->products($store, ['name'])->where('NOT EXISTS (?)', $inStore);

        $statement = $connection->query($select);
        while ($row = $statement->fetch()) {
            yield ['entity_type' => HandlerPool::PRODUCT] + $row;
        }
    }

    /**
     * Gallery images of visible products that have no alt text in the store view.
     *
     * @param StoreInterface $store
     * @return \Generator<int, array>
     */
    public function getImagesWithoutLabel(StoreInterface $store): \Generator
    {
        $storeId = (int) $store->getId();
        $values = $this->resource->getTableName('catalog_product_entity_media_gallery_value');
        $select = $this->products($store, ['name'])
            ->join(
                ['ge' => $this->resource->getTableName('catalog_product_entity_media_gallery_value_to_entity')],
                'ge.entity_id = e.entity_id',
                []
            )
            ->join(
                ['g' => $this->resource->getTableName('catalog_product_entity_media_gallery')],
                "g.value_id = ge.value_id AND g.media_type = 'image'",
                ['image_id' => 'value_id', 'file' => 'value']
            )
            ->joinLeft(
                ['gs' => $values],
                'gs.value_id = g.value_id AND gs.entity_id = e.entity_id AND gs.store_id = ' . $storeId,
                []
            )
            ->joinLeft(
                ['gd' => $values],
                'gd.value_id = g.value_id AND gd.entity_id = e.entity_id AND gd.store_id = 0',
                []
            )
            ->where("COALESCE(gs.label, gd.label, '') = ''")
            ->where('COALESCE(gs.disabled, gd.disabled, 0) = 0')
            ->where('g.disabled = 0');

        $statement = $this->resource->getConnection()->query($select);
        while ($row = $statement->fetch()) {
            yield $row;
        }
    }

    /**
     * Every redirect of a store view.
     *
     * @param StoreInterface $store
     * @return array<string, string> Target path by request path
     */
    public function getRedirects(StoreInterface $store): array
    {
        $connection = $this->resource->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName('url_rewrite'), ['request_path', 'target_path'])
                ->where('store_id = ?', (int) $store->getId())
                ->where('redirect_type > 0')
        );
    }

    /**
     * What answers at each of these paths. Paths nothing answers at are left out.
     *
     * @param StoreInterface $store
     * @param string[] $paths
     * @return array<string, int> Redirect type by path; 0 is a page
     */
    public function lookUpPaths(StoreInterface $store, array $paths): array
    {
        $connection = $this->resource->getConnection();
        $found = [];
        foreach (array_chunk(array_values(array_unique($paths)), 1000) as $chunk) {
            $select = $connection->select()
                ->from($this->resource->getTableName('url_rewrite'), ['request_path', 'redirect_type'])
                ->where('store_id = ?', (int) $store->getId())
                ->where('request_path IN (?)', $chunk);
            $found += array_map('intval', $connection->fetchPairs($select));
        }

        return $found;
    }

    /**
     * Whether an entity still exists.
     *
     * @param string $type
     * @param int $id
     * @return bool
     */
    public function entityExists(string $type, int $id): bool
    {
        [$table, $column] = match ($type) {
            HandlerPool::PRODUCT => ['catalog_product_entity', 'entity_id'],
            HandlerPool::CATEGORY => ['catalog_category_entity', 'entity_id'],
            default => ['cms_page', 'page_id'],
        };
        $connection = $this->resource->getConnection();

        return (bool) $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName($table), [$column])->where($column . ' = ?', $id)
        );
    }

    /**
     * Enabled products of the store's website that are visible on their own.
     *
     * @param StoreInterface $store
     * @param string[] $fields
     * @return Select
     */
    private function products(StoreInterface $store, array $fields): Select
    {
        $select = $this->resource->getConnection()->select()
            ->from(['e' => $this->resource->getTableName('catalog_product_entity')], ['id' => 'entity_id', 'sku'])
            ->join(
                ['w' => $this->resource->getTableName('catalog_product_website')],
                'w.product_id = e.entity_id AND w.website_id = ' . (int) $store->getWebsiteId(),
                []
            )
            ->order('e.entity_id ASC');
        $select->where($this->join($select, Product::ENTITY, 'status', $store) . ' = ?', Status::STATUS_ENABLED);
        $select->where(
            $this->join($select, Product::ENTITY, 'visibility', $store) . ' IN (?)',
            [Visibility::VISIBILITY_IN_CATALOG, Visibility::VISIBILITY_IN_SEARCH, Visibility::VISIBILITY_BOTH]
        );
        $this->addFields($select, Product::ENTITY, $fields, $store);

        return $select;
    }

    /**
     * Active categories below the store's root.
     *
     * @param StoreInterface $store
     * @param string[] $fields
     * @return Select
     */
    private function categories(StoreInterface $store, array $fields): Select
    {
        $select = $this->resource->getConnection()->select()
            ->from(['e' => $this->resource->getTableName('catalog_category_entity')], ['id' => 'entity_id'])
            ->where('e.path LIKE ?', '1/' . (int) $store->getRootCategoryId() . '/%')
            ->order('e.entity_id ASC');
        $select->where($this->join($select, Category::ENTITY, 'is_active', $store) . ' = 1');
        $this->addFields($select, Category::ENTITY, $fields, $store);

        return $select;
    }

    /**
     * Active CMS pages, without the ones that only exist for errors.
     *
     * @param StoreInterface $store
     * @param string[] $fields
     * @return Select
     */
    private function cmsPages(StoreInterface $store, array $fields): Select
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('cms_page');
        $columns = array_intersect($fields, array_keys($connection->describeTable($table)));

        return $connection->select()
            ->distinct()
            ->from(['e' => $table], ['id' => 'page_id', 'identifier'] + array_combine($columns, $columns))
            ->join(
                ['s' => $this->resource->getTableName('cms_page_store')],
                's.page_id = e.page_id',
                []
            )
            ->where('s.store_id IN (?)', [0, (int) $store->getId()])
            ->where('e.is_active = 1')
            ->where('e.identifier NOT IN (?)', [
                $this->configuredPage(CmsPageHelper::XML_PATH_NO_ROUTE_PAGE, $store),
                $this->configuredPage(CmsPageHelper::XML_PATH_NO_COOKIES_PAGE, $store),
            ])
            ->order('e.page_id ASC');
    }

    /**
     * Active CMS blocks.
     *
     * @param StoreInterface $store
     * @param string[] $fields
     * @return Select
     */
    private function cmsBlocks(StoreInterface $store, array $fields): Select
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('cms_block');
        $columns = array_intersect($fields, array_keys($connection->describeTable($table)));

        return $connection->select()
            ->distinct()
            ->from(['e' => $table], ['id' => 'block_id', 'identifier'] + array_combine($columns, $columns))
            ->join(['s' => $this->resource->getTableName('cms_block_store')], 's.block_id = e.block_id', [])
            ->where('s.store_id IN (?)', [0, (int) $store->getId()])
            ->where('e.is_active = 1')
            ->order('e.block_id ASC');
    }

    /**
     * Select the store view's value of each attribute.
     *
     * @param Select $select
     * @param string $entityType
     * @param string[] $fields
     * @param StoreInterface $store
     * @return void
     */
    private function addFields(Select $select, string $entityType, array $fields, StoreInterface $store): void
    {
        foreach ($fields as $code) {
            if ($this->attributeValues->hasAttribute($entityType, $code)) {
                $select->columns([$code => new \Zend_Db_Expr($this->join($select, $entityType, $code, $store))]);
            }
        }
    }

    /**
     * Join an attribute's store view and default values.
     *
     * @param Select $select
     * @param string $entityType
     * @param string $code
     * @param StoreInterface $store
     * @return string SQL for the value that applies
     */
    private function join(Select $select, string $entityType, string $code, StoreInterface $store): string
    {
        $attribute = $this->attributeValues->attribute($entityType, $code);
        $linkField = $attribute->getEntity()->getLinkField();
        foreach (['s_' . $code => (int) $store->getId(), 'd_' . $code => 0] as $alias => $storeId) {
            $select->joinLeft(
                [$alias => $attribute->getBackendTable()],
                sprintf(
                    '%1$s.%2$s = e.%2$s AND %1$s.attribute_id = %3$d AND %1$s.store_id = %4$d',
                    $alias,
                    $linkField,
                    (int) $attribute->getAttributeId(),
                    $storeId
                ),
                []
            );
        }

        return sprintf('COALESCE(s_%1$s.value, d_%1$s.value)', $code);
    }

    /**
     * Identifier of a CMS page chosen in configuration.
     *
     * @param string $path
     * @param StoreInterface $store
     * @return string
     */
    private function configuredPage(string $path, StoreInterface $store): string
    {
        $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store->getId());

        return explode('|', $value)[0];
    }
}
