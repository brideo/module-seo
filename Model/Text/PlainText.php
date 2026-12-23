<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Text;

/**
 * Turns stored HTML into the words a visitor reads.
 */
class PlainText
{
    /**
     * Visible text, with directives, styles, scripts and tags removed.
     *
     * @param string|null $html
     * @return string
     */
    public function fromHtml(?string $html): string
    {
        $text = (string) $html;
        // Page Builder keeps raw HTML blocks entity-encoded, so decode before stripping tags as well as after.
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $text);
        $text = (string) preg_replace('/\{\{.*?\}\}/s', ' ', $text);
        $text = strip_tags((string) preg_replace('/<[^>]+>/', ' $0', $text));

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * Number of words.
     *
     * @param string $text Plain text
     * @return int
     */
    public function countWords(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', $text);
    }

    /**
     * A short extract for a tool result.
     *
     * @param string|null $value
     * @param int $length
     * @return string|null
     */
    public function excerpt(?string $value, int $length = 300): ?string
    {
        if ($value === null || mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length) . sprintf('… (%d characters in total)', mb_strlen($value));
    }
}
