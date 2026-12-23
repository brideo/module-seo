<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;

/**
 * One kind of check over a store view.
 */
interface AuditInterface
{
    /**
     * Run the check.
     *
     * @param StoreInterface $store
     * @param string[] $entityTypes
     * @param IssueList $issues Where to report
     * @param array $options
     * @return array Facts to add to the result, such as how much was checked
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array;
}
