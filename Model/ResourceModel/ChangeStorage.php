<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Stores change batches and the changes in them.
 */
class ChangeStorage
{
    public const PROPOSED = 'proposed';
    public const APPLYING = 'applying';
    public const APPLIED = 'applied';
    public const PARTLY_APPLIED = 'partly_applied';
    public const FAILED = 'failed';
    public const REVERTED = 'reverted';
    public const PARTLY_REVERTED = 'partly_reverted';
    public const PENDING = 'pending';
    public const SKIPPED = 'skipped';

    private const BATCH = 'upturnstudio_seo_batch';
    private const CHANGE = 'upturnstudio_seo_change';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Save a new batch with its changes.
     *
     * @param array $batch
     * @param array[] $changes
     * @return int Batch ID
     */
    public function create(array $batch, array $changes): int
    {
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $connection->insert($this->resource->getTableName(self::BATCH), $batch);
            $batchId = (int) $connection->lastInsertId();
            foreach ($changes as $change) {
                $connection->insert($this->resource->getTableName(self::CHANGE), ['batch_id' => $batchId] + $change);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $batchId;
    }

    /**
     * One batch.
     *
     * @param int $batchId
     * @return array|null
     */
    public function getBatch(int $batchId): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->resource->getTableName(self::BATCH))->where('batch_id = ?', $batchId)
        );

        return $row ?: null;
    }

    /**
     * The changes in a batch, in the order they were made.
     *
     * @param int $batchId
     * @return array[]
     */
    public function getChanges(int $batchId): array
    {
        $connection = $this->resource->getConnection();

        return $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName(self::CHANGE))
                ->where('batch_id = ?', $batchId)
                ->order('change_id ASC')
        );
    }

    /**
     * Batches of a store view, newest first, with how many changes each has.
     *
     * @param int $storeId
     * @param string|null $status
     * @param int $limit
     * @param int $offset
     * @return array[]
     */
    public function listBatches(int $storeId, ?string $status, int $limit, int $offset): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['b' => $this->resource->getTableName(self::BATCH)])
            ->joinLeft(
                ['c' => $this->resource->getTableName(self::CHANGE)],
                'c.batch_id = b.batch_id',
                ['changes' => new \Zend_Db_Expr('COUNT(c.change_id)')]
            )
            ->joinLeft(
                ['u' => $this->resource->getTableName('admin_user')],
                'u.user_id = COALESCE(b.applied_by, b.created_by)',
                ['username']
            )
            ->where('b.store_id = ?', $storeId)
            ->group('b.batch_id')
            ->order('b.batch_id DESC')
            ->limit($limit, $offset);
        if ($status !== null) {
            $select->where('b.status = ?', $status);
        }

        return $connection->fetchAll($select);
    }

    /**
     * Move a batch from one status to another. Only one caller can win, so a batch is never applied twice.
     *
     * @param int $batchId
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function claim(int $batchId, string $from, string $to): bool
    {
        return $this->resource->getConnection()->update(
            $this->resource->getTableName(self::BATCH),
            ['status' => $to],
            ['batch_id = ?' => $batchId, 'status = ?' => $from]
        ) === 1;
    }

    /**
     * Update a batch.
     *
     * @param int $batchId
     * @param array $data
     * @return void
     */
    public function updateBatch(int $batchId, array $data): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::BATCH),
            $data,
            ['batch_id = ?' => $batchId]
        );
    }

    /**
     * Update one change.
     *
     * @param int $changeId
     * @param string $status
     * @param string|null $message
     * @return void
     */
    public function updateChange(int $changeId, string $status, ?string $message): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::CHANGE),
            ['status' => $status, 'message' => $message],
            ['change_id = ?' => $changeId]
        );
    }
}
