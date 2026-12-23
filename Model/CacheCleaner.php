<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;

/**
 * Purges cached pages that show an entity.
 */
class CacheCleaner
{
    /**
     * @param CacheContextFactory $cacheContextFactory
     * @param ManagerInterface $eventManager
     */
    public function __construct(
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $eventManager
    ) {
    }

    /**
     * Purge pages carrying the entity's cache tag.
     *
     * @param string $cacheTag
     * @param int $entityId
     * @return void
     */
    public function cleanEntity(string $cacheTag, int $entityId): void
    {
        $context = $this->cacheContextFactory->create();
        $context->registerEntities($cacheTag, [$entityId]);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }

    /**
     * Purge pages carrying any of these tags.
     *
     * @param string[] $tags
     * @return void
     */
    public function cleanTags(array $tags): void
    {
        $context = $this->cacheContextFactory->create();
        $context->registerTags($tags);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
