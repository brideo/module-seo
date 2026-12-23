<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Change;

use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Api\Data\StoreInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Mcp\Model\Oauth\AdminAclChecker;
use UpturnStudio\Seo\Model\ResourceModel\ChangeStorage;
use UpturnStudio\Seo\Model\StoreResolver;
use UpturnStudio\Seo\Model\Text\PlainText;

/**
 * Proposes, applies and reverts changes.
 *
 * Every edit goes through here, whichever tool asked for it, so each one is recorded with the value it replaced.
 */
class ChangeService
{
    public const MAX_CHANGES = 200;
    public const STATUSES = [
        ChangeStorage::PROPOSED,
        ChangeStorage::APPLYING,
        ChangeStorage::APPLIED,
        ChangeStorage::PARTLY_APPLIED,
        ChangeStorage::FAILED,
        ChangeStorage::REVERTED,
        ChangeStorage::PARTLY_REVERTED,
    ];

    /**
     * @param HandlerPool $handlerPool
     * @param ChangeStorage $storage
     * @param StoreResolver $storeResolver
     * @param AdminAclChecker $aclChecker
     * @param PlainText $plainText
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly HandlerPool $handlerPool,
        private readonly ChangeStorage $storage,
        private readonly StoreResolver $storeResolver,
        private readonly AdminAclChecker $aclChecker,
        private readonly PlainText $plainText,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Save changes for review without touching the store.
     *
     * @param int $adminUserId
     * @param StoreInterface $store
     * @param array[] $requests Each with entity_type, reference, field, and value or use_default
     * @param string $source
     * @param string|null $note
     * @return array
     * @throws LocalizedException When nothing in the request can be used
     */
    public function propose(
        int $adminUserId,
        StoreInterface $store,
        array $requests,
        string $source,
        ?string $note = null
    ): array {
        if (!$requests) {
            throw new InputException(__('There is nothing to change.'));
        }
        if (count($requests) > self::MAX_CHANGES) {
            throw new InputException(
                __('%1 changes were sent; at most %2 are allowed per call.', count($requests), self::MAX_CHANGES)
            );
        }

        $changes = $warnings = $rejected = $unchanged = $seen = [];
        foreach ($requests as $request) {
            try {
                [$change, $changeWarnings] = $this->prepare($adminUserId, $store, $request);
                if ($change === null) {
                    $unchanged[] = $this->identify($request);
                    continue;
                }
                $id = $change['entity_type'] . '|' . $change['entity_key'] . '|' . $change['field'];
                if (isset($seen[$id])) {
                    throw new InputException(__('This field is in the request more than once.'));
                }
                $seen[$id] = true;
                $changes[] = $change;
                $warnings[] = $changeWarnings;
            } catch (LocalizedException $e) {
                $rejected[] = $this->identify($request) + ['reason' => $e->getMessage()];
            }
        }

        if (!$changes) {
            if (!$rejected) {
                return ['batch_id' => null, 'message' => 'Every value is already as requested.', 'unchanged' => $unchanged];
            }
            throw new InputException(__(
                'Nothing can be changed. %1',
                implode(' ', array_unique(array_column($rejected, 'reason')))
            ));
        }

        $batchId = $this->storage->create(
            [
                'store_id' => (int) $store->getId(),
                'status' => ChangeStorage::PROPOSED,
                'source' => $source,
                'note' => $note === null ? null : mb_substr($note, 0, 255),
                'created_by' => $adminUserId,
            ],
            $changes
        );

        $result = $this->describe($batchId);
        foreach ($result['changes'] as $index => $row) {
            if ($warnings[$index]) {
                $result['changes'][$index]['warnings'] = $warnings[$index];
            }
        }

        return $result + array_filter(['rejected' => $rejected, 'unchanged' => $unchanged]);
    }

