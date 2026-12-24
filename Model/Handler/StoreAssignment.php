<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * CMS pages, blocks and widgets have one set of values for all the store views they are assigned to.
 */
class StoreAssignment
{
    /**
     * @param StoreResolver $storeResolver
     */
    public function __construct(
        private readonly StoreResolver $storeResolver
    ) {
    }

    /**
     * Whether a store view is among the assigned ones.
     *
     * @param array $assigned Store view IDs; 0 means all of them
     * @param StoreInterface $store
     * @return bool
     */
    public function includes(array $assigned, StoreInterface $store): bool
    {
        return in_array((int) $store->getId(), $this->storeIds($assigned), true);
    }

    /**
     * The real store views behind an assignment.
     *
     * @param array $assigned Store view IDs; 0 means all of them
     * @return int[]
     */
    public function storeIds(array $assigned): array
    {
        $assigned = array_map('intval', $assigned);
        $all = array_map(static fn (StoreInterface $store): int => (int) $store->getId(), $this->storeResolver->all());

        return in_array(Store::DEFAULT_STORE_ID, $assigned, true) ? $all : array_values(array_intersect($all, $assigned));
    }

    /**
     * Codes of the other store views that a change would reach.
     *
     * @param array $assigned
     * @param StoreInterface $store
     * @return string[]
     */
    public function otherCodes(array $assigned, StoreInterface $store): array
    {
        $codes = [];
        foreach ($this->storeIds($assigned) as $storeId) {
            if ($storeId !== (int) $store->getId()) {
                $codes[] = $this->storeResolver->byId($storeId)->getCode();
            }
        }

        return $codes;
    }

    /**
     * Refuse a change that reaches other store views, unless the caller said that is intended.
     *
     * @param string $label
     * @param array $assigned
     * @param StoreInterface $store
     * @param array $reference What the caller sent to identify the entity
     * @return void
     * @throws LocalizedException
     */
    public function requireConsent(string $label, array $assigned, StoreInterface $store, array $reference): void
    {
        $others = $this->otherCodes($assigned, $store);
        if ($others && ($reference['change_all_store_views'] ?? false) !== true) {
            throw new LocalizedException(__(
                '%1 is also shown in: %2. It has no values per store view, so this would change it there too. '
                . 'Set "change_all_store_views" to true if that is intended.',
                $label,
                implode(', ', $others)
            ));
        }
    }

    /**
     * Tell which other store views a change reaches.
     *
     * @param array $assigned
     * @param StoreInterface $store
     * @return string[]
     */
    public function getWarnings(array $assigned, StoreInterface $store): array
    {
        $others = $this->otherCodes($assigned, $store);

        return $others ? ['Also changes it in: ' . implode(', ', $others) . '.'] : [];
    }
}
