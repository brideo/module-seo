<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\InputException;
use Magento\Robots\Model\Config\Value as RobotsConfig;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use UpturnStudio\Seo\Model\CacheCleaner;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Url\RobotsRulesFactory;

/**
 * The robots.txt instructions. Magento keeps them per website, not per store view.
 */
class RobotsTxtHandler implements HandlerInterface
{
    public const FIELD = 'instructions';
    private const PATH = 'design/search_engine_robots/custom_instructions';
    private const MAX_LENGTH = 60000;

    /**
     * @param ReinitableConfigInterface $config
     * @param WriterInterface $configWriter
     * @param TypeListInterface $cacheTypeList
     * @param ResourceConnection $resource
     * @param StoreResolver $storeResolver
     * @param RobotsRulesFactory $robotsRulesFactory
     * @param CacheCleaner $cacheCleaner
     */
    public function __construct(
        private readonly ReinitableConfigInterface $config,
        private readonly WriterInterface $configWriter,
        private readonly TypeListInterface $cacheTypeList,
        private readonly ResourceConnection $resource,
        private readonly StoreResolver $storeResolver,
        private readonly RobotsRulesFactory $robotsRulesFactory,
        private readonly CacheCleaner $cacheCleaner
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return [self::FIELD];
    }

    /**
     * @inheritdoc
     */
    public function getAclResources(string $field): array
    {
        return ['UpturnStudio_Seo::edit_urls', 'Magento_Config::config_design'];
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        return (string) $store->getWebsiteId();
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        return 'robots.txt of website ' . $key;
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        $value = $this->config->getValue(self::PATH, ScopeInterface::SCOPE_WEBSITE, (int) $key);
        $connection = $this->resource->getConnection();
        $isSet = (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('core_config_data'), ['config_id'])
                ->where('path = ?', self::PATH)
                ->where('scope = ?', ScopeInterface::SCOPE_WEBSITES)
                ->where('scope_id = ?', (int) $key)
        );

        return new FieldValue($value === null ? null : (string) $value, $isSet);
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
        if (!is_string($value) || trim($value) === '' || strlen($value) > self::MAX_LENGTH) {
            throw new InputException(__('"instructions" must be the full robots.txt rules, as text.'));
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if (preg_match('/[<>]/', $value)) {
            throw new InputException(__('"instructions" must not contain HTML.'));
        }
        if (!$this->robotsRulesFactory->create(['robotsTxt' => $value])->isAllowed('/')) {
            throw new InputException(
                __('These rules block every crawler from the home page. If that is really intended, set them in the admin.')
            );
        }

        return $value;
    }

    /**
     * @inheritdoc
     */
    public function canInherit(string $field): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function getWarnings(string $key, string $field, FieldValue $new, StoreInterface $store): array
    {
        $others = [];
        foreach ($this->storeResolver->all() as $other) {
            if ((int) $other->getWebsiteId() === (int) $key && $other->getId() !== $store->getId()) {
                $others[] = $other->getCode();
            }
        }

        return $others
            ? ['robots.txt belongs to the website, so this also applies to: ' . implode(', ', $others) . '.']
            : [];
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        if ($value->isSet) {
            $this->configWriter->save(self::PATH, (string) $value->value, ScopeInterface::SCOPE_WEBSITES, (int) $key);
        } else {
            $this->configWriter->delete(self::PATH, ScopeInterface::SCOPE_WEBSITES, (int) $key);
        }
        $this->cacheTypeList->cleanType('config');
        $this->config->reinit();

        $tags = [RobotsConfig::CACHE_TAG];
        foreach ($this->storeResolver->all() as $other) {
            if ((int) $other->getWebsiteId() === (int) $key) {
                $tags[] = RobotsConfig::CACHE_TAG . '_' . $other->getId();
            }
        }
        $this->cacheCleaner->cleanTags($tags);
    }
}
