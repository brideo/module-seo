<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Catalog\Helper\Category as CategoryHelper;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sitemap\Model\ResourceModel\Sitemap\CollectionFactory as SitemapCollectionFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use UpturnStudio\Mcp\Api\ToolInterface;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_list_store_views.
 */
class ListStoreViewsTool implements ToolInterface
{
    private const SETTINGS = [
        'default_title' => 'design/head/default_title',
        'title_prefix' => 'design/head/title_prefix',
        'title_suffix' => 'design/head/title_suffix',
        'default_robots' => 'design/search_engine_robots/default_robots',
        'product_url_suffix' => 'catalog/seo/product_url_suffix',
        'category_url_suffix' => 'catalog/seo/category_url_suffix',
    ];
    private const FLAGS = [
        'product_canonical_tag' => ProductHelper::XML_PATH_USE_PRODUCT_CANONICAL_TAG,
        'category_canonical_tag' => CategoryHelper::XML_PATH_USE_CATEGORY_CANONICAL_TAG,
    ];

    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param ScopeConfigInterface $scopeConfig
     * @param SitemapCollectionFactory $sitemapCollectionFactory
     */
    public function __construct(
        private readonly ToolGuard $guard,
        private readonly StoreResolver $storeResolver,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SitemapCollectionFactory $sitemapCollectionFactory
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_list_store_views';
    }

    /**
     * @inheritdoc
     */
    public function getDefinition(): array
    {
        return [
            'description' => 'Lists the store views with their code, address, language, SEO settings, robots.txt '
                . 'instructions and sitemaps. Call this first: every other SEO tool needs a store_code.',
            'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            'annotations' => ['readOnlyHint' => true],
        ];
    }

    /**
     * @inheritdoc
     */
    public function execute(int $adminUserId, array $arguments): array
    {
        return $this->guard->run($adminUserId, ['UpturnStudio_Seo::read'], false, fn (): array => [
            'store_views' => array_map($this->describe(...), $this->storeResolver->all()),
            'values_are_saved_at_default_scope' => $this->storeResolver->isSingleStore(),
        ]);
    }

    /**
     * One store view.
     *
     * @param StoreInterface $store
     * @return array
     */
    private function describe(StoreInterface $store): array
    {
        $settings = [];
        foreach (self::SETTINGS as $name => $path) {
            $settings[$name] = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store->getId());
        }
        foreach (self::FLAGS as $name => $path) {
            $settings[$name] = $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE, $store->getId());
        }

        $sitemaps = [];
        foreach ($this->sitemapCollectionFactory->create()->addFieldToFilter('store_id', $store->getId()) as $sitemap) {
            $sitemaps[] = [
                'file' => $sitemap->getSitemapPath() . $sitemap->getSitemapFilename(),
                'generated_at' => $sitemap->getSitemapTime(),
            ];
        }

        return [
            'store_code' => $store->getCode(),
            'name' => $store->getName(),
            'website_id' => (int) $store->getWebsiteId(),
            'is_active' => (bool) $store->getIsActive(),
            'base_url' => $store->getBaseUrl(),
            'locale' => $this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $store->getId()),
            'settings' => $settings,
            'robots_txt' => $this->scopeConfig->getValue(
                'design/search_engine_robots/custom_instructions',
                ScopeInterface::SCOPE_WEBSITE,
                $store->getWebsiteId()
            ),
            'sitemaps' => $sitemaps,
        ];
    }
}
