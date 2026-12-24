<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Url\ContentParser;

/**
 * Finds images without alt text, in product galleries and in written content.
 */
class ImageAudit implements AuditInterface
{
    /**
     * @param PageSource $pageSource
     * @param ContentParser $contentParser
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly ContentParser $contentParser
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        if (in_array(HandlerPool::PRODUCT, $entityTypes, true)) {
            foreach ($this->pageSource->getImagesWithoutLabel($store) as $row) {
                $issues->add('gallery_image_without_alt', [
                    'entity_type' => HandlerPool::PRODUCT,
                    'id' => (int) $row['id'],
                    'sku' => $row['sku'],
                    'name' => $row['name'],
                    'image_id' => (int) $row['image_id'],
                    'file' => $row['file'],
                ]);
            }
        }

        foreach ($entityTypes as $type) {
            $isCms = in_array($type, [HandlerPool::CMS_PAGE, HandlerPool::CMS_BLOCK], true);
            $nameField = $isCms ? 'title' : 'name';
            $field = $isCms ? 'content' : 'description';
            foreach ($this->pageSource->getPages($type, $store, [$nameField, $field]) as $row) {
                foreach ($this->contentParser->getImagesWithoutAlt((string) $row[$field]) as $source) {
                    $issues->add('content_image_without_alt', [
                        'entity_type' => $type,
                        'id' => $row['id'],
                        'name' => $row[$nameField],
                        'field' => $field,
                        'src' => $source,
                    ]);
                }
            }
        }

        return ['note' => 'Without alt text, Magento falls back to the product name for gallery images.'];
    }
}
