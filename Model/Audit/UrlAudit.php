<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;
use UpturnStudio\Seo\Model\ResourceModel\PageSource;
use UpturnStudio\Seo\Model\Url\PathChecker;
use UpturnStudio\Seo\Model\Url\RedirectAnalyser;

/**
 * Finds redirects that chain, loop or lead nowhere.
 */
class UrlAudit implements AuditInterface
{
    /**
     * @param PageSource $pageSource
     * @param RedirectAnalyser $redirectAnalyser
     * @param PathChecker $pathChecker
     */
    public function __construct(
        private readonly PageSource $pageSource,
        private readonly RedirectAnalyser $redirectAnalyser,
        private readonly PathChecker $pathChecker
    ) {
    }

    /**
     * @inheritdoc
     */
    public function run(StoreInterface $store, array $entityTypes, IssueList $issues, array $options): array
    {
        $redirects = $this->pageSource->getRedirects($store);
        $finals = [];
        foreach (array_keys($redirects) as $path) {
            $path = (string) $path;
            $end = $this->redirectAnalyser->follow($path, $redirects);
            if ($end['issue'] !== null) {
                $issues->add($end['issue'], [
                    'request_path' => $path,
                    'target_path' => $redirects[$path],
                    'final_target' => $end['final'],
                    'hops' => $end['hops'],
                ]);
            }
            if ($end['issue'] !== RedirectAnalyser::LOOP && !$this->redirectAnalyser->isExternal($end['final'])) {
                $finals[$path] = $this->redirectAnalyser->pathOf($end['final']);
            }
        }

        $found = $this->pathChecker->check($store, array_values(array_unique($finals)));
        foreach ($finals as $path => $final) {
            if ($found[$final] === PathChecker::MISSING) {
                $issues->add('redirect_to_missing_page', ['request_path' => (string) $path, 'final_target' => $final]);
            }
        }

        return ['checked' => ['redirect' => count($redirects)]];
    }
}
