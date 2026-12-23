<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\ActionFactory;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\CacheCleaner;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\ResourceModel\AttributeValues;
use UpturnStudio\Seo\Model\ResourceModel\ImageLabels;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\ValueValidator;

/**
 * Alt text of product images.
 */
class ProductImageHandler implements HandlerInterface
{
    private const FIELD = 'alt';
    private const ROLES = ['image', 'small_image', 'thumbnail'];
    private const MAX_LENGTH = 255;
    private const ADVISED_LENGTH = 125;

    /**
     * @param ProductHandler $productHandler
     * @param ImageLabels $imageLabels
     * @param AttributeValues $attributeValues
     * @param StoreResolver $storeResolver
     * @param ValueValidator $validator
     * @param ActionFactory $actionFactory
     * @param CacheCleaner $cacheCleaner
     */
    public function __construct(
        private readonly ProductHandler $productHandler,
        private readonly ImageLabels $imageLabels,
        private readonly AttributeValues $attributeValues,
        private readonly StoreResolver $storeResolver,
        private readonly ValueValidator $validator,
        private readonly ActionFactory $actionFactory,
        private readonly CacheCleaner $cacheCleaner
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return [self::FIELD];
    }

    /**
     * @inheritdoc
     */
    public function getAclResources(string $field): array
    {
        return ['UpturnStudio_Seo::edit', 'Magento_Catalog::products'];
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        $productId = (int) $this->productHandler->resolveKey($reference, $store);
        $imageId = $reference['image_id'] ?? null;
        if (!is_int($imageId)) {
            throw new InputException(__('Give the "image_id"; seo_get_entity lists a product\'s images.'));
        }

        return $this->image($productId . ':' . $imageId, $store)['key'];
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        [$productId] = $this->split($key);

        return $this->productHandler->getLabel((string) $productId, $store) . ' ' . $this->image($key, $store)['file'];
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        [$productId, $imageId] = $this->split($key);
        $this->image($key, $store);

        return $this->imageLabels->read(
            $productId,
            $imageId,
            (int) $store->getId(),
            $this->storeResolver->isSingleStore()
        );
    }

    /**
     * @inheritdoc
     */
    public function normalise(
        string $key,
        string $field,
        mixed $value,
        StoreInterface $store,
        array $reference
    ): ?string {
        return $this->validator->plainText($field, $value, self::MAX_LENGTH, true);
    }

    /**
     * @inheritdoc
     */
    public function canInherit(string $field): bool
    {
        return !$this->storeResolver->isSingleStore();
    }

    /**
     * @inheritdoc
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array
    {
        return $new->value !== null && mb_strlen($new->value) > self::ADVISED_LENGTH
            ? [sprintf('%d characters; alt text works best under about %d.', mb_strlen($new->value), self::ADVISED_LENGTH)]
            : [];
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        [$productId, $imageId] = $this->split($key);
        $storeId = $this->storeResolver->writeStoreId((int) $store->getId());
        $file = $this->image($key, $store)['file'];
        $isSingleStore = $this->storeResolver->isSingleStore();
        $oldAlt = (string) $this->read($key, $field, $store)->value;

        if ($isSingleStore) {
            // A leftover store view label would hide the default one.
            $this->imageLabels->save($productId, $imageId, (int) $store->getId(), null);
        }
        $this->imageLabels->save($productId, $imageId, $storeId, $value->isSet ? $value->value : null);

        // Listings and the main image take their alt text from these attributes, as the admin's product form saves them.
        foreach (self::ROLES as $role) {
            $roleFile = $this->attributeValues->read(
                Product::ENTITY,
                $productId,
                $role,
                (int) $store->getId(),
                $isSingleStore
            )->value;
            if ($roleFile !== $file || !$this->attributeValues->hasAttribute(Product::ENTITY, $role . '_label')) {
                continue;
            }
            $label = $this->attributeValues
                ->read(Product::ENTITY, $productId, $role . '_label', (int) $store->getId(), $isSingleStore);
            if ($label->isSet && !in_array((string) $label->value, ['', $oldAlt], true)) {
                // Someone gave this role a text of its own, which a revert could not bring back.
                continue;
            }
            if ($value->isSet && $value->value !== '') {
                $this->actionFactory->create()
                    ->updateAttributes([$productId], [$role . '_label' => $value->value], $storeId);
            } else {
                $this->attributeValues->delete(Product::ENTITY, $productId, $role . '_label', $storeId);
            }
        }
        $this->cacheCleaner->cleanEntity(Product::CACHE_TAG, $productId);
    }

    /**
     * Find the image a key stands for.
     *
     * @param string $key
     * @param StoreInterface $store
     * @return array{key: string, file: string}
     * @throws NoSuchEntityException
     */
    private function image(string $key, StoreInterface $store): array
    {
        [$productId, $imageId] = $this->split($key);
        foreach ($this->imageLabels->getImages($productId, (int) $store->getId()) as $image) {
            if ($image['image_id'] === $imageId) {
                return ['key' => $key, 'file' => (string) $image['file']];
            }
        }

        throw new NoSuchEntityException(__('Product %1 has no image %2.', $productId, $imageId));
    }

    /**
     * Product ID and image ID.
     *
     * @param string $key
     * @return int[]
     */
    private function split(string $key): array
    {
        return array_map('intval', explode(':', $key, 2));
    }
}
