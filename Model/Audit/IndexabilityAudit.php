<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Catalog\Helper\Category as CategoryHelper;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Sitemap\Model\ResourceModel\Sitemap\CollectionFactory as SitemapCollectionFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Url\RobotsRulesFactory;

/**
 * Finds settings that contradict each other about what search engines may index.
 */
class IndexabilityAudit implements AuditInterface
{
    private const SITEMAP_MAX_AGE_DAYS = 7;

    /**
     * @param PageSource $pageSource
     * @param ScopeConfigInterface $scopeConfig
     * @param RobotsRulesFactory $robotsRulesFactory
     * @param SitemapCollectionFactory $sitemapCollectionFactory
     * @param Filesystem $filesystem
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly RobotsRulesFactory $robotsRulesFactory,
        private readonly SitemapCollectionFactory $sitemapCollectionFactory,
        private readonly Filesystem $filesystem,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        $hasSitemap = $this->checkSitemap($store, $issues);
        $instructions = $this->checkSettings($store, $issues);
        $rules = $this->robotsRulesFactory->create(['robotsTxt' => $instructions]);
        $basePath = rtrim((string) parse_url((string) $store->getBaseUrl(), PHP_URL_PATH), '/') . '/';

        $noindexCount = 0;
        foreach ($entityTypes as $type) {
            $nameField = $type === HandlerPool::CMS_PAGE ? 'title' : 'name';
            $paths = $this->pageSource->getPaths($type, $store);
            foreach ($this->pageSource->getPages($type, $store, [$nameField, 'no_index']) as $row) {
                $path = $paths[$row['id']] ?? null;
                $about = [
                    'entity_type' => $type,
                    'id' => $row['id'],
                    'name' => $row[$nameField],
                    'path' => $path,
                ];
                if ($path === null) {
                    $issues->add('page_without_url_rewrite', $about);
                }
                $isAllowed = $path === null || $rules->isAllowed($basePath . $path);
                if (!$row['no_index']) {
                    if (!$isAllowed) {
                        $issues->add('indexable_page_blocked_by_robots_txt', $about);
                    }
                    continue;
                }
                $noindexCount++;
                if ($hasSitemap) {
                    $issues->add('noindex_page_in_sitemap', $about);
                }
                if (!$isAllowed) {
                    // Crawlers cannot see the noindex on a page they may not fetch.
                    $issues->add('noindex_page_blocked_by_robots_txt', $about);
                }
            }
        }

        return ['noindex_pages' => $noindexCount];
    }

    /**
     * Check store-wide settings.
     *
     * @param StoreInterface $store
     * @param IssueList $issues
     * @return string The robots.txt instructions
     */
    private function checkSettings(StoreInterface $store, IssueList $issues): string
    {
        $robots = (string) $this->config('design/search_engine_robots/default_robots', $store);
        if (stripos($robots, 'NOINDEX') !== false) {
            $issues->add('whole_store_noindex', ['setting' => 'Default Robots', 'value' => $robots]);
        }
        foreach ([
            ProductHelper::XML_PATH_USE_PRODUCT_CANONICAL_TAG => 'product_canonical_tag_off',
            CategoryHelper::XML_PATH_USE_CATEGORY_CANONICAL_TAG => 'category_canonical_tag_off',
        ] as $path => $issue) {
            if (!$this->config($path, $store)) {
                $issues->add($issue, ['setting' => $path]);
            }
        }

        $instructions = (string) $this->scopeConfig->getValue(
            'design/search_engine_robots/custom_instructions',
            ScopeInterface::SCOPE_WEBSITE,
            $store->getWebsiteId()
        );
        $pub = $this->filesystem->getDirectoryRead(DirectoryList::PUB);
        if ($pub->isFile('robots.txt')) {
            $issues->add('robots_txt_file_overrides_settings', [
                'detail' => 'A robots.txt file in the pub folder is served in place of the one set in Magento.',
            ]);
            $instructions = $pub->readFile('robots.txt');
        } elseif (trim($instructions) === '') {
            $issues->add('robots_txt_empty', ['detail' => 'No robots.txt instructions are set.']);
        }

        return $instructions;
    }

    /**
     * Check that there is a recent sitemap.
     *
     * @param StoreInterface $store
     * @param IssueList $issues
     * @return bool Whether one has been generated
     */
    private function checkSitemap(StoreInterface $store, IssueList $issues): bool
    {
        $sitemaps = $this->sitemapCollectionFactory->create()->addFieldToFilter('store_id', (int) $store->getId());
        $newest = 0;
        foreach ($sitemaps as $sitemap) {
            $newest = max($newest, (int) strtotime((string) $sitemap->getSitemapTime() . ' UTC'));
        }
        if (!$newest) {
            $issues->add('sitemap_missing', ['detail' => 'No XML sitemap has been generated for this store view.']);
            return false;
        }
        $age = (int) floor(($this->dateTime->gmtTimestamp() - $newest) / 86400);
        if ($age > self::SITEMAP_MAX_AGE_DAYS) {
            $issues->add('sitemap_old', ['days_old' => $age]);
        }

        return true;
    }

    /**
     * A setting in the store view.
     *
     * @param string $path
     * @param StoreInterface $store
     * @return mixed
     */
    private function config(string $path, StoreInterface $store): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store->getId());
    }
}
