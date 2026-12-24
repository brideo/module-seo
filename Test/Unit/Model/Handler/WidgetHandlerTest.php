<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Handler;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Widget\Model\ResourceModel\Widget\Instance as InstanceResource;
use Magento\Widget\Model\Widget as WidgetConfig;
use Magento\Widget\Model\Widget\Instance;
use Magento\Widget\Model\Widget\InstanceFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Change\FieldValue;
use UpturnStudio\Seo\Model\Handler\StoreAssignment;
use UpturnStudio\Seo\Model\Handler\WidgetHandler;
use UpturnStudio\Seo\Model\Text\ValueValidator;

#[CoversClass(WidgetHandler::class)]
class WidgetHandlerTest extends TestCase
{
    private array $data = [
        'title' => 'Sale',
        'widget_parameters' => '{"block_id":"3","conditions":{"1":"x"}}',
        'page_groups' => [[
            'page_id' => '9',
            'page_group' => 'all_pages',
            'layout_handle' => 'default',
            'page_for' => 'all',
            'block_reference' => 'sidebar.main',
            'entities' => '',
            'page_template' => 'a.phtml',
        ]],
    ];

    public function testGivenParametersAreMergedOverTheCurrentOnes(): void
    {
        $this->assertSame(
            '{"block_id":"3","conditions":{"1":"x"},"title":"New in"}',
            $this->normalise('parameters', ['title' => 'New in'])
        );
    }

    #[DataProvider('refused')]
    public function testBadValuesAreRefused(string $field, mixed $value): void
    {
        $this->expectException(InputException::class);
        $this->normalise($field, $value);
    }

    public static function refused(): array
    {
        return [
            'not an object' => ['parameters', 'x'],
            'a list' => ['parameters', ['x']],
            'unknown name' => ['parameters', ['nope' => 'x']],
            'conditions' => ['parameters', ['conditions' => 'x']],
            'template' => ['parameters', ['template' => 'x.phtml']],
            'nested value' => ['parameters', ['title' => ['x']]],
            'script' => ['parameters', ['title' => '<script>x</script>']],
            'negative order' => ['sort_order', -1],
            'order as text' => ['sort_order', '1'],
        ];
    }

    public function testABlockThatDoesNotExistIsRefused(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->normalise('parameters', ['block_id' => 404]);
    }

    public function testSavingHandsBackThePlacementsInTheAdminFormsShape(): void
    {
        $resource = $this->createMock(InstanceResource::class);
        $resource->expects($this->once())->method('save');

        $this->handler($resource)->write(
            '4',
            'title',
            new FieldValue('New', true),
            $this->createStub(StoreInterface::class)
        );

        $this->assertSame('New', $this->data['title']);
        $this->assertSame([[
            'page_group' => 'all_pages',
            'all_pages' => [
                'page_id' => '9',
                'layout_handle' => 'default',
                'for' => 'all',
                'block' => 'sidebar.main',
                'entities' => '',
                'template' => 'a.phtml',
            ],
        ]], $this->data['page_groups']);
    }

    private function normalise(string $field, mixed $value): ?string
    {
        return $this->handler($this->createStub(InstanceResource::class))
            ->normalise('4', $field, $value, $this->createStub(StoreInterface::class), []);
    }

    private function handler(InstanceResource $resource): WidgetHandler
    {
        $widget = $this->createStub(Instance::class);
        $widget->method('getId')->willReturn(4);
        $widget->method('getType')->willReturn('Some\Widget');
        $widget->method('getStoreIds')->willReturn(['0']);
        $widget->method('getWidgetParameters')->willReturn(json_decode($this->data['widget_parameters'], true));
        $widget->method('getData')->willReturnCallback(fn (string $key): mixed => $this->data[$key] ?? null);
        $widget->method('setData')->willReturnCallback(function (string $key, mixed $value) use ($widget): Instance {
            $this->data[$key] = $value;

            return $widget;
        });
        $blocks = $this->createStub(BlockRepositoryInterface::class);
        $blocks->method('getById')->willThrowException(new NoSuchEntityException(new Phrase('No block')));

        return new WidgetHandler(
            $this->createConfiguredStub(InstanceFactory::class, ['create' => $widget]),
            $resource,
            $this->createConfiguredStub(
                WidgetConfig::class,
                ['getWidgetByClassType' => ['parameters' => ['title' => [], 'template' => [], 'conditions' => []]]]
            ),
            $blocks,
            $this->createStub(PageRepositoryInterface::class),
            $this->createStub(StoreAssignment::class),
            new ValueValidator(),
            new Json(),
            $this->createStub(TypeListInterface::class)
        );
    }
}
