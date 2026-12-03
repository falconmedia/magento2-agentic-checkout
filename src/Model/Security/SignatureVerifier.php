<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Security;

use FalconMedia\AgenticCheckout\Model\Http\CanonicalJson;

/**
 * Verifies the Signature header: base64url HMAC-SHA256 over "<Timestamp>.<canonical JSON body>".
 */
class SignatureVerifier
{
    public const OK = 'ok';
    public const MISSING = 'missing';
    public const STALE = 'stale';
    public const INVALID = 'invalid';

    /**
     * Initializes dependencies.
     *
     * @param CanonicalJson $canonicalJson
     */
    public function __construct(private readonly CanonicalJson $canonicalJson)
    {
    }

    /**
     * Returns one of the result constants. A signature over the raw body is accepted as well as the canonical one.
     *
     * @param string $secret
     * @param string $signature
     * @param string $timestamp
     * @param string $rawBody
     * @param int $now
     * @param int $allowedSkew
     * @return string
     */
    public function verify(
        string $secret,
        string $signature,
        string $timestamp,
        string $rawBody,
        int $now,
        int $allowedSkew
    ): string {
        if ($signature === '' || $timestamp === '' || $secret === '') {
            return self::MISSING;
        }
        $time = $this->parseTimestamp($timestamp);
        if ($time === null || abs($now - $time) > $allowedSkew) {
            return self::STALE;
        }
        $candidates = [$rawBody];
        if (trim($rawBody) !== '') {
            try {
                $candidates[] = $this->canonicalJson->fromRaw($rawBody);
            } catch (\InvalidArgumentException) {
                return self::INVALID;
            }
        }
        foreach ($candidates as $body) {
            if (hash_equals($this->sign($secret, $timestamp, $body), $signature)) {
                return self::OK;
            }
        }

        return self::INVALID;
    }

    /**
     * Sign.
     *
     * @param string $secret
     * @param string $timestamp
     * @param string $body
     * @return string
     */
    public function sign(string $secret, string $timestamp, string $body): string
    {
        $mac = hash_hmac('sha256', $timestamp . '.' . $body, $secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    /**
     * Accepts only RFC 3339 timestamps with a Z or numeric offset.
     *
     * @param string $timestamp
     * @return int|null
     */
    private function parseTimestamp(string $timestamp): ?int
    {
        if (strlen($timestamp) > 40) {
            return null;
        }
        foreach (['Y-m-d\TH:i:sp', 'Y-m-d\TH:i:s.up'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $timestamp);
            $errors = \DateTimeImmutable::getLastErrors();
            $clean = $errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
            if ($date !== false && $clean) {
                return $date->getTimestamp();
            }
        }

        return null;
    }
}
