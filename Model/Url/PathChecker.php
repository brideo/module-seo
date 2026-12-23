<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Url;

use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;

/**
 * Says what a visitor finds at a path of a store view.
 */
class PathChecker
{
    public const PAGE = 'page';
    public const REDIRECT = 'redirect';
    public const ROUTE = 'route';
    public const MISSING = 'missing';

    private const ENTITY_ROUTES = [
        '#^catalog/product/view/(?:.*/)?id/(\d+)#' => HandlerPool::PRODUCT,
        '#^catalog/category/view/(?:.*/)?id/(\d+)#' => HandlerPool::CATEGORY,
        '#^cms/page/view/(?:.*/)?page_id/(\d+)#' => HandlerPool::CMS_PAGE,
    ];

    /**
     * @param PageSource $pageSource
     * @param RouteConfig $routeConfig
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly RouteConfig $routeConfig
    ) {
    }

    /**
     * Check many paths at once.
     *
     * @param StoreInterface $store
     * @param string[] $paths
     * @return array<string, string> One of this class's constants by path
     */
    public function check(StoreInterface $store, array $paths): array
    {
        $known = $this->pageSource->lookUpPaths($store, $paths);
        $result = [];
        foreach ($paths as $path) {
            $result[$path] = match (true) {
                $path === '' => self::PAGE,
                isset($known[$path]) => $known[$path] ? self::REDIRECT : self::PAGE,
                default => $this->checkRoute($path),
            };
        }

        return $result;
    }

    /**
     * Check a path that is not in the URL rewrite table.
     *
     * @param string $path
     * @return string
     */
    private function checkRoute(string $path): string
    {
        foreach (self::ENTITY_ROUTES as $pattern => $type) {
            if (preg_match($pattern, $path, $match)) {
                return $this->pageSource->entityExists($type, (int) $match[1]) ? self::PAGE : self::MISSING;
            }
        }

        // A module answers here, such as customer/account. Whether the exact page exists is up to that module.
        return $this->routeConfig->getModulesByFrontName(explode('/', $path)[0], 'frontend')
            ? self::ROUTE
            : self::MISSING;
    }
}
