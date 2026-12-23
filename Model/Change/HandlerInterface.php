<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Change;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;

/**
 * Reads and writes the SEO fields of one kind of entity.
 */
interface HandlerInterface
{
    /**
     * Names of the fields this handler can change.
     *
     * @return string[]
     */
    public function getFields(): array;

    /**
     * ACL resources an admin must hold to change a field.
     *
     * @param string $field
     * @return string[]
     */
    public function getAclResources(string $field): array;

    /**
     * Turn what the caller sent (id, sku, identifier…) into the key the change is stored under.
     *
     * @param array $reference
     * @param StoreInterface $store
     * @return string
     * @throws LocalizedException When there is no such entity in the store view
     */
    public function resolveKey(array $reference, StoreInterface $store): string;

    /**
     * What a person would call the entity.
     *
     * @param string $key
     * @param StoreInterface $store
     * @return string
     */
    public function getLabel(string $key, StoreInterface $store): string;

    /**
     * The current value.
     *
     * @param string $key
     * @param string $field
     * @param StoreInterface $store
     * @return FieldValue
     * @throws LocalizedException
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue;

    /**
     * Check a new value and bring it to the form it is stored in.
     *
     * @param string $key
     * @param string $field
     * @param mixed $value
     * @param StoreInterface $store
     * @param array $reference What the caller sent to identify the entity
     * @return string|null
     * @throws LocalizedException When the value cannot be used
     */
    public function normalise(
        string $key,
        string $field,
        mixed $value,
        StoreInterface $store,
        array $reference
    ): ?string;

    /**
     * Whether the store view's own value can be removed so the default applies.
     *
     * @param string $field
     * @return bool
     */
    public function canInherit(string $field): bool;

    /**
     * Things worth knowing before the change is applied.
     *
     * @param string $key
     * @param string $field
     * @param FieldValue $new
     * @param StoreInterface $store
     * @return string[]
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array;

    /**
     * Save a value, or remove it when it is not set.
     *
     * @param string $key
     * @param string $field
     * @param FieldValue $value
     * @param StoreInterface $store
     * @return void
     * @throws LocalizedException
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void;
}
