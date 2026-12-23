<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Indexer\Category\Flat\State as FlatState;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use UpturnStudio\Seo\Model\CacheCleaner;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\ResourceModel\AttributeValues;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\LengthAdvice;
use UpturnStudio\Seo\Model\Text\ValueValidator;
use UpturnStudio\Seo\Model\Url\UrlKeyFormatter;

/**
 * SEO fields of categories.
 */
class CategoryHandler extends AbstractCatalogHandler
{
    private const ATTRIBUTES = [
        'meta_title' => 'meta_title',
        'meta_description' => 'meta_description',
        'meta_keywords' => 'meta_keywords',
        'name' => 'name',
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
     * @param CategoryFactory $categoryFactory
     * @param CategoryResource $categoryResource
     * @param IndexerRegistry $indexerRegistry
     * @param FlatState $flatState
     * @param CacheCleaner $cacheCleaner
     * @param CategoryRepositoryInterface $categoryRepository
     */
    public function __construct(
        AttributeValues $attributeValues,
        StoreResolver $storeResolver,
        ValueValidator $validator,
        LengthAdvice $lengthAdvice,
        UrlKeyFormatter $urlKeyFormatter,
        private readonly CategoryFactory $categoryFactory,
        private readonly CategoryResource $categoryResource,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly FlatState $flatState,
        private readonly CacheCleaner $cacheCleaner,
        private readonly CategoryRepositoryInterface $categoryRepository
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
            throw new InputException(__('Give the category\'s "id".'));
        }
        $category = $this->load($id, (int) $store->getId());
        $rootId = (string) $store->getRootCategoryId();
        // The root itself has no page.
        if (!$category->getId() || !in_array($rootId, explode('/', dirname((string) $category->getPath())), true)) {
            throw new NoSuchEntityException(__('There is no category %1 in store view "%2".', $id, $store->getCode()));
        }

        return (string) $id;
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        return (string) $this->load((int) $key, (int) $store->getId())->getName();
    }

    /**
     * @inheritdoc
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array
    {
        $warnings = parent::getWarnings($key, $field, $new, $store);
        if ($field === 'url_key') {
            $children = count($this->categoryResource->getChildren(
                $this->load((int) $key, (int) $store->getId()),
                true
            ));
            if ($children) {
                $warnings[] = sprintf('The addresses of %d subcategories change too. All are redirected.', $children);
            }
        }

        return $warnings;
    }

    /**
     * @inheritdoc
     */
    protected function entityType(): string
    {
        return Category::ENTITY;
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
        return 'Magento_Catalog::categories';
    }

    /**
     * @inheritdoc
     */
    protected function writeAttribute(int $entityId, string $code, FieldValue $value, StoreInterface $store): void
    {
        $storeId = $this->storeResolver->writeStoreId((int) $store->getId());
        if ($value->isSet) {
            $this->attributeValues->save(
                Category::ENTITY,
                $entityId,
                $code,
                (string) $value->value,
                $storeId,
                $this->storeResolver->isSingleStore()
            );
        } else {
            $this->attributeValues->delete(Category::ENTITY, $entityId, $code, $storeId);
        }

        // The flat indexer only exists while flat categories are switched on.
        if ($this->flatState->isFlatEnabled()) {
            $flatIndexer = $this->indexerRegistry->get(FlatState::INDEXER_ID);
            if (!$flatIndexer->isScheduled()) {
                $flatIndexer->reindexRow($entityId);
            }
        }
        $this->cacheCleaner->cleanEntity(Category::CACHE_TAG, $entityId);
        if ($code === 'name') {
            // The name is also in the menu and in other categories' breadcrumbs.
            $this->cacheCleaner->cleanTags([Category::CACHE_TAG]);
        }
    }

    /**
     * @inheritdoc
     */
    protected function writeUrlKey(int $entityId, FieldValue $value, StoreInterface $store): void
    {
        $storeId = $this->storeResolver->writeStoreId((int) $store->getId());
        $urlKey = $value->isSet ? $value->value : $this->defaultValue($entityId, 'url_key');

        $this->forgetLoadedCategories();
        $category = $this->load($entityId, $storeId);
        if ($storeId !== Store::DEFAULT_STORE_ID) {
            $this->forgetInheritedValues($category, $storeId);
        }
        $category->setData('url_key', $urlKey);
        $category->setData('save_rewrites_history', true);
        // Core rewrites the addresses of this category and everything below it when the category is saved.
        $this->categoryResource->save($category);

        if (!$value->isSet) {
            $this->attributeValues->delete(Category::ENTITY, $entityId, 'url_key', $storeId);
            $this->attributeValues->delete(Category::ENTITY, $entityId, 'url_path', $storeId);
            $this->dropRedundantPaths($category, $storeId);
        }
        $this->forgetLoadedCategories();
        $this->cacheCleaner->cleanTags([Category::CACHE_TAG, Category::CACHE_TAG . '_' . $entityId]);
    }

    /**
     * Drop inherited values from the model, so saving it does not copy them into the store view.
     *
     * @param Category $category
     * @param int $storeId
     * @return void
     */
    private function forgetInheritedValues(Category $category, int $storeId): void
    {
        foreach ($category->getAttributes() as $attribute) {
            $code = $attribute->getAttributeCode();
            // Core fills in its own default when a global value, such as is_anchor, is missing.
            if ($attribute->isStatic()
                || $attribute->isScopeGlobal()
                || in_array($code, ['url_key', 'url_path'], true)
            ) {
                continue;
            }
            $current = $this->attributeValues->read(Category::ENTITY, (int) $category->getId(), $code, $storeId, false);
            if (!$current->isSet) {
                $category->unsetData($code);
                $category->setOrigData($code, null);
            }
        }
    }

    /**
     * Core builds addresses from categories its repository has loaded before, which are out of date after a change.
     *
     * @return void
     */
    private function forgetLoadedCategories(): void
    {
        if ($this->categoryRepository instanceof ResetAfterRequestInterface) {
            $this->categoryRepository->_resetState();
        }
    }

    /**
     * Core gave the subcategories a path of their own in this store view. Remove those that equal the default again.
     *
     * @param Category $category
     * @param int $storeId
     * @return void
     */
    private function dropRedundantPaths(Category $category, int $storeId): void
    {
        foreach ($this->categoryResource->getChildren($category, true) as $childId) {
            $own = $this->attributeValues->read(Category::ENTITY, (int) $childId, 'url_path', $storeId, false);
            if ($own->isSet && $own->value === $this->defaultValue((int) $childId, 'url_path')) {
                $this->attributeValues->delete(Category::ENTITY, (int) $childId, 'url_path', $storeId);
            }
        }
    }

    /**
     * Load a category in a scope.
     *
     * @param int $categoryId
     * @param int $storeId
     * @return Category
     */
    private function load(int $categoryId, int $storeId): Category
    {
        $category = $this->categoryFactory->create();
        $category->setStoreId($storeId);
        $this->categoryResource->load($category, $categoryId);

        return $category;
    }
}
