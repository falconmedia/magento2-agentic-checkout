<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Security;

use FalconMedia\AgenticCheckout\Model\Http\CanonicalJson;
use FalconMedia\AgenticCheckout\Model\Security\SignatureVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SignatureVerifierTest extends TestCase
{
    private const SECRET = 'top-secret';
    private const NOW = 1790000000;

    /**
     * @var SignatureVerifier $verifier
     */
    private SignatureVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new SignatureVerifier(new CanonicalJson());
    }

    private function timestamp(int $time = self::NOW): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $time);
    }

    public function testValidSignatureOverRawBody(): void
    {
        $body = '{"b":1,"a":2}';
        $signature = $this->verifier->sign(self::SECRET, $this->timestamp(), $body);

        $this->assertSame(
            SignatureVerifier::OK,
            $this->verifier->verify(self::SECRET, $signature, $this->timestamp(), $body, self::NOW, 300)
        );
    }

    public function testValidSignatureOverCanonicalBody(): void
    {
        $canonical = '{"a":2,"b":1}';
        $signature = $this->verifier->sign(self::SECRET, $this->timestamp(), $canonical);

        $this->assertSame(
            SignatureVerifier::OK,
            $this->verifier->verify(self::SECRET, $signature, $this->timestamp(), '{"b":1,"a":2}', self::NOW, 300)
        );
    }

    public function testWrongSecretIsInvalid(): void
    {
        $signature = $this->verifier->sign('other', $this->timestamp(), '{}');

        $this->assertSame(
            SignatureVerifier::INVALID,
            $this->verifier->verify(self::SECRET, $signature, $this->timestamp(), '{}', self::NOW, 300)
        );
    }

    public function testTamperedBodyIsInvalid(): void
    {
        $signature = $this->verifier->sign(self::SECRET, $this->timestamp(), '{"a":1}');

        $this->assertSame(
            SignatureVerifier::INVALID,
            $this->verifier->verify(self::SECRET, $signature, $this->timestamp(), '{"a":2}', self::NOW, 300)
        );
    }

    public function testTimestampOutsideSkewIsStale(): void
    {
        $old = $this->timestamp(self::NOW - 301);
        $signature = $this->verifier->sign(self::SECRET, $old, '{}');

        $this->assertSame(
            SignatureVerifier::STALE,
            $this->verifier->verify(self::SECRET, $signature, $old, '{}', self::NOW, 300)
        );
    }

    public function testTimestampOnTheEdgeOfTheSkewIsAccepted(): void
    {
        $edge = $this->timestamp(self::NOW - 300);
        $signature = $this->verifier->sign(self::SECRET, $edge, '{}');

        $this->assertSame(
            SignatureVerifier::OK,
            $this->verifier->verify(self::SECRET, $signature, $edge, '{}', self::NOW, 300)
        );
    }

    public function testGarbageTimestampIsStale(): void
    {
        $this->assertSame(
            SignatureVerifier::STALE,
            $this->verifier->verify(self::SECRET, 'abc', 'yesterday-ish', '{}', self::NOW, 300)
        );
    }

    public function testMissingPartsAreReportedAsMissing(): void
    {
        $this->assertSame(
            SignatureVerifier::MISSING,
            $this->verifier->verify(self::SECRET, '', $this->timestamp(), '{}', self::NOW, 300)
        );
        $this->assertSame(
            SignatureVerifier::MISSING,
            $this->verifier->verify(self::SECRET, 'abc', '', '{}', self::NOW, 300)
        );
        $this->assertSame(
            SignatureVerifier::MISSING,
            $this->verifier->verify('', 'abc', $this->timestamp(), '{}', self::NOW, 300)
        );
    }

    public function testSignatureIsUnpaddedBase64Url(): void
    {
        $signature = $this->verifier->sign(self::SECRET, $this->timestamp(), '{}');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $signature);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonStrictTimestamps(): array
    {
        return [
            'date only' => ['2026-11-29'],
            'no zone' => ['2026-11-29T10:00:00'],
            'free text' => ['now'],
            'unix time' => ['1790000000'],
            'relative' => ['+1 day'],
        ];
    }

    #[DataProvider('nonStrictTimestamps')]
    public function testNonRfc3339TimestampsAreStale(string $timestamp): void
    {
        $signature = $this->verifier->sign(self::SECRET, $timestamp, '{}');

        $this->assertSame(
            SignatureVerifier::STALE,
            $this->verifier->verify(self::SECRET, $signature, $timestamp, '{}', 1795000000, 99999999)
        );
    }

    public function testOffsetAndFractionalTimestampsAreAccepted(): void
    {
        foreach (['2026-11-29T11:00:00+01:00', '2026-11-29T10:00:00.250Z'] as $timestamp) {
            $now = (new \DateTimeImmutable($timestamp))->getTimestamp();
            $signature = $this->verifier->sign(self::SECRET, $timestamp, '{}');
            $this->assertSame(
                SignatureVerifier::OK,
                $this->verifier->verify(self::SECRET, $signature, $timestamp, '{}', $now, 300)
            );
        }
    }
}
