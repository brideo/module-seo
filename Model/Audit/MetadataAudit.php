<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Text\LengthAdvice;

/**
 * Finds missing, duplicate, short and long titles and descriptions.
 */
class MetadataAudit implements AuditInterface
{
    /**
     * @param PageSource $pageSource
     */
    public function __construct(
        private readonly PageSource $pageSource
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        // Duplicates can be of different types, so count first and report on a second pass.
        $titles = $descriptions = $checked = [];
        foreach ($entityTypes as $type) {
            $checked[$type] = 0;
            foreach ($this->pages($type, $store) as $page) {
                $checked[$type]++;
                $title = $this->hash($page['shown_title']);
                $titles[$title] = ($titles[$title] ?? 0) + 1;
                if ($page['meta_description'] !== '') {
                    $description = $this->hash($page['meta_description']);
                    $descriptions[$description] = ($descriptions[$description] ?? 0) + 1;
                }
            }
        }

        foreach ($entityTypes as $type) {
            foreach ($this->pages($type, $store) as $page) {
                $this->checkTitle($page, $titles[$this->hash($page['shown_title'])] ?? 1, $issues);
                $this->checkDescription($page, $descriptions, $issues);
            }
        }

        return ['checked' => $checked];
    }

    /**
     * Check one page's title.
     *
     * @param array $page
     * @param int $uses Pages with the same title
     * @param IssueList $issues
     * @return void
     */
    private function checkTitle(array $page, int $uses, IssueList $issues): void
    {
        $title = $page['meta_title'];
        if ($title === '') {
            $issues->add('missing_title', $page['about'] + ['shown_instead' => $page['shown_title']]);
        } elseif (mb_strlen($title) > LengthAdvice::TITLE_MAX) {
            $issues->add('long_title', $page['about'] + ['value' => $title, 'length' => mb_strlen($title)]);
        } elseif (mb_strlen($title) < LengthAdvice::TITLE_MIN) {
            $issues->add('short_title', $page['about'] + ['value' => $title, 'length' => mb_strlen($title)]);
        }
        if ($uses > 1) {
            $issues->add('duplicate_title', $page['about'] + ['value' => $page['shown_title'], 'pages' => $uses]);
        }
    }

    /**
     * Check one page's description.
     *
     * @param array $page
     * @param array<string, int> $counts Uses by hash
     * @param IssueList $issues
     * @return void
     */
    private function checkDescription(array $page, array $counts, IssueList $issues): void
    {
        $value = $page['meta_description'];
        if ($value === '') {
            $issues->add('missing_description', $page['about']);
            return;
        }
        $length = mb_strlen($value);
        if ($length > LengthAdvice::DESCRIPTION_MAX) {
            $issues->add('long_description', $page['about'] + ['value' => $value, 'length' => $length]);
        } elseif ($length < LengthAdvice::DESCRIPTION_MIN) {
            $issues->add('short_description', $page['about'] + ['value' => $value, 'length' => $length]);
        }
        $uses = $counts[$this->hash($value)] ?? 1;
        if ($uses > 1) {
            $issues->add('duplicate_description', $page['about'] + ['value' => $value, 'pages' => $uses]);
        }
    }

    /**
     * Pages with the title Magento really shows: without a meta title it uses the name.
     *
     * @param string $type
     * @param StoreInterface $store
     * @return \Generator
     */
    private function pages(string $type, StoreInterface $store): \Generator
    {
        $nameField = $type === HandlerPool::CMS_PAGE ? 'title' : 'name';
        foreach ($this->pageSource->getPages($type, $store, ['meta_title', 'meta_description', $nameField]) as $row) {
            $title = trim((string) $row['meta_title']);
            $name = trim((string) $row[$nameField]);
            yield [
                'about' => array_filter([
                    'entity_type' => $type,
                    'id' => $row['id'],
                    'sku' => $row['sku'] ?? null,
                    'name' => $name,
                ], static fn (mixed $value): bool => $value !== null),
                'meta_title' => $title,
                'shown_title' => $title !== '' ? $title : $name,
                'meta_description' => trim((string) $row['meta_description']),
            ];
        }
    }

    /**
     * Fixed-size key for a text, ignoring case.
     *
     * @param string $value
     * @return string
     */
    private function hash(string $value): string
    {
        return hash('xxh128', mb_strtolower($value));
    }
}
