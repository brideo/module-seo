<?php
/**
 * UpturnStudio_Seo
 */
declare(strict_types=1);

namespace UpturnStudio\Seo\Test\Unit\Model\Mcp;

use Magento\Framework\App\State;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Mcp\Api\ToolExecutionException;
use UpturnStudio\Mcp\Model\Oauth\AdminAclChecker;
use UpturnStudio\Seo\Model\Config;
use UpturnStudio\Seo\Model\Mcp\ToolGuard;

#[CoversClass(ToolGuard::class)]
class ToolGuardTest extends TestCase
{
    public function testChangesAreRefusedUntilSwitchedOn(): void
    {
        $this->expectException(ToolExecutionException::class);
        $this->expectExceptionMessage('switched off');

        $this->guard(false, true)->run(1, ['a'], true, fn (): array => $this->fail('The tool must not run.'));
    }

    public function testReadingDoesNotNeedTheSwitch(): void
    {
        $this->assertSame(['ran'], $this->guard(false, true)->run(1, ['a'], false, static fn (): array => ['ran']));
    }

    public function testEveryPermissionIsNeeded(): void
    {
        $acl = $this->createStub(AdminAclChecker::class);
        $acl->method('isAllowed')->willReturnMap([[1, 'a', true], [1, 'b', false]]);
        $guard = new ToolGuard($acl, $this->config(true), $this->createStub(State::class));

        $this->expectException(ToolExecutionException::class);
        $this->expectExceptionMessage('(b)');

        $guard->run(1, ['a', 'b'], true, fn (): array => $this->fail('The tool must not run.'));
    }

    public function testStoreErrorsBecomeToolErrors(): void
    {
        $this->expectException(ToolExecutionException::class);
        $this->expectExceptionMessage('No such thing');

        $this->guard(true, true)->run(
            1,
            [],
            true,
            static fn (): array => throw new InputException(new Phrase('No such thing'))
        );
    }

    public function testAnAreaIsSetWhenThereIsNone(): void
    {
        $state = $this->createMock(State::class);
        $state->method('getAreaCode')->willThrowException(new LocalizedException(new Phrase('Area code is not set')));
        $state->expects($this->once())->method('setAreaCode')->with('adminhtml');

        (new ToolGuard($this->createStub(AdminAclChecker::class), $this->config(true), $state))
            ->run(1, [], false, static fn (): array => []);
    }

    private function guard(bool $canWrite, bool $isAllowed): ToolGuard
    {
        return new ToolGuard(
            $this->createConfiguredStub(AdminAclChecker::class, ['isAllowed' => $isAllowed]),
            $this->config($canWrite),
            $this->createStub(State::class)
        );
    }

    private function config(bool $canWrite): Config
    {
        return $this->createConfiguredStub(Config::class, ['isMcpWriteAllowed' => $canWrite]);
    }
}
