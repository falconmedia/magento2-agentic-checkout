<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Api;

/**
 * Carries an ACP flat error object and the HTTP status to answer with.
 */
class ApiException extends \RuntimeException
{
    public const TYPE_INVALID_REQUEST = 'invalid_request';
    public const TYPE_PROCESSING_ERROR = 'processing_error';
    public const TYPE_SERVICE_UNAVAILABLE = 'service_unavailable';

    /**
     * Initializes dependencies.
     *
     * @param int $httpStatus
     * @param string $errorType
     * @param string $errorCode
     * @param string $message
     * @param string|null $param
     * @param array $headers
     * @param array $extra
     */
    public function __construct(
        private readonly int $httpStatus,
        private readonly string $errorType,
        private readonly string $errorCode,
        string $message,
        private readonly ?string $param = null,
        private readonly array $headers = [],
        private readonly array $extra = []
    ) {
        parent::__construct($message);
    }

    /**
     * Get http status.
     *
     * @return int
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * Get headers.
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * To body.
     *
     * @return array<string, mixed>
     */
    public function toBody(): array
    {
        $body = [
            'type' => $this->errorType,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];
        if ($this->param !== null) {
            $body['param'] = $this->param;
        }

        return $body + $this->extra;
    }
}
