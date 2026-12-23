<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Url;

/**
 * Follows redirects and says what is wrong with each.
 */
class RedirectAnalyser
{
    public const CHAIN = 'redirect_chain';
    public const LOOP = 'redirect_loop';

    /**
     * Where a redirect ends.
     *
     * @param string $path
     * @param array<string, string> $redirects Target path by request path
     * @return array{issue: string|null, final: string, hops: int}
     */
    public function follow(string $path, array $redirects): array
    {
        $seen = [$path => true];
        $target = $redirects[$path];
        $hops = 1;
        while (isset($redirects[$this->pathOf($target)]) && !$this->isExternal($target)) {
            $next = $this->pathOf($target);
            if (isset($seen[$next])) {
                return ['issue' => self::LOOP, 'final' => $target, 'hops' => $hops];
            }
            $seen[$next] = true;
            $target = $redirects[$next];
            $hops++;
        }

        return ['issue' => $hops > 1 ? self::CHAIN : null, 'final' => $target, 'hops' => $hops];
    }

    /**
     * Whether a target is on another address.
     *
     * @param string $target
     * @return bool
     */
    public function isExternal(string $target): bool
    {
        return (bool) preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $target);
    }

    /**
     * A target without its query string and fragment.
     *
     * @param string $target
     * @return string
     */
    public function pathOf(string $target): string
    {
        return ltrim((string) preg_replace('/[?#].*$/s', '', $target), '/');
    }
}
