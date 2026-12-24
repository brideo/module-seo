<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Cms\Model\Block;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\Text\ValueValidator;

/**
 * Title, content and status of CMS blocks.
 */
class CmsBlockHandler implements HandlerInterface
{
    private const FIELDS = ['title', 'content', 'is_active'];
    private const VARCHAR = 255;
    private const MEDIUMTEXT = 16000000;

    /**
     * @param BlockRepositoryInterface $blockRepository
     * @param GetBlockByIdentifierInterface $getBlockByIdentifier
     * @param StoreAssignment $storeAssignment
     * @param ValueValidator $validator
     */
    public function __construct(
        private readonly BlockRepositoryInterface $blockRepository,
        private readonly GetBlockByIdentifierInterface $getBlockByIdentifier,
        private readonly StoreAssignment $storeAssignment,
        private readonly ValueValidator $validator
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return self::FIELDS;
    }

    /**
     * @inheritdoc
     */
    public function getAclResources(string $field): array
    {
        return ['UpturnStudio_Seo::edit', 'Magento_Cms::block'];
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        $id = $reference['id'] ?? null;
        $identifier = $reference['identifier'] ?? null;
        if (is_int($id)) {
            $block = $this->blockRepository->getById($id);
        } elseif (is_string($identifier) && $identifier !== '') {
            $block = $this->getBlockByIdentifier->execute($identifier, (int) $store->getId());
        } else {
            throw new InputException(__('Give the CMS block\'s "id" or "identifier".'));
        }
        if (!$this->storeAssignment->includes((array) $block->getStores(), $store)) {
            throw new NoSuchEntityException(
                __('CMS block %1 is not shown in store view "%2".', $block->getId(), $store->getCode())
            );
        }

        return (string) $block->getId();
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        $block = $this->block($key);

        return $block->getIdentifier() . ' – ' . $block->getTitle();
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        $value = $this->block($key)->getData($field);

        return new FieldValue($value === null ? null : (string) $value, $value !== null);
    }

    /**
     * @inheritdoc
     */
    public function normalise(
        string $key,
        string $field,
        mixed $value,
        StoreInterface $store,
        array $reference
    ): ?string {
        $block = $this->block($key);
        $this->storeAssignment->requireConsent(
            sprintf('CMS block "%s"', $block->getIdentifier()),
            (array) $block->getStores(),
            $store,
            $reference
        );

        return match ($field) {
            'is_active' => $this->validator->flag($field, $value),
            'content' => $this->validator->html($field, $value, self::MEDIUMTEXT, true),
            default => $this->validator->plainText($field, $value, self::VARCHAR, true),
        };
    }

    /**
     * @inheritdoc
     */
    public function canInherit(string $field): bool
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array
    {
        $warnings = $this->storeAssignment->getWarnings((array) $this->block($key)->getStores(), $store);
        if ($field === 'is_active' && $new->value === '0') {
            $warnings[] = 'The block disappears from every page that shows it.';
        }

        return $warnings;
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        $block = $this->block($key);
        $block->setData($field, $value->value);
        $this->blockRepository->save($block);
    }

    /**
     * Load a block.
     *
     * @param string $key
     * @return Block
     * @throws NoSuchEntityException
     */
    private function block(string $key): Block
    {
        /** @var Block $block */
        $block = $this->blockRepository->getById((int) $key);

        return $block;
    }
}
