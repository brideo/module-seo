<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\ResourceModel;

use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\Store;
use UpturnStudio\Seo\Model\Change\FieldValue;

/**
 * Alt texts of product gallery images. Magento calls them labels and keeps one per store view.
 */
class ImageLabels
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * The images of a product, with the alt text a store view shows.
     *
     * @param int $productId
     * @param int $storeId
     * @return array[]
     */
    public function getImages(int $productId, int $storeId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['g' => $this->resource->getTableName(Gallery::GALLERY_TABLE)], ['image_id' => 'value_id', 'file' => 'value'])
            ->join(
                ['e' => $this->resource->getTableName(Gallery::GALLERY_VALUE_TO_ENTITY_TABLE)],
                'e.value_id = g.value_id',
                []
            )
            ->where('g.media_type = ?', 'image')
            ->where('e.entity_id = ?', $productId)
            ->order('g.value_id ASC');

        $images = [];
        foreach ($connection->fetchAll($select) as $row) {
            $images[] = [
                'image_id' => (int) $row['image_id'],
                'file' => $row['file'],
                'alt' => $this->read($productId, (int) $row['image_id'], $storeId, false)->value,
            ];
        }

        return $images;
    }

    /**
     * The alt text a store view shows.
     *
     * @param int $productId
     * @param int $imageId
     * @param int $storeId
     * @param bool $singleStore
     * @return FieldValue
     */
    public function read(int $productId, int $imageId, int $storeId, bool $singleStore): FieldValue
    {
        $rows = $this->rows($productId, $imageId);
        $own = $rows[$storeId]['label'] ?? null;
        if ($own !== null) {
            return new FieldValue($own, true);
        }
        $default = $rows[Store::DEFAULT_STORE_ID]['label'] ?? null;

        return new FieldValue($default, $singleStore && $default !== null);
    }

    /**
     * Save or remove the alt text in one scope.
     *
     * @param int $productId
     * @param int $imageId
     * @param int $storeId
     * @param string|null $label Null removes it
     * @return void
     */
    public function save(int $productId, int $imageId, int $storeId, ?string $label): void
    {
        $rows = $this->rows($productId, $imageId);
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE);
        if (isset($rows[$storeId])) {
            $isOverride = $storeId !== Store::DEFAULT_STORE_ID && isset($rows[Store::DEFAULT_STORE_ID]);
            if ($label === null
                && $isOverride
                && $rows[$storeId]['position'] === $rows[Store::DEFAULT_STORE_ID]['position']
                && $rows[$storeId]['disabled'] === $rows[Store::DEFAULT_STORE_ID]['disabled']
            ) {
                // Without a label the row says nothing of its own, but it would pin the image's order.
                $connection->delete($table, ['record_id = ?' => (int) $rows[$storeId]['record_id']]);
                return;
            }
            $connection->update($table, ['label' => $label], ['record_id = ?' => (int) $rows[$storeId]['record_id']]);
            return;
        }
        if ($label === null) {
            return;
        }

        // A store view row also decides order and visibility, so start from the default ones.
        $default = $rows[Store::DEFAULT_STORE_ID] ?? ['position' => null, 'disabled' => 0];
        $connection->insert($table, [
            'value_id' => $imageId,
            'store_id' => $storeId,
            'entity_id' => $productId,
            'label' => $label,
            'position' => $default['position'],
            'disabled' => (int) $default['disabled'],
        ]);
    }

    /**
     * The gallery rows of an image by store ID.
     *
     * @param int $productId
     * @param int $imageId
     * @return array<int, array>
     */
    private function rows(int $productId, int $imageId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                $this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE),
                ['store_id', 'record_id', 'label', 'position', 'disabled']
            )
            ->where('value_id = ?', $imageId)
            ->where('entity_id = ?', $productId);

        return $connection->fetchAssoc($select);
    }
}
