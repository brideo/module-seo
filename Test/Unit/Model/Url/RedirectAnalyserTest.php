<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Url;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Url\RedirectAnalyser;

#[CoversClass(RedirectAnalyser::class)]
class RedirectAnalyserTest extends TestCase
{
    public function testASingleRedirectIsFine(): void
    {
        $result = (new RedirectAnalyser())->follow('a', ['a' => 'b']);

        $this->assertSame(['issue' => null, 'final' => 'b', 'hops' => 1], $result);
    }

    public function testAChainEndsAtItsLastTarget(): void
    {
        $result = (new RedirectAnalyser())->follow('a', ['a' => 'b', 'b' => '/c?x=1', 'c' => 'd']);

        $this->assertSame(['issue' => RedirectAnalyser::CHAIN, 'final' => 'd', 'hops' => 3], $result);
    }

    public function testALoopIsFound(): void
    {
        $this->assertSame(
            RedirectAnalyser::LOOP,
            (new RedirectAnalyser())->follow('a', ['a' => 'b', 'b' => 'a'])['issue']
        );
    }

    public function testAnotherSiteIsNotFollowed(): void
    {
        $analyser = new RedirectAnalyser();

        $this->assertTrue($analyser->isExternal('https://example.com/a'));
        $this->assertTrue($analyser->isExternal('//example.com/a'));
        $this->assertFalse($analyser->isExternal('a/b.html'));
    }
}
