<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Url;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Seo\Model\Url\RobotsRules;

#[CoversClass(RobotsRules::class)]
class RobotsRulesTest extends TestCase
{
    #[DataProvider('cases')]
    public function testIsAllowed(string $rules, string $path, bool $expected): void
    {
        $this->assertSame($expected, (new RobotsRules($rules))->isAllowed($path));
    }

    public static function cases(): array
    {
        return [
            'no rules' => ['', '/a', true],
            'block all' => ["User-agent: *\nDisallow: /", '/', false],
            'empty disallow allows' => ["User-agent: *\nDisallow:", '/a', true],
            'prefix' => ["User-agent: *\nDisallow: /checkout/", '/checkout/cart', false],
            'other agent' => ["User-agent: BadBot\nDisallow: /", '/a', true],
            'agents share rules' => ["User-agent: *\nUser-agent: BadBot\nDisallow: /a", '/a', false],
            'longest wins' => ["User-agent: *\nDisallow: /a\nAllow: /a/b", '/a/b', true],
            'tie allows' => ["User-agent: *\nDisallow: /a\nAllow: /a", '/a', true],
            'wildcard' => ["User-agent: *\nDisallow: /*?sort=", '/bags.html?sort=x', false],
            'end anchor' => ["User-agent: *\nDisallow: /*.pdf$", '/a.pdf?x', true],
            'comment' => ["User-agent: * # all\nDisallow: /a # no", '/a', false],
        ];
    }
}