    /**
     * Record and apply changes in one go.
     *
     * @param int $adminUserId
     * @param StoreInterface $store
     * @param array[] $requests
     * @param string $source
     * @return array
     * @throws LocalizedException
     */
    public function change(int $adminUserId, StoreInterface $store, array $requests, string $source): array
    {
        $proposal = $this->propose($adminUserId, $store, $requests, $source);
        if ($proposal['batch_id'] === null) {
            return $proposal;
        }

        $result = $this->apply($adminUserId, $proposal['batch_id']);
        foreach ($result['changes'] as $index => $row) {
            if (isset($proposal['changes'][$index]['warnings'])) {
                $result['changes'][$index]['warnings'] = $proposal['changes'][$index]['warnings'];
            }
        }

        return $result + array_intersect_key($proposal, ['rejected' => 1, 'unchanged' => 1]);
    }

    /**
     * Apply a proposed batch. A value that has changed since it was proposed is left alone.
     *
     * @param int $adminUserId
     * @param int $batchId
     * @return array
     * @throws LocalizedException
     */
    public function apply(int $adminUserId, int $batchId): array
    {
        $batch = $this->batch($batchId);
        $changes = $this->storage->getChanges($batchId);
        $this->authorise($adminUserId, $changes);
        $store = $this->storeResolver->byId((int) $batch['store_id']);

        if (!$this->storage->claim($batchId, ChangeStorage::PROPOSED, ChangeStorage::APPLYING)) {
            throw new LocalizedException(
                __('Batch %1 cannot be applied: its status is "%2".', $batchId, $this->batch($batchId)['status'])
            );
        }
        $this->storage->updateBatch($batchId, ['applied_by' => $adminUserId, 'applied_at' => $this->now()]);

        $applied = 0;
        foreach ($changes as $change) {
            [$status, $message] = $this->move($change, $store, $this->old($change), $this->new($change));
            $this->storage->updateChange(
                (int) $change['change_id'],
                $status === true ? ChangeStorage::APPLIED : $status,
                $message
            );
            $applied += $status === true ? 1 : 0;
        }
        $this->storage->updateBatch($batchId, ['status' => match ($applied) {
            count($changes) => ChangeStorage::APPLIED,
            0 => ChangeStorage::FAILED,
            default => ChangeStorage::PARTLY_APPLIED,
        }]);

        return $this->describe($batchId);
    }

    /**
     * Put back the values a batch replaced. A value that was edited again since is left alone.
     *
     * @param int $adminUserId
     * @param int $batchId
     * @param int[] $changeIds Only these changes; empty for all
     * @return array
     * @throws LocalizedException
     */
    public function revert(int $adminUserId, int $batchId, array $changeIds = []): array
    {
        $batch = $this->batch($batchId);
        $changes = array_filter(
            $this->storage->getChanges($batchId),
            static fn (array $change): bool => $change['status'] === ChangeStorage::APPLIED
                && (!$changeIds || in_array((int) $change['change_id'], $changeIds, true))
        );
        if (!$changes) {
            throw new LocalizedException(__('Batch %1 has no applied changes to revert.', $batchId));
        }
        $this->authorise($adminUserId, $changes);
        $store = $this->storeResolver->byId((int) $batch['store_id']);

        // Last change first, so that changes which built on each other unwind.
        foreach (array_reverse($changes) as $change) {
            [$status, $message] = $this->move($change, $store, $this->new($change), $this->old($change));
            $this->storage->updateChange(
                (int) $change['change_id'],
                $status === true ? ChangeStorage::REVERTED : ChangeStorage::APPLIED,
                $status === true ? $message : 'Not reverted: ' . $message
            );
        }

        $left = array_filter(
            $this->storage->getChanges($batchId),
            static fn (array $change): bool => $change['status'] === ChangeStorage::APPLIED
        );
        $this->storage->updateBatch($batchId, [
            'status' => $left ? ChangeStorage::PARTLY_REVERTED : ChangeStorage::REVERTED,
            'reverted_by' => $adminUserId,
            'reverted_at' => $this->now(),
        ]);

        return $this->describe($batchId);
    }

