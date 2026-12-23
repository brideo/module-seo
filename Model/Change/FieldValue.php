<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Change;

/**
 * A field's value in one store view, and whether it is set there or inherited.
 */
class FieldValue
{
    /**
     * @param string|null $value The effective value
     * @param bool $isSet False when the value is inherited, or there is none
     */
    public function __construct(
        public readonly ?string $value,
        public readonly bool $isSet
    ) {
    }

    /**
     * Whether saving one over the other would change nothing.
     *
     * An inherited value is equal to any other inherited one: what it resolves to is decided elsewhere.
     *
     * @param FieldValue $other
     * @return bool
     */
    public function equals(FieldValue $other): bool
    {
        if (!$this->isSet && !$other->isSet) {
            return true;
        }

        return $this->isSet === $other->isSet && $this->value === $other->value;
    }
}
