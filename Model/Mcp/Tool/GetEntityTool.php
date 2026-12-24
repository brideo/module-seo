<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp\Tool;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\Mcp\AbstractTool;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;
use UpturnStudio\Seo\Model\ResourceModel\ImageLabels;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * MCP tool: seo_get_entity.
 */
class GetEntityTool extends AbstractTool
{
    private const ENTITY_TYPES = [...self::PAGE_TYPES, ...self::ELEMENT_TYPES];

    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param HandlerPool $handlerPool
     * @param PageSource $pageSource
     * @param ImageLabels $imageLabels
     * @param UrlFinderInterface $urlFinder
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly HandlerPool $handlerPool,
        private readonly PageSource $pageSource,
        private readonly ImageLabels $imageLabels,
        private readonly UrlFinderInterface $urlFinder
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'seo_get_entity';
    }

    /**
     * @inheritdoc
     */
    protected function description(): string
    {
        return 'Returns every field of one product, category, CMS page, CMS block or widget in a store view, in full, with whether each '
            . 'value is the store view\'s own or inherited, plus its address and image alt texts. '
            . 'Identify it by entity_type with id, sku or identifier, or by its url.';
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        return [
            'entity_type' => ['type' => 'string', 'enum' => self::ENTITY_TYPES],
            'id' => ['type' => 'integer'],
            'sku' => ['type' => 'string', 'description' => 'In place of a product ID.'],
            'identifier' => ['type' => 'string', 'description' => 'In place of a CMS page or block ID.'],
            'url' => ['type' => 'string', 'description' => 'Address or path of the page, in place of all of the above.'],
        ];
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $url = $this->optionalString($arguments, 'url');
        if ($url !== null) {
            $arguments = $this->findByUrl($url, $store);
        }
        $type = $arguments['entity_type'] ?? null;
        if (!in_array($type, self::ENTITY_TYPES, true)) {
            throw new InputException(__('"entity_type" must be one of: %1.', implode(', ', self::ENTITY_TYPES)));
        }

        $handler = $this->handlerPool->get($type);
        $key = $handler->resolveKey($arguments, $store);
        $fields = [];
        foreach ($handler->getFields() as $field) {
            try {
                $value = $handler->read($key, $field, $store);
                $fields[$field] = ['value' => $value->value, 'inherited' => !$value->isSet && $value->value !== null];
            } catch (LocalizedException) {
                // The store does not have this field, such as noindex without its module.
                continue;
            }
        }

        $result = [
            'store_code' => $store->getCode(),
            'entity_type' => $type,
            'id' => (int) $key,
            'label' => $handler->getLabel($key, $store),
            'fields' => $fields,
        ];
        if (in_array($type, self::PAGE_TYPES, true)) {
            $path = $this->pageSource->getPaths($type, $store, [(int) $key])[(int) $key] ?? null;
            $result['url'] = $path === null ? null : $store->getBaseUrl(UrlInterface::URL_TYPE_LINK) . $path;
        }
        if ($type === HandlerPool::PRODUCT) {
            $result['images'] = $this->imageLabels->getImages((int) $key, (int) $store->getId());
        }

        return $result;
    }

    /**
     * Find the page at an address.
     *
     * @param string $url
     * @param StoreInterface $store
     * @return array
     * @throws NoSuchEntityException
     */
    private function findByUrl(string $url, StoreInterface $store): array
    {
        $baseUrl = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        $path = str_starts_with($url, $baseUrl)
            ? substr($url, strlen($baseUrl))
            : (string) parse_url($url, PHP_URL_PATH);
        $path = rawurldecode(trim((string) preg_replace('/[?#].*$/s', '', $path), '/'));
        if ($path === '') {
            foreach ($this->pageSource->getPaths(HandlerPool::CMS_PAGE, $store) as $id => $pagePath) {
                if ($pagePath === '') {
                    return ['entity_type' => HandlerPool::CMS_PAGE, 'id' => (int) $id];
                }
            }
        }

        $rewrite = $this->urlFinder->findOneByData(['request_path' => $path, 'store_id' => (int) $store->getId()]);
        if ($rewrite && $rewrite->getRedirectType()) {
            throw new NoSuchEntityException(__('"%1" redirects to "%2".', $path, $rewrite->getTargetPath()));
        }
        $type = $rewrite ? str_replace('-', '_', (string) $rewrite->getEntityType()) : null;
        if (!in_array($type, self::PAGE_TYPES, true)) {
            throw new NoSuchEntityException(__('There is no product, category or CMS page at "%1".', $path));
        }

        return ['entity_type' => $type, 'id' => (int) $rewrite->getEntityId()];
    }
}
