<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Url;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Filter\TranslitUrl;

/**
 * Brings a requested URL key to the form Magento uses.
 */
class UrlKeyFormatter
{
    /**
     * @param TranslitUrl $translitUrl
     */
    public function __construct(
        private readonly TranslitUrl $translitUrl
    ) {
    }

    /**
     * Lower case, Latin letters, numbers and hyphens.
     *
     * @param mixed $value
     * @return string
     * @throws InputException
     */
    public function format(mixed $value): string
    {
        if (!is_string($value) || str_contains($value, '/')) {
            throw new InputException(__('url_key must be a single part of a URL, without slashes.'));
        }
        $urlKey = (string) $this->translitUrl->filter(trim($value));
        if ($urlKey === '') {
            throw new InputException(__('url_key must contain Latin letters or numbers.'));
        }
        if (strlen($urlKey) > 200) {
            throw new InputException(__('url_key is too long.'));
        }

        return $urlKey;
    }
}
