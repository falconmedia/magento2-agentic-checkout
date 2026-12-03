<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Api;

use FalconMedia\AgenticCheckout\Api\RateLimiterInterface;
use FalconMedia\AgenticCheckout\Api\SessionServiceInterface;
use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Idempotency\Fingerprint;
use FalconMedia\AgenticCheckout\Model\Idempotency\IdempotencyStore;
use FalconMedia\AgenticCheckout\Model\Request\RequestValidator;
use FalconMedia\AgenticCheckout\Model\Security\ReplayGuard;
use FalconMedia\AgenticCheckout\Model\Security\SignatureVerifier;
use Psr\Log\LoggerInterface;

/**
 * Request pipeline: route, authentication, rate limit, version, signature, idempotency, then the session action.
 */
class Gateway
{
    private const PER_REQUEST_HEADERS = ['Idempotency-Key', 'Request-Id', 'Idempotent-Replayed'];

    private const AUTH_FAILURE_LIMIT = 30;

    /**
     * Initializes dependencies.
     *
     * @param RouteResolver $routeResolver
     * @param ClientRepository $clients
     * @param RateLimiterInterface $rateLimiter
     * @param Versions $versions
     * @param SignatureVerifier $signatureVerifier
     * @param Fingerprint $fingerprint
     * @param IdempotencyStore $idempotency
     * @param RequestValidator $validator
     * @param SessionServiceInterface $sessionService
     * @param Config $config
     * @param ReplayGuard $replayGuard
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RouteResolver $routeResolver,
        private readonly ClientRepository $clients,
        private readonly RateLimiterInterface $rateLimiter,
        private readonly Versions $versions,
        private readonly SignatureVerifier $signatureVerifier,
        private readonly Fingerprint $fingerprint,
        private readonly IdempotencyStore $idempotency,
        private readonly RequestValidator $validator,
        private readonly SessionServiceInterface $sessionService,
        private readonly Config $config,
        private readonly ReplayGuard $replayGuard,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Handle.
     *
     * @param ApiRequest $request
     * @return ApiResponse
     */
    public function handle(ApiRequest $request): ApiResponse
    {
        $idempotencyId = null;
        try {
            if (!$request->secure) {
                throw new ApiException(
                    403,
                    ApiException::TYPE_INVALID_REQUEST,
                    'https_required',
                    __('The API is only available over HTTPS.')->render()
                );
            }
            $route = $this->routeResolver->resolve($request->method, $request->path);
            $client = $this->authenticate($request);
            $this->rateLimiter->consume(
                'client_' . $client['id'],
                $this->config->getRateLimitPerMinute($request->storeId)
            );
            $this->checkVersion($request);
            $this->checkSignature($request, $client['id'], $client['signing_secret']);
            $isPost = $request->method === 'POST';
            $body = $this->decodeBody($request, $isPost);
            if ($isPost) {
                $key = $this->idempotencyKey($request);
                $scopeHash = $this->fingerprint->scopeHash($client['id'], $route['path'], $key);
                $begun = $this->idempotency->begin(
                    $client['id'],
                    $scopeHash,
                    $this->fingerprint->fromBody($request->body)
                );
                $idempotencyId = $begun['id'];
                if ($begun['replay'] !== null) {
                    $idempotencyId = null;

                    return $this->decorate(
                        new ApiResponse(
                            $begun['replay']['status'],
                            (array)json_decode($begun['replay']['body'], true),
                            ['Idempotent-Replayed' => 'true'] + $begun['replay']['headers']
                        ),
                        $request
                    );
                }
            }
            $response = $this->execute($route, $body, $client['id'], $request->storeId);
        } catch (ApiException $exception) {
            $response = new ApiResponse($exception->getHttpStatus(), $exception->toBody(), $exception->getHeaders());
        } catch (\Throwable $throwable) {
            $this->logRequestFailure($throwable, $request);
            $response = new ApiResponse(500, [
                'type' => ApiException::TYPE_PROCESSING_ERROR,
                'code' => 'internal_error',
                'message' => (string)__('An internal error occurred.'),
            ]);
        }
        if ($idempotencyId !== null) {
            $this->finishIdempotency($idempotencyId, $response);
        }

        return $this->decorate($response, $request);
    }

    /**
     * Authenticate.
     *
     * @param ApiRequest $request
     * @return array{id: int, name: string, signing_secret: string}
     */
    private function authenticate(ApiRequest $request): array
    {
        $header = $request->header('Authorization');
        $client = null;
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            $client = $this->clients->authenticate($matches[1]);
        }
        if ($client === null) {
            $this->rateLimiter->consume('authfail_' . $request->remoteAddress, self::AUTH_FAILURE_LIMIT);
            throw new ApiException(
                401,
                ApiException::TYPE_INVALID_REQUEST,
                'unauthorized',
                __('Authentication failed.')->render(),
                null,
                ['WWW-Authenticate' => 'Bearer']
            );
        }

