<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed accessors for the module's configuration.
 */
class Config
{
    public const XML_PATH_MCP_ALLOW_WRITE = 'upturnstudio_seo/mcp/allow_write';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether an admin has switched on the tools that change data.
     *
     * @return bool
     */
    public function isMcpWriteAllowed(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_MCP_ALLOW_WRITE);
    }
}
