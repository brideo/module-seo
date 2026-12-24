<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Change;

use Magento\Framework\Exception\InputException;

/**
 * The handler for each entity type.
 */
class HandlerPool
{
    public const PRODUCT = 'product';
    public const CATEGORY = 'category';
    public const CMS_PAGE = 'cms_page';
    public const CMS_BLOCK = 'cms_block';
    public const WIDGET = 'widget';
    public const PRODUCT_IMAGE = 'product_image';
    public const REDIRECT = 'redirect';
    public const ROBOTS_TXT = 'robots_txt';

    /**
     * @param HandlerInterface[] $handlers
     */
    public function __construct(
        private readonly array $handlers = []
    ) {
    }

    /**
     * The handler for an entity type.
     *
     * @param mixed $entityType
     * @return HandlerInterface
     * @throws InputException
     */
    public function get(mixed $entityType): HandlerInterface
    {
        if (!is_string($entityType) || !isset($this->handlers[$entityType])) {
            throw new InputException(
                __('"entity_type" must be one of: %1.', implode(', ', array_keys($this->handlers)))
            );
        }

        return $this->handlers[$entityType];
    }
}
