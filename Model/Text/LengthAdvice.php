<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Text;

/**
 * Length advice for titles and descriptions. Google sets no limits; these are where results usually get cut.
 */
class LengthAdvice
{
    public const TITLE_MIN = 30;
    public const TITLE_MAX = 60;
    public const DESCRIPTION_MIN = 70;
    public const DESCRIPTION_MAX = 160;

    private const RANGES = [
        'meta_title' => [self::TITLE_MIN, self::TITLE_MAX],
        'meta_description' => [self::DESCRIPTION_MIN, self::DESCRIPTION_MAX],
    ];

    /**
     * Advice on a new value.
     *
     * @param string $field
     * @param string|null $value
     * @return string[]
     */
    public function getWarnings(string $field, ?string $value): array
    {
        if (!isset(self::RANGES[$field]) || $value === null) {
            return [];
        }

        [$min, $max] = self::RANGES[$field];
        $length = mb_strlen($value);
        if ($length > $max) {
            return [sprintf('%d characters; search results usually cut this off after about %d.', $length, $max)];
        }
        if ($length > 0 && $length < $min) {
            return [sprintf('%d characters; there is room for up to about %d.', $length, $max)];
        }

        return [];
    }
}
