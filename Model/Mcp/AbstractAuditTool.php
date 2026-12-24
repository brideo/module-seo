<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp;

use Magento\Framework\Exception\InputException;
use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Audit\AuditInterface;
use UpturnStudio\Seo\Model\Audit\IssueList;
use UpturnStudio\Seo\Model\StoreResolver;

/**
 * Base for the audit tools, which all count issues and list a page of them.
 */
abstract class AbstractAuditTool extends AbstractTool
{
    /**
     * @param ToolGuard $guard
     * @param StoreResolver $storeResolver
     * @param AuditInterface $audit
     */
    public function __construct(
        ToolGuard $guard,
        StoreResolver $storeResolver,
        private readonly AuditInterface $audit
    ) {
        parent::__construct($guard, $storeResolver);
    }

    /**
     * Names of the issues the audit can report.
     *
     * @return string[]
     */
    abstract protected function issues(): array;

    /**
     * Kinds of entity the audit can check.
     *
     * @return string[]
     */
    protected function entityTypes(): array
    {
        return self::PAGE_TYPES;
    }

    /**
     * Whether the caller can choose what kinds of page to check.
     *
     * @return bool
     */
    protected function hasEntityTypes(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    protected function properties(): array
    {
        $properties = [
            'issue' => [
                'type' => 'string',
                'enum' => $this->issues(),
                'description' => 'Only list this issue. The summary always counts all of them.',
            ],
        ];
        if ($this->hasEntityTypes()) {
            $properties['entity_types'] = [
                'type' => 'array',
                'items' => ['type' => 'string', 'enum' => $this->entityTypes()],
                'description' => 'What to check. Default: everything.',
            ];
        }

        return $properties + $this->pagingProperties();
    }

    /**
     * @inheritdoc
     */
    protected function run(StoreInterface $store, array $arguments, int $adminUserId): array
    {
        $issue = $this->optionalString($arguments, 'issue');
        if ($issue !== null && !in_array($issue, $this->issues(), true)) {
            throw new InputException(__('"issue" must be one of: %1.', implode(', ', $this->issues())));
        }
        $types = $arguments['entity_types'] ?? $this->entityTypes();
        if (!is_array($types) || !$types || array_diff($types, $this->entityTypes())) {
            throw new InputException(__('"entity_types" can contain: %1.', implode(', ', $this->entityTypes())));
        }

        $issues = new IssueList($this->limit($arguments), $this->offset($arguments), $issue);
        $facts = $this->audit->run($store, array_values(array_unique($types)), $issues, $this->options($arguments));

        return ['store_code' => $store->getCode()] + $facts + $issues->toArray();
    }

    /**
     * Settings of this particular audit.
     *
     * @param array $arguments
     * @return array
     */
    protected function options(array $arguments): array
    {
        return [];
    }
}
