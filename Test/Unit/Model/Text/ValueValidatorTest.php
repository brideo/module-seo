<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Text;

use Magento\Framework\Exception\InputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Text\ValueValidator;

#[CoversClass(ValueValidator::class)]
class ValueValidatorTest extends TestCase
{
    public function testPlainTextIsTidied(): void
    {
        $this->assertSame('Bags & more', (new ValueValidator())->plainText('f', "  Bags &\n more ", 50, true));
    }

    #[DataProvider('badText')]
    public function testBadPlainTextIsRefused(mixed $value): void
    {
        $this->expectException(InputException::class);
        (new ValueValidator())->plainText('f', $value, 10, true);
    }

    public static function badText(): array
    {
        return [['<b>x</b>'], [''], ['12345678901'], [5], [null], ["\xff"]];
    }

    #[DataProvider('scripts')]
    public function testScriptsAreRefusedInHtml(string $html): void
    {
        $this->expectException(InputException::class);
        (new ValueValidator())->html('f', $html, 1000, false);
    }

    public static function scripts(): array
    {
        return [['<script>x</script>'], ['<img src="x" onerror="y">'], ['<a href="javascript:x">y</a>']];
    }

    public function testFlagsMustBeBooleans(): void
    {
        $this->assertSame('1', (new ValueValidator())->flag('f', true));
        $this->expectException(InputException::class);
        (new ValueValidator())->flag('f', 'yes');
    }
}