    /**
     * Batches of a store view, newest first.
     *
     * @param int $storeId
     * @param string|null $status
     * @param int $limit
     * @param int $offset
     * @return array[]
     */
    public function list(int $storeId, ?string $status, int $limit, int $offset): array
    {
        return array_map(static fn (array $batch): array => [
            'batch_id' => (int) $batch['batch_id'],
            'status' => $batch['status'],
            'changes' => (int) $batch['changes'],
            'made_with' => $batch['source'],
            'note' => $batch['note'],
            'admin' => $batch['username'],
            'created_at' => $batch['created_at'],
            'applied_at' => $batch['applied_at'],
            'reverted_at' => $batch['reverted_at'],
        ], $this->storage->listBatches($storeId, $status, $limit, $offset));
    }

    /**
     * A batch and its changes, for a tool result.
     *
     * @param int $batchId
     * @param bool $fullValues
     * @return array
     * @throws NoSuchEntityException
     */
    public function describe(int $batchId, bool $fullValues = false): array
    {
        $batch = $this->batch($batchId);
        $show = fn (?string $value): ?string => $fullValues ? $value : $this->plainText->excerpt($value);

        $rows = [];
        $counts = [];
        foreach ($this->storage->getChanges($batchId) as $change) {
            $counts[$change['status']] = ($counts[$change['status']] ?? 0) + 1;
            $rows[] = array_filter([
                'change_id' => (int) $change['change_id'],
                'entity_type' => $change['entity_type'],
                'entity' => $change['entity_key'],
                'label' => $change['label'],
                'field' => $change['field'],
                'status' => $change['status'],
                'message' => $change['message'],
            ], static fn (mixed $value): bool => $value !== null) + [
                'old' => ['value' => $show($change['old_value']), 'inherited' => !$change['old_is_set']],
                'new' => ['value' => $show($change['new_value']), 'inherited' => !$change['new_is_set']],
            ];
        }

        return [
            'batch_id' => $batchId,
            'store_code' => $this->storeResolver->byId((int) $batch['store_id'])->getCode(),
            'status' => $batch['status'],
            'note' => $batch['note'],
            'counts' => $counts,
            'changes' => $rows,
        ];
    }

    /**
     * Check one request and work out what it would change.
     *
     * @param int $adminUserId
     * @param StoreInterface $store
     * @param array $request
     * @return array{0: array|null, 1: string[]} The change, or null when the value is already right; and warnings
     * @throws LocalizedException
     */
    private function prepare(int $adminUserId, StoreInterface $store, array $request): array
    {
        $entityType = $request['entity_type'] ?? null;
        $handler = $this->handlerPool->get($entityType);
        $field = $request['field'] ?? null;
        if (!is_string($field) || !in_array($field, $handler->getFields(), true)) {
            throw new InputException(
                __('"field" for %1 must be one of: %2.', $entityType, implode(', ', $handler->getFields()))
            );
        }
        $this->authorise($adminUserId, [['entity_type' => $entityType, 'field' => $field]]);

        $reference = (array) ($request['reference'] ?? []);
        $key = $handler->resolveKey($reference, $store);
        $old = $handler->read($key, $field, $store);

        if (!empty($request['use_default'])) {
            if (!$handler->canInherit($field)) {
                throw new InputException(__('%1 has no default value to go back to here.', $field));
            }
            $new = new FieldValue(null, false);
        } elseif (array_key_exists('value', $request)) {
            $value = $handler->normalise($key, $field, $request['value'], $store, $reference);
            $new = new FieldValue($value, $value !== null);
        } else {
            throw new InputException(__('Give a "value" for %1, or set "use_default" to true.', $field));
        }

        if ($new->equals($old)) {
            return [null, []];
        }

        return [
            [
                'entity_type' => $entityType,
                'entity_key' => $key,
                'label' => mb_substr($handler->getLabel($key, $store), 0, 255),
                'field' => $field,
                'old_value' => $old->value,
                'old_is_set' => (int) $old->isSet,
                'new_value' => $new->value,
                'new_is_set' => (int) $new->isSet,
                'status' => ChangeStorage::PENDING,
            ],
            $handler->getWarnings($key, $field, $new, $store),
        ];
    }

