<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\Change\HandlerPool;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Text\PlainText;

/**
 * Finds missing, thin and duplicated descriptions and page content.
 */
class ContentAudit implements AuditInterface
{
    public const DEFAULT_MIN_WORDS = 50;

    /**
     * @param PageSource $pageSource
     * @param PlainText $plainText
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly PlainText $plainText
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        $minWords = (int) ($options['min_words'] ?? self::DEFAULT_MIN_WORDS);
        $counts = $checked = $pages = [];
        foreach ($entityTypes as $type) {
            $checked[$type] = 0;
            $nameField = $type === HandlerPool::CMS_PAGE ? 'title' : 'name';
            $field = $type === HandlerPool::CMS_PAGE ? 'content' : 'description';
            foreach ($this->pageSource->getPages($type, $store, [$nameField, $field]) as $row) {
                $checked[$type]++;
                $text = $this->plainText->fromHtml($row[$field]);
                $hash = $text === '' ? null : hash('xxh128', mb_strtolower($text));
                if ($hash !== null) {
                    $counts[$hash] = ($counts[$hash] ?? 0) + 1;
                }
                // Keep what is needed to report, not the text.
                $pages[] = [$type, $row['id'], $row['sku'] ?? null, $row[$nameField], $hash, $this->plainText->countWords($text)];
            }
        }

        foreach ($pages as [$type, $id, $sku, $name, $hash, $words]) {
            $about = array_filter(
                ['entity_type' => $type, 'id' => $id, 'sku' => $sku, 'name' => $name],
                static fn (mixed $value): bool => $value !== null
            );
            if ($hash === null) {
                $issues->add('missing_content', $about);
                continue;
            }
            if ($words < $minWords) {
                $issues->add('thin_content', $about + ['words' => $words]);
            }
            if ($counts[$hash] > 1) {
                $issues->add('duplicate_content', $about + ['pages' => $counts[$hash], 'group' => substr($hash, 0, 8)]);
            }
        }

        return ['checked' => $checked, 'min_words' => $minWords];
    }
}
