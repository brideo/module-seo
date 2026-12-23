<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Change;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Change\FieldValue;

#[CoversClass(FieldValue::class)]
class FieldValueTest extends TestCase
{
    public function testAnOwnValueDiffersFromTheSameInheritedValue(): void
    {
        $this->assertFalse((new FieldValue('a', true))->equals(new FieldValue('a', false)));
    }

    public function testTwoInheritedValuesAreEqualWhateverTheDefault(): void
    {
        $this->assertTrue((new FieldValue('a', false))->equals(new FieldValue('b', false)));
    }

    public function testOwnValuesAreCompared(): void
    {
        $this->assertTrue((new FieldValue('a', true))->equals(new FieldValue('a', true)));
        $this->assertFalse((new FieldValue('a', true))->equals(new FieldValue('b', true)));
    }
}