    /**
     * Take one field from one value to another, if it still has the first.
     *
     * @param array $change
     * @param StoreInterface $store
     * @param FieldValue $from
     * @param FieldValue $to
     * @return array{0: true|string, 1: string|null} True or the status to record, and a message
     */
    private function move(array $change, StoreInterface $store, FieldValue $from, FieldValue $to): array
    {
        try {
            $handler = $this->handlerPool->get($change['entity_type']);
            $current = $handler->read($change['entity_key'], $change['field'], $store);
        } catch (LocalizedException $e) {
            return [ChangeStorage::FAILED, $e->getMessage()];
        }
        if ($current->equals($to)) {
            return [true, null];
        }
        if (!$current->equals($from)) {
            return [ChangeStorage::SKIPPED, 'The value has been changed by someone else in the meantime.'];
        }

        $problem = null;
        try {
            $handler->write($change['entity_key'], $change['field'], $to, $store);
        } catch (LocalizedException $e) {
            $problem = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->error(
                'UpturnStudio_Seo: a change could not be saved',
                ['change' => $change['change_id'], 'exception' => $e]
            );
            $problem = 'An unexpected error occurred. It has been logged.';
        }

        // Look rather than trust: a step after the save, such as indexing, can fail with the new value already in
        // place. Recording that as failed would leave a change that cannot be reverted.
        try {
            $isSaved = $handler->read($change['entity_key'], $change['field'], $store)->equals($to);
        } catch (LocalizedException $e) {
            return [ChangeStorage::FAILED, $problem ?? $e->getMessage()];
        }
        if ($isSaved) {
            return [true, $problem === null ? null : 'Saved, but a later step failed: ' . $problem];
        }

        return [ChangeStorage::FAILED, $problem ?? 'The value was saved but the store still shows another one.'];
    }

    /**
     * The admin needs the permission for every kind of change involved.
     *
     * @param int $adminUserId
     * @param array[] $changes
     * @return void
     * @throws AuthorizationException
     * @throws InputException
     */
    private function authorise(int $adminUserId, array $changes): void
    {
        $resources = [];
        foreach ($changes as $change) {
            foreach ($this->handlerPool->get($change['entity_type'])->getAclResources($change['field']) as $resource) {
                $resources[$resource] = true;
            }
        }
        foreach (array_keys($resources) as $resource) {
            if (!$this->aclChecker->isAllowed($adminUserId, $resource)) {
                throw new AuthorizationException(
                    __('Your admin role does not include the permission this change needs (%1).', $resource)
                );
            }
        }
    }

    /**
     * Load a batch.
     *
     * @param int $batchId
     * @return array
     * @throws NoSuchEntityException
     */
    private function batch(int $batchId): array
    {
        $batch = $this->storage->getBatch($batchId);
        if ($batch === null) {
            throw new NoSuchEntityException(__('There is no batch %1.', $batchId));
        }

        return $batch;
    }

    /**
     * The value before the change.
     *
     * @param array $change
     * @return FieldValue
     */
    private function old(array $change): FieldValue
    {
        return new FieldValue($change['old_value'], (bool) $change['old_is_set']);
    }

    /**
     * The value after the change.
     *
     * @param array $change
     * @return FieldValue
     */
    private function new(array $change): FieldValue
    {
        return new FieldValue($change['new_value'], (bool) $change['new_is_set']);
    }

    /**
     * The part of a request that tells the caller which one it was.
     *
     * @param array $request
     * @return array
     */
    private function identify(array $request): array
    {
        return [
            'entity_type' => $request['entity_type'] ?? null,
            'entity' => $request['reference'] ?? null,
            'field' => $request['field'] ?? null,
        ];
    }

    /**
     * Current time in UTC.
     *
     * @return string
     */
    private function now(): string
    {
        return (string) $this->dateTime->gmtDate();
    }
}
