<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Http;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Http\AcpPathMatcher;
use FalconMedia\AgenticCheckout\Plugin\PageCache\SkipVersionCookieForAcp;
use FalconMedia\AgenticCheckout\Plugin\Session\SkipSessionForAcp;
use Magento\Framework\App\PageCache\Version;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Session\SessionStartChecker;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class AcpPathMatcherTest extends TestCase
{
    /**
     * @dataProvider paths
     */
    public function testMatchesAcpPathsOnly(string $path, bool $enabled, bool $expected): void
    {
        $this->assertSame($expected, $this->matcher($path, $enabled)->isAcpRequest());
    }

    public static function paths(): array
    {
        return [
            'session api' => ['/acp/v1/checkout_sessions', true, true],
            'base path itself' => ['/acp/v1', true, true],
            'discovery' => ['/.well-known/acp.json', true, true],
            'catalog page' => ['/some-product.html', false, false],
            'similar prefix' => ['/acp/v10/other', true, false],
            'module disabled' => ['/acp/v1/checkout_sessions', false, false],
        ];
    }

    public function testSessionPluginDisablesSessionStartForAcp(): void
    {
        $plugin = new SkipSessionForAcp($this->matcher('/acp/v1/checkout_sessions', true));

        $this->assertFalse($plugin->afterCheck($this->createMock(SessionStartChecker::class), true));
    }

    public function testSessionPluginKeepsTheCoreAnswerForOtherRequests(): void
    {
        $plugin = new SkipSessionForAcp($this->matcher('/checkout/cart', true));
        $checker = $this->createMock(SessionStartChecker::class);

        $this->assertTrue($plugin->afterCheck($checker, true));
        $this->assertFalse($plugin->afterCheck($checker, false));
    }

    public function testVersionPluginSkipsProcessForAcp(): void
    {
        $plugin = new SkipVersionCookieForAcp($this->matcher('/acp/v1/checkout_sessions', true));
        $called = false;

        $plugin->aroundProcess($this->createMock(Version::class), function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }

    public function testVersionPluginProceedsForOtherRequests(): void
    {
        $plugin = new SkipVersionCookieForAcp($this->matcher('/checkout/cart', true));
        $called = false;

        $plugin->aroundProcess($this->createMock(Version::class), function () use (&$called): void {
            $called = true;
        });

        $this->assertTrue($called);
    }

    private function matcher(string $path, bool $enabled): AcpPathMatcher
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('getBasePath')->willReturn('/acp/v1');
        $request = $this->createMock(HttpRequest::class);
        $request->method('getPathInfo')->willReturn($path);

        return new AcpPathMatcher($config, $storeManager, $request);
    }
}
