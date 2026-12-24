<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Handler;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Widget\Model\ResourceModel\Widget\Instance as InstanceResource;
use Magento\Widget\Model\Widget as WidgetConfig;
use Magento\Widget\Model\Widget\Instance;
use Magento\Widget\Model\Widget\InstanceFactory;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Change\HandlerInterface;
use UpturnStudio\Seo\Model\Text\ValueValidator;

/**
 * Title, order and parameters of the widgets under Content > Widgets. Where a widget is shown is left as it is.
 */
class WidgetHandler implements HandlerInterface
{
    public const PARAMETERS = 'parameters';

    private const COLUMNS = [
        'title' => 'title',
        'sort_order' => 'sort_order',
        self::PARAMETERS => 'widget_parameters',
    ];
    private const CACHE_TYPES = ['layout', 'block_html', 'full_page'];
    private const VARCHAR = 255;
    private const TEXT = 65535;
    private const SMALLINT = 65535;

    /**
     * @param InstanceFactory $instanceFactory
     * @param InstanceResource $instanceResource
     * @param WidgetConfig $widgetConfig
     * @param BlockRepositoryInterface $blockRepository
     * @param PageRepositoryInterface $pageRepository
     * @param StoreAssignment $storeAssignment
     * @param ValueValidator $validator
     * @param Json $json
     * @param TypeListInterface $cacheTypes
     */
    public function __construct(
        private readonly InstanceFactory $instanceFactory,
        private readonly InstanceResource $instanceResource,
        private readonly WidgetConfig $widgetConfig,
        private readonly BlockRepositoryInterface $blockRepository,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly StoreAssignment $storeAssignment,
        private readonly ValueValidator $validator,
        private readonly Json $json,
        private readonly TypeListInterface $cacheTypes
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
        return ['UpturnStudio_Seo::edit', 'Magento_Widget::widget_instance'];
    }

    /**
     * @inheritdoc
     */
    public function resolveKey(array $reference, StoreInterface $store): string
    {
        $id = $reference['id'] ?? null;
        if (!is_int($id)) {
            throw new InputException(__('Give the widget\'s "id"; seo_list_widgets lists them.'));
        }
        $widget = $this->widget((string) $id);
        if (!$this->storeAssignment->includes((array) $widget->getStoreIds(), $store)) {
            throw new NoSuchEntityException(
                __('Widget %1 is not shown in store view "%2".', $id, $store->getCode())
            );
        }

        return (string) $id;
    }

    /**
     * @inheritdoc
     */
    public function getLabel(string $key, StoreInterface $store): string
    {
        return (string) $this->widget($key)->getTitle();
    }

    /**
     * @inheritdoc
     */
    public function read(string $key, string $field, StoreInterface $store): FieldValue
    {
        $value = $this->widget($key)->getData(self::COLUMNS[$field]);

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
        $widget = $this->widget($key);
        $this->storeAssignment->requireConsent(
            sprintf('Widget "%s"', $widget->getTitle()),
            (array) $widget->getStoreIds(),
            $store,
            $reference
        );

        switch ($field) {
            case self::PARAMETERS:
                return $this->mergeParameters($widget, $value);
            case 'sort_order':
                if (!is_int($value) || $value < 0 || $value > self::SMALLINT) {
                    throw new InputException(__('sort_order must be a whole number from 0 to %1.', self::SMALLINT));
                }

                return (string) $value;
            default:
                return $this->validator->plainText($field, $value, self::VARCHAR, true);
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
        $warnings = $this->storeAssignment->getWarnings((array) $this->widget($key)->getStoreIds(), $store);
        if ($field === 'title') {
            $warnings[] = 'This title is only shown in the admin. A heading visitors see is in "parameters".';
        } else {
            $warnings[] = 'Visitors see this once the layout, block and page caches have been refreshed '
                . 'under System > Cache Management.';
        }

        return $warnings;
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $field, FieldValue $value, StoreInterface $store): void
    {
        $widget = $this->widget($key);
        $widget->setData(self::COLUMNS[$field], $value->value);
        // Core deletes every placement that is not handed back the way the admin form posts it.
        $widget->setData('page_groups', array_map($this->toFormPlacement(...), (array) $widget->getData('page_groups')));
        $this->instanceResource->save($widget);
        // Core only does this in the admin area, which the connector does not run in.
        $this->cacheTypes->invalidate(self::CACHE_TYPES);
    }

    /**
     * A placement as the admin's widget form posts it.
     *
     * @param array $row Row of widget_instance_page
     * @return array
     */
    private function toFormPlacement(array $row): array
    {
        return [
            'page_group' => $row['page_group'],
            $row['page_group'] => [
                'page_id' => $row['page_id'],
                'layout_handle' => $row['layout_handle'],
                'for' => $row['page_for'],
                'block' => $row['block_reference'],
                'entities' => $row['entities'],
                'template' => $row['page_template'],
            ],
        ];
    }

    /**
     * Put the given parameters over the current ones.
     *
     * @param Instance $widget
     * @param mixed $given
     * @return string
     * @throws InputException
     */
    private function mergeParameters(Instance $widget, mixed $given): string
    {
        if (!is_array($given) || !$given || array_is_list($given)) {
            throw new InputException(__('parameters must be an object, such as {"title": "New in"}.'));
        }

        $current = $widget->getWidgetParameters();
        $known = $this->knownParameters($widget) + $current;
        // The template belongs to each placement, and conditions are a structure only the admin form can build safely.
        unset($known['template'], $known['condition'], $known['conditions']);
        foreach ($given as $name => $value) {
            if (!isset($known[$name]) && !array_key_exists($name, $known)) {
                throw new InputException(__(
                    'This widget has no parameter "%1" that can be set. It has: %2.',
                    $name,
                    implode(', ', array_keys($known)) ?: 'none'
                ));
            }
            if (is_array($current[$name] ?? null) || !(is_string($value) || is_int($value) || is_bool($value))) {
                throw new InputException(__('Parameter "%1" can only be set to one text or number.', $name));
            }
            $value = is_bool($value) ? (string) (int) $value : (string) $value;
            $current[$name] = $this->validator->html((string) $name, $value, self::TEXT, false);
            $this->checkReference((string) $name, $current[$name]);
        }

        $json = $this->json->serialize($current);
        if (strlen($json) > self::TEXT) {
            throw new InputException(__('The parameters are too long to be stored.'));
        }

        return $json;
    }

    /**
     * Parameters the widget's type declares.
     *
     * @param Instance $widget
     * @return array
     */
    private function knownParameters(Instance $widget): array
    {
        $type = $this->widgetConfig->getWidgetByClassType($widget->getType());

        return array_fill_keys(array_keys($type['parameters'] ?? []), null);
    }

    /**
     * Refuse a block or page that does not exist, which would leave a gap on the page.
     *
     * @param string $name
     * @param string $value
     * @return void
     * @throws NoSuchEntityException
     */
    private function checkReference(string $name, string $value): void
    {
        match ($name) {
            'block_id' => $this->blockRepository->getById($value),
            'page_id' => $this->pageRepository->getById($value),
            default => null,
        };
    }

    /**
     * Load a widget with its placements.
     *
     * @param string $key
     * @return Instance
     * @throws NoSuchEntityException
     */
    private function widget(string $key): Instance
    {
        $widget = $this->instanceFactory->create();
        $this->instanceResource->load($widget, (int) $key);
        if (!$widget->getId()) {
            throw new NoSuchEntityException(__('There is no widget %1.', $key));
        }

        return $widget;
    }
}
