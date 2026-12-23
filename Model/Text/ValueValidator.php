<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Text;

use Magento\Framework\Exception\InputException;

/**
 * Checks values before they are stored.
 */
class ValueValidator
{
    /**
     * Text without markup.
     *
     * @param string $field
     * @param mixed $value
     * @param int $maxLength
     * @param bool $required
     * @return string
     * @throws InputException
     */
    public function plainText(string $field, mixed $value, int $maxLength, bool $required): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->string($field, $value)));
        if ($text !== strip_tags($text)) {
            throw new InputException(__('%1 must be plain text without HTML.', $field));
        }

        return $this->length($field, $text, $maxLength, $required);
    }

    /**
     * Text that may contain HTML.
     *
     * @param string $field
     * @param mixed $value
     * @param int $maxLength
     * @param bool $required
     * @return string
     * @throws InputException
     */
    public function html(string $field, mixed $value, int $maxLength, bool $required): string
    {
        $html = trim($this->string($field, $value));
        if (preg_match('#<script\b|\son[a-z]+\s*=|javascript:#i', $html)) {
            throw new InputException(__('%1 must not contain scripts.', $field));
        }

        return $this->length($field, $html, $maxLength, $required);
    }

    /**
     * A yes or no, stored as 1 or 0.
     *
     * @param string $field
     * @param mixed $value
     * @return string
     * @throws InputException
     */
    public function flag(string $field, mixed $value): string
    {
        if (!is_bool($value)) {
            throw new InputException(__('%1 must be true or false.', $field));
        }

        return $value ? '1' : '0';
    }

    /**
     * Refuse anything that is not valid text.
     *
     * @param string $field
     * @param mixed $value
     * @return string
     * @throws InputException
     */
    private function string(string $field, mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InputException(__('%1 must be text.', $field));
        }

        return $value;
    }

    /**
     * Check the length.
     *
     * @param string $field
     * @param string $value
     * @param int $maxLength
     * @param bool $required
     * @return string
     * @throws InputException
     */
    private function length(string $field, string $value, int $maxLength, bool $required): string
    {
        if ($required && $value === '') {
            throw new InputException(__('%1 cannot be empty.', $field));
        }
        if (mb_strlen($value) > $maxLength) {
            throw new InputException(
                __('%1 is %2 characters; at most %3 can be stored.', $field, mb_strlen($value), $maxLength)
            );
        }

        return $value;
    }
}
