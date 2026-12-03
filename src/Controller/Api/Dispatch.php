<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Controller\Api;

use FalconMedia\AgenticCheckout\Model\Api\ApiRequest;
use FalconMedia\AgenticCheckout\Model\Api\ApiResponse;
use FalconMedia\AgenticCheckout\Model\Api\Gateway;
use FalconMedia\AgenticCheckout\Model\Discovery\DocumentBuilder;
use FalconMedia\AgenticCheckout\Router\AcpRouter;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Front controller for the ACP API and the discovery document. It writes flat JSON straight to the response.
 */
class Dispatch implements HttpGetActionInterface, HttpPostActionInterface, CsrfAwareActionInterface
{
    private const HEADERS = [
        'authorization', 'content-type', 'idempotency-key', 'api-version', 'signature', 'timestamp', 'request-id',
    ];

    /**
     * Initializes dependencies.
     *
     * @param HttpRequest $request
     * @param HttpResponse $response
     * @param Gateway $gateway
     * @param DocumentBuilder $documentBuilder
     * @param StoreManagerInterface $storeManager
     * @param RemoteAddress $remoteAddress
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly HttpResponse $response,
        private readonly Gateway $gateway,
        private readonly DocumentBuilder $documentBuilder,
        private readonly StoreManagerInterface $storeManager,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResponseInterface
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        if ($this->request->getParam(AcpRouter::PARAM_ROUTE) === 'discovery') {
            return $this->write(
                new ApiResponse(
                    200,
                    $this->documentBuilder->build($storeId),
                    ['Cache-Control' => 'public, max-age=3600']
                )
            );
        }

        return $this->write($this->gateway->handle($this->buildRequest($storeId)));
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Token-authenticated API calls carry no form key, so the CSRF check is skipped.
     *
     * @param RequestInterface $request
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * Build request.
     *
     * @param int $storeId
     * @return ApiRequest
     */
    private function buildRequest(int $storeId): ApiRequest
    {
        $headers = [];
        foreach (self::HEADERS as $name) {
            $value = $this->request->getHeader($name);
            if (is_string($value) && $value !== '') {
                $headers[$name] = $value;
            }
        }

        return new ApiRequest(
            strtoupper((string)$this->request->getMethod()),
            (string)$this->request->getParam(AcpRouter::PARAM_PATH, '/'),
            $headers,
            (string)$this->request->getContent(),
            (string)$this->remoteAddress->getRemoteAddress(),
            $storeId,
            (bool)$this->request->isSecure()
        );
    }

    /**
     * Write.
     *
     * @param ApiResponse $apiResponse
     * @return ResponseInterface
     */
    private function write(ApiResponse $apiResponse): ResponseInterface
    {
        $this->response->setHttpResponseCode($apiResponse->status);
        $this->response->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->response->setHeader('Cache-Control', 'no-store', true);
        $this->response->setHeader('X-Content-Type-Options', 'nosniff', true);
        foreach ($apiResponse->headers as $name => $value) {
            $this->response->setHeader($name, $value, true);
        }
        $this->response->setBody((string)json_encode(
            $apiResponse->body === [] ? new \stdClass() : $apiResponse->body,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        ));

        return $this->response;
    }
}
