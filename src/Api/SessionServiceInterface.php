<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Api;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Api\ApiResponse;

/**
 * Checkout session lifecycle. Request arrays are the validated bodies of the ACP endpoints.
 */
interface SessionServiceInterface
{
    /**
     * Create.
     *
     * @param array $data
     * @param int $clientId
     * @param int $storeId
     * @return ApiResponse
     */
    public function create(array $data, int $clientId, int $storeId): ApiResponse;

    /**
     * Retrieve.
     *
     * @param string $sessionId
     * @param int $clientId
     * @return ApiResponse
     */
    public function retrieve(string $sessionId, int $clientId): ApiResponse;

    /**
     * Update.
     *
     * @param string $sessionId
     * @param array $data
     * @param int $clientId
     * @return ApiResponse
     */
    public function update(string $sessionId, array $data, int $clientId): ApiResponse;

    /**
     * Complete.
     *
     * @param string $sessionId
     * @param array $data
     * @param int $clientId
     * @return ApiResponse
     */
    public function complete(string $sessionId, array $data, int $clientId): ApiResponse;

    /**
     * Cancel.
     *
     * @param string $sessionId
     * @param int $clientId
     * @return ApiResponse
     */
    public function cancel(string $sessionId, int $clientId): ApiResponse;
}
