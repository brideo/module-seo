<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\ResourceModel;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use UpturnStudio\Seo\Model\Change\FieldValue;

/**
 * Reads and writes single catalog attribute values in one scope.
 *
 * Saving a whole product or category for a store view can copy every inherited value into that store view, so
 * edits here touch only the attribute that changed.
 */
class AttributeValues
{
    /**
     * @param ResourceConnection $resource
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * Whether the store has this attribute.
     *
     * @param string $entityType
     * @param string $code
     * @return bool
     */
    public function hasAttribute(string $entityType, string $code): bool
    {
        return (bool) $this->eavConfig->getAttribute($entityType, $code)->getAttributeId();
    }

    /**
     * The value a store view shows, and whether it is its own.
     *
     * @param string $entityType
     * @param int $entityId
     * @param string $code
     * @param int $storeId
     * @param bool $singleStore
     * @return FieldValue
     * @throws LocalizedException
     */
    public function read(
        string $entityType,
        int $entityId,
        string $code,
        int $storeId,
        bool $singleStore
    ): FieldValue {
        $attribute = $this->attribute($entityType, $code);
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['v' => $attribute->getBackendTable()], ['store_id', 'value'])
            ->where('v.attribute_id = ?', (int) $attribute->getAttributeId())
            ->where('v.' . $this->linkField($attribute) . ' = ?', $this->linkId($attribute, $entityId))
            ->where('v.store_id IN (?)', [Store::DEFAULT_STORE_ID, $storeId])
            ->where('v.value IS NOT NULL');
        $values = $connection->fetchPairs($select);

        if (isset($values[$storeId])) {
            return new FieldValue((string) $values[$storeId], true);
        }
        if (isset($values[Store::DEFAULT_STORE_ID])) {
            // With one store view the default value is that store view's own.
            return new FieldValue((string) $values[Store::DEFAULT_STORE_ID], $singleStore);
        }

        return new FieldValue(null, false);
    }

    /**
     * Save a value in one scope. Writing at default scope with one store view also clears store view values.
     *
     * @param string $entityType
     * @param int $entityId
     * @param string $code
     * @param string $value
     * @param int $storeId
     * @param bool $singleStore
     * @return void
     * @throws LocalizedException
     */
    public function save(
        string $entityType,
        int $entityId,
        string $code,
        string $value,
        int $storeId,
        bool $singleStore
    ): void {
        $attribute = $this->attribute($entityType, $code);
        $linkField = $this->linkField($attribute);
        $linkId = $this->linkId($attribute, $entityId);
        $connection = $this->resource->getConnection();

        if ($singleStore) {
            $connection->delete($attribute->getBackendTable(), [
                'attribute_id = ?' => (int) $attribute->getAttributeId(),
                $linkField . ' = ?' => $linkId,
                'store_id <> ?' => Store::DEFAULT_STORE_ID,
            ]);
        }
        $connection->insertOnDuplicate(
            $attribute->getBackendTable(),
            [
                'attribute_id' => (int) $attribute->getAttributeId(),
                $linkField => $linkId,
                'store_id' => $storeId,
                'value' => $value,
            ],
            ['value']
        );
    }

    /**
     * Remove the value from one scope.
     *
     * @param string $entityType
     * @param int $entityId
     * @param string $code
     * @param int $storeId
     * @return void
     * @throws LocalizedException
     */
    public function delete(string $entityType, int $entityId, string $code, int $storeId): void
    {
        $attribute = $this->attribute($entityType, $code);
        $this->resource->getConnection()->delete($attribute->getBackendTable(), [
            'attribute_id = ?' => (int) $attribute->getAttributeId(),
            $this->linkField($attribute) . ' = ?' => $this->linkId($attribute, $entityId),
            'store_id = ?' => $storeId,
        ]);
    }

    /**
     * Load an attribute.
     *
     * @param string $entityType
     * @param string $code
     * @return AbstractAttribute
     * @throws LocalizedException
     */
    public function attribute(string $entityType, string $code): AbstractAttribute
    {
        $attribute = $this->eavConfig->getAttribute($entityType, $code);
        if (!$attribute || !$attribute->getAttributeId()) {
            throw new LocalizedException(__('This store has no "%1" attribute for %2.', $code, $entityType));
        }

        return $attribute;
    }

    /**
     * Column that links values to the entity.
     *
     * @param AbstractAttribute $attribute
     * @return string
     */
    private function linkField(AbstractAttribute $attribute): string
    {
        return (string) $attribute->getEntity()->getLinkField();
    }

    /**
     * Value of the link column for an entity.
     *
     * @param AbstractAttribute $attribute
     * @param int $entityId
     * @return int
     */
    private function linkId(AbstractAttribute $attribute, int $entityId): int
    {
        $entity = $attribute->getEntity();
        if ($entity->getLinkField() === $entity->getEntityIdField()) {
            return $entityId;
        }
        $connection = $this->resource->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()
                ->from($entity->getEntityTable(), [$entity->getLinkField()])
                ->where('entity_id = ?', $entityId)
        );
    }
}
