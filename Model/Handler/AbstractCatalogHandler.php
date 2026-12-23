<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Framework\Exception\InputException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\ResourceModel\AttributeValues;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\LengthAdvice;
use UpturnStudio\Seo\Model\Text\ValueValidator;
use UpturnStudio\Seo\Model\Url\UrlKeyFormatter;

/**
 * What products and categories have in common: their SEO fields are attributes with a value per store view.
 */
abstract class AbstractCatalogHandler implements HandlerInterface
{
    protected const ACL_EDIT = 'UpturnStudio_Seo::edit';
    protected const ACL_EDIT_URLS = 'UpturnStudio_Seo::edit_urls';

    private const ROBOTS = ['noindex', 'nofollow', 'noarchive'];
    private const VARCHAR = 255;
    private const TEXT = 65535;

    /**
     * @param AttributeValues $attributeValues
     * @param StoreResolver $storeResolver
     * @param ValueValidator $validator
     * @param LengthAdvice $lengthAdvice
     * @param UrlKeyFormatter $urlKeyFormatter
     */
    public function __construct(
        protected readonly AttributeValues $attributeValues,
        protected readonly StoreResolver $storeResolver,
        private readonly ValueValidator $validator,
        private readonly LengthAdvice $lengthAdvice,
        private readonly UrlKeyFormatter $urlKeyFormatter
    ) {
    }

    /**
     * EAV entity type code.
     *
     * @return string
     */
    abstract protected function entityType(): string;

    /**
     * Attribute code behind each field.
     *
     * @return array<string, string>
     */
    abstract protected function attributes(): array;

    /**
     * Core ACL resource for editing this kind of entity.
     *
     * @return string
     */
    abstract protected function coreAclResource(): string;

    /**
     * Save an ordinary attribute.
     *
     * @param int $entityId
     * @param string $code
     * @param FieldValue $value
     * @param StoreInterface $store
     * @return void
     */
    abstract protected function writeAttribute(
        int $entityId,
        string $code,
        FieldValue $value,
        StoreInterface $store
    ): void;

    /**
     * Save the URL key and redirect the old address to the new one.
     *
     * @param int $entityId
     * @param FieldValue $value
     * @param StoreInterface $store
     * @return void
     */
    abstract protected function writeUrlKey(int $entityId, FieldValue $value, StoreInterface $store): void;

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return array_keys($this->attributes());
    }

    /**
     * @inheritdoc
     */
    public function getAclResources(string $field): array
    {
        $isUrlField = $field === 'url_key' || in_array($field, self::ROBOTS, true);

        return [$isUrlField ? self::ACL_EDIT_URLS : self::ACL_EDIT, $this->coreAclResource()];
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        return $this->attributeValues->read(
            $this->entityType(),
            (int) $key,
            $this->attributes()[$field],
            (int) $store->getId(),
            $this->storeResolver->isSingleStore()
        );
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
        $attribute = $this->attributeValues->attribute($this->entityType(), $this->attributes()[$field]);
        if ($field === 'url_key') {
            return $this->urlKeyFormatter->format($value);
        }
        if (in_array($field, self::ROBOTS, true)) {
            return $this->validator->flag($field, $value);
        }

        $maxLength = $attribute->getBackendType() === 'text' ? self::TEXT : self::VARCHAR;
        $required = (bool) $attribute->getIsRequired();

        return in_array($field, ['description', 'short_description'], true)
            ? $this->validator->html($field, $value, $maxLength, $required)
            : $this->validator->plainText($field, $value, $maxLength, $required);
    }

    /**
     * @inheritdoc
     */
    public function canInherit(string $field): bool
    {
        return !$this->storeResolver->isSingleStore();
    }

    /**
     * @inheritdoc
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array
    {
        return $this->lengthAdvice->getWarnings($field, $new->value);
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        if ($field === 'url_key') {
            $this->writeUrlKey((int) $key, $value, $store);
            return;
        }

        $this->writeAttribute((int) $key, $this->attributes()[$field], $value, $store);
    }

    /**
     * Read a whole number the caller used to identify an entity.
     *
     * @param array $reference
     * @return int|null
     * @throws InputException
     */
    protected function idFrom(array $reference): ?int
    {
        if (!isset($reference['id'])) {
            return null;
        }
        if (!is_int($reference['id']) && !ctype_digit((string) $reference['id'])) {
            throw new InputException(__('"id" must be a whole number.'));
        }

        return (int) $reference['id'];
    }

    /**
     * The value that applies when the store view has none of its own.
     *
     * @param int $entityId
     * @param string $code
     * @return string|null
     */
    protected function defaultValue(int $entityId, string $code): ?string
    {
        return $this->attributeValues->read($this->entityType(), $entityId, $code, 0, false)->value;
    }
}
