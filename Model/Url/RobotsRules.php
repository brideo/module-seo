<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Url;

/**
 * Answers whether a robots.txt lets crawlers in general fetch a path, the way Google reads the file.
 */
class RobotsRules
{
    /** @var array<int, array{allow: bool, pattern: string}> */
    private array $rules = [];

    /**
     * @param string $robotsTxt
     */
    public function __construct(string $robotsTxt = '')
    {
        $applies = false;
        $inAgents = false;
        foreach (preg_split('/\R/', $robotsTxt) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if (!str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $name = strtolower($name);
            if ($name === 'user-agent') {
                // Agent lines in a row share the rules below them.
                $applies = ($inAgents && $applies) || $value === '*';
                $inAgents = true;
                continue;
            }
            $inAgents = false;
            if ($applies && $value !== '' && in_array($name, ['allow', 'disallow'], true)) {
                $this->rules[] = ['allow' => $name === 'allow', 'pattern' => $value];
            }
        }
    }

    /**
     * Whether crawlers with no rules of their own may fetch the path.
     *
     * @param string $path Starting with a slash
     * @return bool
     */
    public function isAllowed(string $path): bool
    {
        $allowed = true;
        $longest = -1;
        foreach ($this->rules as $rule) {
            $length = strlen($rule['pattern']);
            if ($length < $longest || !$this->matches($rule['pattern'], $path)) {
                continue;
            }
            // The longest rule wins; on a tie, the one that allows.
            $allowed = $length === $longest ? $allowed || $rule['allow'] : $rule['allow'];
            $longest = $length;
        }

        return $allowed;
    }

    /**
     * Match a pattern with * and $ against the start of a path.
     *
     * @param string $pattern
     * @param string $path
     * @return bool
     */
    private function matches(string $pattern, string $path): bool
    {
        $isAnchored = str_ends_with($pattern, '$');
        $regex = str_replace('\*', '.*', preg_quote($isAnchored ? substr($pattern, 0, -1) : $pattern, '#'));

        return (bool) preg_match('#^' . $regex . ($isAnchored ? '$' : '') . '#', $path);
    }
}
