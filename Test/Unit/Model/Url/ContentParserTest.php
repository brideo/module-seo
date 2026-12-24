<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Url;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Url\ContentParser;

#[CoversClass(ContentParser::class)]
class ContentParserTest extends TestCase
{
    public function testOnlyLinksToTheStoreAreReturned(): void
    {
        $html = '<a href="https://shop.test/bags.html">a</a><a class="x" href=\'/shoes.html\'>b</a>'
            . '<a href="https://example.com/x">c</a><a href="mailto:a@example.com">d</a><a href="#top">e</a>'
            . '<a href="/media/file.pdf">f</a>';

        $this->assertSame(
            ['bags.html', 'shoes.html'],
            (new ContentParser())->getInternalPaths($html, ['https://shop.test/'])
        );
    }

    public function testDirectivesWithQuotesInsideTheAttributeAreRead(): void
    {
        $html = '<a class="a" href="{{store url="contact"}}">a</a><a href="{{store url=""}}men/tees.html"><b>b</b></a>'
            . "<a href='{{store direct_url=\"about-us\"}}'>c</a>";
        $parser = new ContentParser();

        $this->assertSame(
            ['contact', 'men/tees.html', 'about-us'],
            $parser->getInternalPaths($html, ['https://shop.test/'])
        );
        $this->assertSame(
            ['{{media url="a/b.jpg"}}'],
            $parser->getImagesWithoutAlt('<img src="{{media url="a/b.jpg"}}" class="c">')
        );
    }

    public function testImagesWithAnEmptyAltAreDecorative(): void
    {
        $html = '<img src="a.jpg"><img src="b.jpg" alt=""><img src="c.jpg" alt="C"><img title="alt" src="d.jpg">';

        $this->assertSame(['a.jpg', 'd.jpg'], (new ContentParser())->getImagesWithoutAlt($html));
    }
}
