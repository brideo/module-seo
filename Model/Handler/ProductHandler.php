<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\ActionFactory;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogUrlRewrite\Model\Products\AppendUrlRewritesToProducts;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\CacheCleaner;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\ResourceModel\AttributeValues;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\LengthAdvice;
use UpturnStudio\Seo\Model\Text\ValueValidator;
use UpturnStudio\Seo\Model\Url\UrlKeyFormatter;

/**
 * SEO fields of products.
 */
class ProductHandler extends AbstractCatalogHandler
{
    private const ATTRIBUTES = [
        'meta_title' => 'meta_title',
        'meta_description' => 'meta_description',
        'meta_keywords' => 'meta_keyword',
        'name' => 'name',
        'short_description' => 'short_description',
        'description' => 'description',
        'url_key' => 'url_key',
        'noindex' => 'no_index',
        'nofollow' => 'no_follow',
        'noarchive' => 'no_archive',
    ];

    /**
     * @param AttributeValues $attributeValues
     * @param StoreResolver $storeResolver
     * @param ValueValidator $validator
     * @param LengthAdvice $lengthAdvice
     * @param UrlKeyFormatter $urlKeyFormatter
     * @param ProductRepositoryInterface $productRepository
     * @param ProductResource $productResource
     * @param ActionFactory $actionFactory
     * @param AppendUrlRewritesToProducts $urlRewrites
     * @param ResourceConnection $resource
     * @param CacheCleaner $cacheCleaner
     */
    public function __construct(
        AttributeValues $attributeValues,
        StoreResolver $storeResolver,
        ValueValidator $validator,
        LengthAdvice $lengthAdvice,
        UrlKeyFormatter $urlKeyFormatter,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductResource $productResource,
        private readonly ActionFactory $actionFactory,
        private readonly AppendUrlRewritesToProducts $urlRewrites,
        private readonly ResourceConnection $resource,
        private readonly CacheCleaner $cacheCleaner
    ) {
        parent::__construct($attributeValues, $storeResolver, $validator, $lengthAdvice, $urlKeyFormatter);
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        $id = $this->idFrom($reference);
        if ($id === null) {
            $sku = $reference['sku'] ?? null;
            if (!is_string($sku) || $sku === '') {
                throw new InputException(__('Give the product\'s "id" or "sku".'));
            }
            $id = (int) $this->productResource->getIdBySku($sku);
            if (!$id) {
                throw new NoSuchEntityException(__('There is no product with SKU "%1".', $sku));
            }
        }

        $product = $this->productRepository->getById($id, false, (int) $store->getId());
        if (!in_array((int) $store->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)) {
            throw new NoSuchEntityException(
                __('Product %1 is not sold in store view "%2".', $product->getSku(), $store->getCode())
            );
        }

        return (string) $id;
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        $product = $this->productRepository->getById((int) $key, false, (int) $store->getId());

        return $product->getSku() . ' – ' . $product->getName();
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return Product::ENTITY;
    }

    /**
     * @inheritdoc
     */
    protected function attributes(): array
    {
        return self::ATTRIBUTES;
    }

    /**
     * @inheritdoc
     */
    protected function coreAclResource(): string
    {
        return 'Magento_Catalog::products';
    }

    /**
     * @inheritdoc
     */
    protected function writeAttribute(int $entityId, string $code, FieldValue $value, StoreInterface $store): void
    {
        $this->saveAttribute($entityId, $code, $value, $this->storeResolver->writeStoreId((int) $store->getId()));
        $this->cacheCleaner->cleanEntity(Product::CACHE_TAG, $entityId);
    }

    /**
     * @inheritdoc
     */
    protected function writeUrlKey(int $entityId, FieldValue $value, StoreInterface $store): void
    {
        $storeId = $this->storeResolver->writeStoreId((int) $store->getId());
        $urlKey = $value->isSet ? $value->value : $this->defaultValue($entityId, 'url_key');

        $product = $this->productRepository->getById($entityId, true, $storeId, true);
        $product->setData('url_key', $urlKey);
        $product->setData('save_rewrites_history', true);

        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            // First, because it is what refuses an address that is already taken.
            $this->urlRewrites->execute([$product], []);
            $this->saveAttribute($entityId, 'url_key', $value, $storeId);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        $this->cacheCleaner->cleanEntity(Product::CACHE_TAG, $entityId);
    }

    /**
     * Save or remove one attribute value through core's mass update, which keeps the indexes right.
     *
     * @param int $entityId
     * @param string $code
     * @param FieldValue $value
     * @param int $storeId
     * @return void
     */
    private function saveAttribute(int $entityId, string $code, FieldValue $value, int $storeId): void
    {
        // To remove a value, set it to the default first: indexes then hold what will show once it is gone.
        $newValue = $value->isSet ? $value->value : $this->defaultValue($entityId, $code);
        $this->actionFactory->create()->updateAttributes([$entityId], [$code => $newValue], $storeId);
        if (!$value->isSet) {
            $this->attributeValues->delete(Product::ENTITY, $entityId, $code, $storeId);
        }
    }
}
