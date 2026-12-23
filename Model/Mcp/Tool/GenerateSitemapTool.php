<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Framework\App\Area;
use Magento\Framework\Exception\InputException;
use Magento\Sitemap\Model\ResourceModel\Sitemap\CollectionFactory;
use Magento\Sitemap\Model\Sitemap;
use Magento\Sitemap\Model\SitemapFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\App\Emulation;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_generate_sitemap.
 */
class GenerateSitemapTool extends AbstractTool
{
    private const MAX_FILENAME = 32;

    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param CollectionFactory $collectionFactory
     * @param SitemapFactory $sitemapFactory
     * @param Emulation $emulation
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly CollectionFactory $collectionFactory,
        private readonly SitemapFactory $sitemapFactory,
        private readonly Emulation $emulation
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_generate_sitemap';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Rebuilds the XML sitemaps of a store view, creating one if there is none. Can take minutes on a large '
            . 'catalogue. Overwrites the public file, which cannot be undone.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    protected function aclResources(): array
    {
        return [self::ACL_EDIT_URLS, 'Magento_Sitemap::sitemap'];
    }

    /**
     * @inheritdoc
     */
    protected function changesData(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $sitemaps = $this->collectionFactory->create()
            ->addFieldToFilter('store_id', (int) $store->getId())
            ->getItems() ?: [$this->create($store)];

        $generated = [];
        foreach ($sitemaps as $sitemap) {
            $this->emulation->startEnvironmentEmulation((int) $store->getId(), Area::AREA_FRONTEND, true);
            try {
                $sitemap->generateXml();
            } finally {
                $this->emulation->stopEnvironmentEmulation();
            }
            $generated[] = [
                'url' => $sitemap->getSitemapUrl($sitemap->getSitemapPath(), $sitemap->getSitemapFilename()),
                'generated_at' => $sitemap->getSitemapTime(),
            ];
        }

        return ['store_code' => $store->getCode(), 'sitemaps' => $generated];
    }

    /**
     * Set up a first sitemap under a name no other store view uses.
     *
     * @param StoreInterface $store
     * @return Sitemap
     * @throws InputException
     */
    private function create(StoreInterface $store): Sitemap
    {
        $filename = $this->storeResolver->isSingleStore() ? 'sitemap.xml' : 'sitemap_' . $store->getCode() . '.xml';
        if (strlen($filename) > self::MAX_FILENAME) {
            $filename = 'sitemap_' . (int) $store->getId() . '.xml';
        }
        $isTaken = $this->collectionFactory->create()
            ->addFieldToFilter('sitemap_filename', $filename)
            ->addFieldToFilter('sitemap_path', '/')
            ->getSize();
        if ($isTaken) {
            throw new InputException(__('"%1" belongs to another store view. Add a sitemap in the admin.', $filename));
        }

        return $this->sitemapFactory->create()->setData([
            'sitemap_filename' => $filename,
            'sitemap_path' => '/',
            'store_id' => (int) $store->getId(),
        ]);
    }
}
