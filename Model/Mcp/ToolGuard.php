<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model\Mcp;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use UpturnStudio\Mcp\Api\ToolExecutionException;
use UpturnStudio\Mcp\Model\Oauth\AdminAclChecker;
use UpturnStudio\Seo\Model\Config;

/**
 * Runs an MCP tool call only when it is allowed, and turns failures into tool errors.
 *
 * The connector itself does not check what an admin may do per tool, so every tool does it here.
 */
class ToolGuard
{
    /**
     * @param AdminAclChecker $aclChecker
     * @param Config $config
     * @param State $appState
     */
    public function __construct(
        private readonly AdminAclChecker $aclChecker,
        private readonly Config $config,
        private readonly State $appState
    ) {
    }

    /**
     * Run the tool body.
     *
     * @param int $adminUserId
     * @param string[] $aclResources
     * @param bool $changesData
     * @param callable $run
     * @return array
     * @throws ToolExecutionException
     */
    public function run(int $adminUserId, array $aclResources, bool $changesData, callable $run): array
    {
        if ($changesData && !$this->config->isMcpWriteAllowed()) {
            throw new ToolExecutionException(
                'SEO tools that change data are switched off. A store admin can turn them on under '
                . 'Stores > Configuration > UpturnStudio > SEO Tools > AI Connector (MCP). '
                . 'Audits and seo_propose_changes work without it.'
            );
        }
        foreach ($aclResources as $resource) {
            if (!$this->aclChecker->isAllowed($adminUserId, $resource)) {
                throw new ToolExecutionException(
                    'Your admin role does not include the permission this tool needs (' . $resource . ').'
                );
            }
        }

        $this->ensureArea();
        try {
            return $run();
        } catch (LocalizedException $e) {
            throw new ToolExecutionException($e->getMessage(), 0, $e);
        }
    }

    /**
     * The connector's command line server starts without an area, which saving needs.
     *
     * @return void
     */
    private function ensureArea(): void
    {
        try {
            $this->appState->getAreaCode();
        } catch (LocalizedException) {
            $this->appState->setAreaCode(FrontNameResolver::AREA_CODE);
        }
    }
}
