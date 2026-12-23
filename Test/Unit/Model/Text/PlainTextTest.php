<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Text;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Text\PlainText;

#[CoversClass(PlainText::class)]
class PlainTextTest extends TestCase
{
    public function testOnlyVisibleTextIsLeft(): void
    {
        $html = '<style>p{a:b}</style><p>One</p><p>two&nbsp;three</p>{{widget type="x"}}&lt;b&gt;four&lt;/b&gt;';

        $this->assertSame('One two three four', (new PlainText())->fromHtml($html));
    }

    public function testWordsAreCountedInAnyLanguage(): void
    {
        $this->assertSame(4, (new PlainText())->countWords('L’été déjà – well-made, 100%'));
    }

    public function testLongValuesAreCut(): void
    {
        $this->assertSame('ab', (new PlainText())->excerpt('ab', 2));
        $this->assertStringStartsWith('ab…', (string) (new PlainText())->excerpt('abc', 2));
    }
}
