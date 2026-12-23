<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

/**
 * Counts every issue found but keeps only the page of them that was asked for.
 */
class IssueList
{
    /** @var array<string, int> */
    private array $counts = [];

    /** @var array[] */
    private array $items = [];

    private int $matched = 0;

    /**
     * @param int $limit
     * @param int $offset
     * @param string|null $issue Only list this issue
     */
    public function __construct(
        private readonly int $limit = 50,
        private readonly int $offset = 0,
        private readonly ?string $issue = null
    ) {
    }

    /**
     * Record an issue.
     *
     * @param string $issue
     * @param array $details
     * @return void
     */
    public function add(string $issue, array $details): void
    {
        $this->counts[$issue] = ($this->counts[$issue] ?? 0) + 1;
        if ($this->issue !== null && $this->issue !== $issue) {
            return;
        }
        if ($this->matched >= $this->offset && count($this->items) < $this->limit) {
            $this->items[] = ['issue' => $issue] + $details;
        }
        $this->matched++;
    }

    /**
     * For a tool result.
     *
     * @return array
     */
    public function toArray(): array
    {
        arsort($this->counts);
        $next = $this->offset + count($this->items);

        return [
            'summary' => $this->counts ?: (object) [],
            'issues' => $this->items,
            'listed' => count($this->items),
            'total' => $this->matched,
            'next_offset' => $this->items && $next < $this->matched ? $next : null,
        ];
    }
}
