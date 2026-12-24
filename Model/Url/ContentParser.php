<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Url;

/**
 * Finds links and images in stored HTML.
 */
class ContentParser
{
    /** A quoted attribute value. Directives such as {{store url="contact"}} have quotes of their own inside it. */
    private const QUOTED_VALUE = '(["\'])((?:\{\{.*?\}\}|(?!\1).)*)\1';

    /**
     * Paths of links to pages of this store view, without leading slash, query string or fragment.
     *
     * @param string $html
     * @param string[] $baseUrls Addresses the store view answers on
     * @return string[]
     */
    public function getInternalPaths(string $html, array $baseUrls): array
    {
        $html = $this->decode($html);
        preg_match_all('/<a\b[^>]*?\shref\s*=\s*' . self::QUOTED_VALUE . '/is', $html, $matches);

        $paths = [];
        foreach ($matches[2] as $href) {
            $path = $this->toPath(trim($href), $baseUrls);
            if ($path !== null && !preg_match('#^(media|static)/#', $path)) {
                $paths[$path] = true;
            }
        }

        return array_map('strval', array_keys($paths));
    }

    /**
     * Sources of images that have no alt attribute at all. An empty one is right for decoration.
     *
     * @param string $html
     * @return string[]
     */
    public function getImagesWithoutAlt(string $html): array
    {
        preg_match_all('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $this->decode($html), $matches);

        $sources = [];
        foreach ($matches[0] as $tag) {
            if (!preg_match('/\salt(\s*=|\s|\/?>)/i', $tag)) {
                $sources[] = preg_match('/\ssrc\s*=\s*' . self::QUOTED_VALUE . '/is', $tag, $src) ? $src[2] : '';
            }
        }

        return $sources;
    }

    /**
     * Turn an href into a path, or null when it leads elsewhere.
     *
     * @param string $href
     * @param string[] $baseUrls
     * @return string|null
     */
    private function toPath(string $href, array $baseUrls): ?string
    {
        if (preg_match('/^\{\{store\b(.*?)\}\}(.*)$/s', $href, $directive)) {
            if (!preg_match('/\b(?:url|direct_url)\s*=\s*["\']?([^"\'\s}]*)/', $directive[1], $url)) {
                return '';
            }
            $href = '/' . ltrim($url[1] . $directive[2], '/');
        }
        if ($href === '' || $href[0] === '#' || str_contains($href, '{{')) {
            return null;
        }

        foreach ($baseUrls as $baseUrl) {
            $withoutScheme = (string) preg_replace('#^https?:#i', '', rtrim($baseUrl, '/'));
            $hrefWithoutScheme = (string) preg_replace('#^https?:#i', '', $href);
            if ($hrefWithoutScheme === $withoutScheme || str_starts_with($hrefWithoutScheme, $withoutScheme . '/')) {
                $href = '/' . ltrim(substr($hrefWithoutScheme, strlen($withoutScheme)), '/');
                break;
            }
        }
        if (preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $href)) {
            return null;
        }

        return rawurldecode(trim((string) preg_replace('/[?#].*$/s', '', $href), '/'));
    }

    /**
     * Page Builder keeps raw HTML blocks entity-encoded.
     *
     * @param string $html
     * @return string
     */
    private function decode(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
