<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Mcp\Api\ToolInterface;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * Base for the SEO tools: one tool per action.
 */
abstract class AbstractTool implements ToolInterface
{
    protected const ACL_READ = 'UpturnStudio_Seo::read';
    protected const ACL_EDIT = 'UpturnStudio_Seo::edit';
    protected const ACL_EDIT_URLS = 'UpturnStudio_Seo::edit_urls';

    protected const PAGE_TYPES = ['product', 'category', 'cms_page'];
    protected const ELEMENT_TYPES = ['cms_block', 'widget'];
    private const MAX_LIMIT = 200;

    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     */
    public function __construct(
        private readonly ToolGuard $guard,
        protected readonly StoreResolver $storeResolver
    ) {
    }

    /**
     * What the tool does, written for the model that will choose it.
     *
     * @return string
     */
    abstract protected function description(): string;

    /**
     * Arguments besides store_code, as JSON schema properties.
     *
     * @return array
     */
    abstract protected function properties(): array;

    /**
     * Do the work.
     *
     * @param StoreInterface $store
     * @param array $arguments
     * @param int $adminUserId
     * @return array
     * @throws LocalizedException
     */
    abstract protected function run(StoreInterface $store, array $arguments, int $adminUserId): array;

    /**
     * Names of the arguments that must be given, besides store_code.
     *
     * @return string[]
     */
    protected function required(): array
    {
        return [];
    }

    /**
     * ACL resources the admin must hold.
     *
     * @return string[]
     */
    protected function aclResources(): array
    {
        return [self::ACL_READ];
    }

    /**
     * Whether the tool changes the store. Such tools are off until an admin switches them on.
     *
     * @return bool
     */
    protected function changesData(): bool
    {
        return false;
    }

    /**
     * Whether the tool saves nothing at all, not even a draft.
     *
     * @return bool
     */
    protected function isReadOnly(): bool
    {
        return !$this->changesData();
    }

    /**
     * @inheritdoc
     */
    public function getDefinition(): array
    {
        $description = $this->description();
        if ($this->changesData()) {
            $description .= ' Changes the live store, and only works when an admin has switched on SEO edit tools.';
        }

        return [
            'description' => $description,
            'inputSchema' => $this->object(
                ['store_code' => [
                    'type' => 'string',
                    'description' => 'Store view code; see seo_list_store_views.',
                ]] + $this->properties(),
                array_merge(['store_code'], $this->required())
            ),
            'annotations' => ['readOnlyHint' => $this->isReadOnly()],
        ];
    }

    /**
     * @inheritdoc
     */
    public function execute(int $adminUserId, array $arguments): array
    {
        return $this->guard->run(
            $adminUserId,
            $this->aclResources(),
            $this->changesData(),
            fn (): array => $this->run(
                $this->storeResolver->byCode($arguments['store_code'] ?? null),
                $arguments,
                $adminUserId
            )
        );
    }

    /**
     * An object schema.
     *
     * @param array $properties
     * @param string[] $required
     * @return array
     */
    protected function object(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties ?: (object) []];
        if ($required) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Schema of the paging arguments.
     *
     * @return array
     */
    protected function pagingProperties(): array
    {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Default 50.'],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Use next_offset from the last call.'],
        ];
    }

    /**
     * How many rows to return.
     *
     * @param array $arguments
     * @return int
     * @throws InputException
     */
    protected function limit(array $arguments): int
    {
        return min(self::MAX_LIMIT, max(1, $this->optionalInt($arguments, 'limit') ?? 50));
    }

    /**
     * How many rows to skip.
     *
     * @param array $arguments
     * @return int
     * @throws InputException
     */
    protected function offset(array $arguments): int
    {
        return max(0, $this->optionalInt($arguments, 'offset') ?? 0);
    }

    /**
     * A whole number that may be left out.
     *
     * @param array $arguments
     * @param string $name
     * @return int|null
     * @throws InputException
     */
    protected function optionalInt(array $arguments, string $name): ?int
    {
        $value = $arguments[$name] ?? null;
        if ($value !== null && !is_int($value)) {
            throw new InputException(__('"%1" must be a whole number.', $name));
        }

        return $value;
    }

    /**
     * A text that may be left out.
     *
     * @param array $arguments
     * @param string $name
     * @return string|null
     * @throws InputException
     */
    protected function optionalString(array $arguments, string $name): ?string
    {
        $value = $arguments[$name] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new InputException(__('"%1" must be text.', $name));
        }

        return $value;
    }

    /**
     * A required list of objects.
     *
     * @param array $arguments
     * @param string $name
     * @return array[]
     * @throws InputException
     */
    protected function rows(array $arguments, string $name): array
    {
        $rows = $arguments[$name] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || !$rows || array_filter($rows, 'is_array') !== $rows) {
            throw new InputException(__('"%1" must be a list with at least one object.', $name));
        }

        return $rows;
    }
}
