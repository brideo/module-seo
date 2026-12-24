<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Url\ContentParser;
use UpturnStudio\Seo\Model\Url\PathChecker;

/**
 * Finds broken and redirected links in written content, and products no category links to.
 */
class LinkAudit implements AuditInterface
{
    /**
     * @param PageSource $pageSource
     * @param ContentParser $contentParser
     * @param PathChecker $pathChecker
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly ContentParser $contentParser,
        private readonly PathChecker $pathChecker
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        $baseUrls = array_unique([
            (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK),
            (string) $store->getBaseUrl(UrlInterface::URL_TYPE_WEB),
        ]);

        $links = $paths = [];
        foreach ($entityTypes as $type) {
            $isCms = in_array($type, [HandlerPool::CMS_PAGE, HandlerPool::CMS_BLOCK], true);
            $nameField = $isCms ? 'title' : 'name';
            $field = $isCms ? 'content' : 'description';
            foreach ($this->pageSource->getPages($type, $store, [$nameField, $field]) as $row) {
                foreach ($this->contentParser->getInternalPaths((string) $row[$field], $baseUrls) as $path) {
                    $paths[$path] = true;
                    $links[] = [$path, [
                        'entity_type' => $type,
                        'id' => $row['id'],
                        'name' => $row[$nameField],
                        'field' => $field,
                        'link' => $path,
                    ]];
                }
            }
        }

        $found = $this->pathChecker->check($store, array_map('strval', array_keys($paths)));
        foreach ($links as [$path, $details]) {
            if ($found[$path] === PathChecker::MISSING) {
                $issues->add('broken_link', $details);
            } elseif ($found[$path] === PathChecker::REDIRECT) {
                $issues->add('link_to_redirect', $details);
            }
        }

        if (in_array(HandlerPool::PRODUCT, $entityTypes, true)) {
            foreach ($this->pageSource->getProductsWithoutCategory($store) as $row) {
                $issues->add('product_in_no_category', [
                    'entity_type' => HandlerPool::PRODUCT,
                    'id' => (int) $row['id'],
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                ]);
            }
        }

        return [
            'checked' => ['link' => count($links)],
            'note' => 'Links in templates, menus and widgets are not checked.',
        ];
    }
}
