<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Webhook;

use FalconMedia\AgenticCheckout\Model\Webhook\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlGuardTest extends TestCase
{
    #[DataProvider('rejectedUrls')]
    public function testRejectsUnsafeUrls(string $url): void
    {
        $this->assertFalse((new UrlGuard())->isAcceptableSyntax($url));
    }

    public static function rejectedUrls(): array
    {
        return [
            'plain http' => ['http://example.com/hook'],
            'loopback v4' => ['https://127.0.0.1/hook'],
            'loopback v6' => ['https://[::1]/hook'],
            'private 10' => ['https://10.0.0.5/hook'],
            'private 192' => ['https://192.168.1.10/hook'],
            'private 172' => ['https://172.16.0.1/hook'],
            'link local metadata' => ['https://169.254.169.254/latest/meta-data'],
            'localhost' => ['https://localhost/hook'],
            'sub localhost' => ['https://app.localhost/hook'],
            'credentials' => ['https://user:pass@example.com/hook'],
            'ftp' => ['ftp://example.com/hook'],
            'no scheme' => ['example.com/hook'],
            'empty' => [''],
        ];
    }

    #[DataProvider('deniedAddresses')]
    public function testDeniedRangesAreNotPublic(string $ip): void
    {
        $this->assertFalse((new UrlGuard())->isPublicAddress($ip));
    }

    public static function deniedAddresses(): array
    {
        return [
            'carrier grade nat' => ['100.64.0.1'],
            'carrier grade nat end' => ['100.127.255.254'],
            'benchmark' => ['198.18.0.1'],
            'benchmark end' => ['198.19.255.255'],
            'ietf protocol' => ['192.0.0.8'],
            'multicast' => ['224.0.0.1'],
            'reserved' => ['240.0.0.1'],
            'documentation' => ['203.0.113.9'],
            'nat64 private' => ['64:ff9b::a00:1'],
            'nat64 public' => ['64:ff9b::808:808'],
            '6to4 private' => ['2002:c0a8:101::1'],
            '6to4 public' => ['2002:808:808::1'],
            'mapped loopback' => ['::ffff:127.0.0.1'],
            'mapped private' => ['::ffff:10.0.0.1'],
            'unique local' => ['fd00::1'],
            'v6 documentation' => ['2001:db8::1'],
            'v6 multicast' => ['ff02::1'],
        ];
    }

    public function testBoundaryAddressesOutsideDeniedRangesAreAllowed(): void
    {
        $guard = new UrlGuard();
        $this->assertTrue($guard->isPublicAddress('100.63.255.255'));
        $this->assertTrue($guard->isPublicAddress('100.128.0.1'));
        $this->assertTrue($guard->isPublicAddress('198.17.255.255'));
        $this->assertTrue($guard->isPublicAddress('198.20.0.1'));
        $this->assertFalse($guard->isPublicAddress('::ffff:8.8.8.8'));
        $this->assertTrue($guard->isPublicAddress('2606:4700:4700::1111'));
    }

    public function testAcceptsPublicHttpsUrls(): void
    {
        $guard = new UrlGuard();
        $this->assertTrue($guard->isAcceptableSyntax('https://example.com/hook'));
        $this->assertTrue($guard->isAcceptableSyntax('https://8.8.8.8/hook'));
    }

    public function testPublicAddressCheck(): void
    {
        $guard = new UrlGuard();
        $this->assertTrue($guard->isPublicAddress('8.8.8.8'));
        $this->assertFalse($guard->isPublicAddress('127.0.0.1'));
        $this->assertFalse($guard->isPublicAddress('10.1.2.3'));
        $this->assertFalse($guard->isPublicAddress('fe80::1'));
        $this->assertFalse($guard->isPublicAddress('not-an-ip'));
    }

    public function testLiteralPublicIpResolvesToItselfAndPrivateDoesNot(): void
    {
        $guard = new UrlGuard();
        $this->assertSame('8.8.8.8', $guard->resolvePublicAddress('https://8.8.8.8/x'));
        $this->assertNull($guard->resolvePublicAddress('https://10.0.0.1/x'));
        $this->assertNull($guard->resolvePublicAddress('http://8.8.8.8/x'));
    }
}
