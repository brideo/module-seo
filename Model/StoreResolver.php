<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Finds the store view a tool call is about, and the scope Magento saves its values at.
 */
class StoreResolver
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The store view with this code.
     *
     * @param mixed $code
     * @return StoreInterface
     * @throws InputException
     */
    public function byCode(mixed $code): StoreInterface
    {
        $codes = [];
        foreach ($this->storeManager->getStores() as $store) {
            if (is_string($code) && $store->getCode() === trim($code)) {
                return $store;
            }
            $codes[] = $store->getCode();
        }

        throw new InputException(__('"store_code" must be one of: %1.', implode(', ', $codes)));
    }

    /**
     * The store view with this ID.
     *
     * @param int $storeId
     * @return StoreInterface
     * @throws NoSuchEntityException
     */
    public function byId(int $storeId): StoreInterface
    {
        return $this->storeManager->getStore($storeId);
    }

    /**
     * Every store view, the admin one left out.
     *
     * @return StoreInterface[]
     */
    public function all(): array
    {
        return array_values($this->storeManager->getStores());
    }

    /**
     * With one store view, Magento saves catalog values at default scope and deletes store view values.
     *
     * @return bool
     */
    public function isSingleStore(): bool
    {
        return $this->storeManager->hasSingleStore();
    }

    /**
     * The store ID that catalog values for this store view are saved under.
     *
     * @param int $storeId
     * @return int
     */
    public function writeStoreId(int $storeId): int
    {
        return $this->isSingleStore() ? Store::DEFAULT_STORE_ID : $storeId;
    }
}