        return $client;
    }

    /**
     * Check version.
     *
     * @param ApiRequest $request
     */
    private function checkVersion(ApiRequest $request): void
    {
        $version = $request->header('API-Version');
        if ($this->versions->isSupported($version)) {
            return;
        }
        throw new ApiException(
            400,
            ApiException::TYPE_INVALID_REQUEST,
            $version === '' ? 'missing_api_version' : 'unsupported_api_version',
            __('The API-Version header is missing or not supported.')->render(),
            null,
            [],
            ['supported_versions' => Versions::SUPPORTED]
        );
    }

    /**
     * Check signature.
     *
     * @param ApiRequest $request
     * @param int $clientId
     * @param string $secret
     */
    private function checkSignature(ApiRequest $request, int $clientId, string $secret): void
    {
        $signature = $request->header('Signature');
        if ($signature === '' && !$this->config->isSignatureRequired($request->storeId)) {
            return;
        }
        $result = $this->signatureVerifier->verify(
            $secret,
            $signature,
            $request->header('Timestamp'),
            $request->body,
            time(),
            $this->config->getSignatureSkewSeconds($request->storeId)
        );
        if ($result === SignatureVerifier::OK) {
            $skew = $this->config->getSignatureSkewSeconds($request->storeId);
            if (!$this->replayGuard->register($clientId, $signature, 2 * $skew)) {
                throw new ApiException(
                    401,
                    ApiException::TYPE_INVALID_REQUEST,
                    'replayed_request',
                    __('Request signature verification failed.')->render()
                );
            }

            return;
        }
        $code = match ($result) {
            SignatureVerifier::MISSING => 'signature_required',
            SignatureVerifier::STALE => 'timestamp_out_of_range',
            default => 'invalid_signature',
        };
        throw new ApiException(
            401,
            ApiException::TYPE_INVALID_REQUEST,
            $code,
            __('Request signature verification failed.')->render()
        );
    }

    /**
     * Decode body.
     *
     * @param ApiRequest $request
     * @param bool $isPost
     * @return array<string, mixed>
     */
    private function decodeBody(ApiRequest $request, bool $isPost): array
    {
        if (!$isPost || trim($request->body) === '') {
            return [];
        }
        if (stripos($request->header('Content-Type'), 'application/json') !== 0) {
            throw new ApiException(
                415,
                ApiException::TYPE_INVALID_REQUEST,
                'unsupported_media_type',
                __('The content type must be application/json.')->render()
            );
        }

        return $this->validator->decode($request->body);
    }

    /**
     * Idempotency key.
     *
     * @param ApiRequest $request
     * @return string
     */
    private function idempotencyKey(ApiRequest $request): string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === '') {
            throw new ApiException(
                400,
                ApiException::TYPE_INVALID_REQUEST,
                'idempotency_key_required',
                __('The Idempotency-Key header is required on all POST requests.')->render()
            );
        }
        if (strlen($key) > 255 || !preg_match('/^[\x20-\x7E]+$/', $key)) {
            throw new ApiException(
                400,
                ApiException::TYPE_INVALID_REQUEST,
                'invalid_idempotency_key',
                __('The Idempotency-Key header is not valid.')->render()
            );
        }

        return $key;
    }

    /**
     * Execute.
     *
     * @param array $route
     * @param array $body
     * @param int $clientId
     * @param int $storeId
     * @return ApiResponse
     */
    private function execute(array $route, array $body, int $clientId, int $storeId): ApiResponse
    {
        $id = (string)$route['session_id'];

        return match ($route['action']) {
            RouteResolver::CREATE => $this->sessionService->create(
                $this->validator->validateCreate($body),
                $clientId,
                $storeId
            ),
            RouteResolver::RETRIEVE => $this->sessionService->retrieve($id, $clientId),
            RouteResolver::UPDATE => $this->sessionService->update(
                $id,
                $this->validator->validateUpdate($body),
                $clientId
            ),
            RouteResolver::COMPLETE => $this->sessionService->complete(
                $id,
                $this->validator->validateComplete($body),
                $clientId
            ),
            default => $this->cancel($id, $body, $clientId),
        };
    }

    /**
     * Cancel.
     *
     * @param string $id
     * @param array $body
     * @param int $clientId
     * @return ApiResponse
     */
    private function cancel(string $id, array $body, int $clientId): ApiResponse
    {
        $this->validator->validateCancel($body);

        return $this->sessionService->cancel($id, $clientId);
    }

    /**
     * Logs class, code and request id. The message is only written when debug logging is on.
     *
     * @param \Throwable $throwable
     * @param ApiRequest $request
     */
    private function logRequestFailure(\Throwable $throwable, ApiRequest $request): void
    {
        $context = [
            'class' => get_class($throwable),
            'code' => $throwable->getCode(),
            'request_id' => $request->header('Request-Id'),
        ];
        if ($this->config->isDebugLogging($request->storeId)) {
            $context['message'] = $throwable->getMessage();
        }
        $this->logger->error('Agentic checkout request failed', $context);
    }

    /**
     * Stores answers below 500 for replay and frees the key after a server error.
     *
     * @param int $idempotencyId
     * @param ApiResponse $response
     */
    private function finishIdempotency(int $idempotencyId, ApiResponse $response): void
    {
        try {
            if ($response->status >= 500) {
                $this->idempotency->release($idempotencyId);

                return;
            }
            $this->idempotency->complete(
                $idempotencyId,
                $response->status,
                (string)json_encode($response->body, JSON_INVALID_UTF8_SUBSTITUTE),
                array_diff_key($response->headers, array_flip(self::PER_REQUEST_HEADERS))
            );
        } catch (\Throwable $throwable) {
            $this->logger->error('Agentic checkout idempotency update failed: ' . get_class($throwable));
        }
    }

    /**
     * Decorate.
     *
     * @param ApiResponse $response
     * @param ApiRequest $request
     * @return ApiResponse
     */
    private function decorate(ApiResponse $response, ApiRequest $request): ApiResponse
    {
        $headers = $response->headers;
        if ($request->method === 'POST' && preg_match('/^[\x20-\x7E]{1,255}$/', $request->header('Idempotency-Key'))) {
            $headers['Idempotency-Key'] = $request->header('Idempotency-Key');
        }
        if (preg_match('/^[A-Za-z0-9._:\-]{1,128}$/', $request->header('Request-Id'))) {
            $headers['Request-Id'] = $request->header('Request-Id');
        }

        return new ApiResponse($response->status, $response->body, $headers);
    }
}
