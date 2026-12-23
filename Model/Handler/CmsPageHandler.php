<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\LengthAdvice;
use UpturnStudio\Seo\Model\Text\ValueValidator;
use UpturnStudio\Seo\Model\Url\RedirectStorage;
use UpturnStudio\Seo\Model\Url\UrlKeyFormatter;

/**
 * SEO fields of CMS pages. A page has one set of values, whichever store views it is shown in.
 */
class CmsPageHandler implements HandlerInterface
{
    private const COLUMNS = [
        'meta_title' => 'meta_title',
        'meta_description' => 'meta_description',
        'meta_keywords' => 'meta_keywords',
        'title' => 'title',
        'content_heading' => 'content_heading',
        'content' => 'content',
        'url_key' => 'identifier',
        'noindex' => 'no_index',
        'nofollow' => 'no_follow',
        'noarchive' => 'no_archive',
    ];
    private const URL_FIELDS = ['url_key', 'noindex', 'nofollow', 'noarchive'];
    private const VARCHAR = 255;
    private const TEXT = 65535;
    private const MEDIUMTEXT = 16000000;

    /**
     * @param PageRepositoryInterface $pageRepository
     * @param GetPageByIdentifierInterface $getPageByIdentifier
     * @param StoreResolver $storeResolver
     * @param ValueValidator $validator
     * @param LengthAdvice $lengthAdvice
     * @param UrlKeyFormatter $urlKeyFormatter
     * @param RedirectStorage $redirects
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly GetPageByIdentifierInterface $getPageByIdentifier,
        private readonly StoreResolver $storeResolver,
        private readonly ValueValidator $validator,
        private readonly LengthAdvice $lengthAdvice,
        private readonly UrlKeyFormatter $urlKeyFormatter,
        private readonly RedirectStorage $redirects,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return array_keys(self::COLUMNS);
    }

    /**
     * @inheritdoc
     */
    public function getAclResources(string $field): array
    {
        return [
            in_array($field, self::URL_FIELDS, true) ? 'UpturnStudio_Seo::edit_urls' : 'UpturnStudio_Seo::edit',
            'Magento_Cms::save',
        ];
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        if (isset($reference['id'])) {
            if (!is_int($reference['id']) && !ctype_digit((string) $reference['id'])) {
                throw new InputException(__('"id" must be a whole number.'));
            }
            $page = $this->pageRepository->getById((int) $reference['id']);
        } elseif (is_string($reference['identifier'] ?? null) && $reference['identifier'] !== '') {
            $page = $this->getPageByIdentifier->execute($reference['identifier'], (int) $store->getId());
        } else {
            throw new InputException(__('Give the CMS page\'s "id" or "identifier".'));
        }
        if (!array_intersect($this->storeIds($page), [Store::DEFAULT_STORE_ID, (int) $store->getId()])) {
            throw new NoSuchEntityException(
                __('CMS page %1 is not shown in store view "%2".', $page->getId(), $store->getCode())
            );
        }

        return (string) $page->getId();
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        $page = $this->pageRepository->getById((int) $key);

        return $page->getIdentifier() . ' – ' . $page->getTitle();
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        $value = $this->pageRepository->getById((int) $key)->getData(self::COLUMNS[$field]);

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
        $page = $this->pageRepository->getById((int) $key);
        $others = $this->otherStoreCodes($page, $store);
        if ($others && ($reference['change_all_store_views'] ?? false) !== true) {
            throw new LocalizedException(__(
                'CMS page "%1" is also shown in: %2. CMS pages have no values per store view, so this would change it '
                . 'there too. Set "change_all_store_views" to true if that is intended.',
                $page->getIdentifier(),
                implode(', ', $others)
            ));
        }

        switch ($field) {
            case 'url_key':
                return implode('/', array_map(
                    fn (string $part): string => $this->urlKeyFormatter->format($part),
                    explode('/', is_string($value) ? trim($value, '/ ') : '')
                ));
            case 'noindex':
            case 'nofollow':
            case 'noarchive':
                if (!$page->hasData(self::COLUMNS[$field])) {
                    throw new LocalizedException(__('Setting %1 needs the MageOS_MetaRobotsTag module.', $field));
                }

                return $this->validator->flag($field, $value);
            case 'content':
                return $this->validator->html($field, $value, self::MEDIUMTEXT, true);
            case 'meta_description':
            case 'meta_keywords':
                return $this->validator->plainText($field, $value, self::TEXT, false);
            default:
                return $this->validator->plainText($field, $value, self::VARCHAR, $field === 'title');
        }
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
        $warnings = $this->lengthAdvice->getWarnings($field, $new->value);
        $others = $this->otherStoreCodes($this->pageRepository->getById((int) $key), $store);
        if ($others) {
            $warnings[] = 'Also changes the page in: ' . implode(', ', $others) . '.';
        }

        return $warnings;
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        $page = $this->pageRepository->getById((int) $key);
        if ($field !== 'url_key') {
            $page->setData(self::COLUMNS[$field], $value->value);
            $this->pageRepository->save($page);
            return;
        }

        $oldPath = (string) $page->getIdentifier();
        $newPath = (string) $value->value;
        $storeIds = $this->shownIn($page);
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            // Going back to an earlier address: the redirect that stands there now has to make way.
            foreach ($storeIds as $storeId) {
                $this->redirects->deleteIfPointsTo($newPath, $oldPath, $storeId);
            }
            $page->setIdentifier($newPath);
            $this->pageRepository->save($page);
            // Core keeps no history for CMS pages.
            foreach ($storeIds as $storeId) {
                $this->redirects->save($oldPath, $storeId, ['target_path' => $newPath, 'redirect_type' => 301]);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Store view IDs a page is assigned to; 0 means all of them.
     *
     * @param Page $page
     * @return int[]
     */
    private function storeIds(Page $page): array
    {
        return array_map('intval', (array) $page->getStores());
    }

    /**
     * The store views a page is really shown in.
     *
     * @param Page $page
     * @return int[]
     */
    private function shownIn(Page $page): array
    {
        $assigned = $this->storeIds($page);
        $all = array_map(static fn (StoreInterface $store): int => (int) $store->getId(), $this->storeResolver->all());

        return in_array(Store::DEFAULT_STORE_ID, $assigned, true) ? $all : array_values(array_intersect($all, $assigned));
    }

    /**
     * Codes of the other store views that show the page.
     *
     * @param Page $page
     * @param StoreInterface $store
     * @return string[]
     */
    private function otherStoreCodes(Page $page, StoreInterface $store): array
    {
        $codes = [];
        foreach ($this->shownIn($page) as $storeId) {
            if ($storeId !== (int) $store->getId()) {
                $codes[] = $this->storeResolver->byId($storeId)->getCode();
            }
        }

        return $codes;
    }
}
