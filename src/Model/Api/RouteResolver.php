<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Api;

/**
 * Maps a method and a path below the base path to a session action.
 */
class RouteResolver
{
    public const CREATE = 'create';
    public const RETRIEVE = 'retrieve';
    public const UPDATE = 'update';
    public const COMPLETE = 'complete';
    public const CANCEL = 'cancel';

    private const SESSION_ID = '[A-Za-z0-9_\-]{1,64}';

    /**
     * Resolve.
     *
     * @param string $method
     * @param string $path
     * @return array{action: string, session_id: ?string, path: string} path is normalized without trailing slash
     */
    public function resolve(string $method, string $path): array
    {
        $path = '/' . trim($path, '/');
        $routes = [
            '#^/checkout_sessions$#' => ['POST' => self::CREATE],
            '#^/checkout_sessions/(' . self::SESSION_ID . ')$#' => ['GET' => self::RETRIEVE, 'POST' => self::UPDATE],
            '#^/checkout_sessions/(' . self::SESSION_ID . ')/complete$#' => ['POST' => self::COMPLETE],
            '#^/checkout_sessions/(' . self::SESSION_ID . ')/cancel$#' => ['POST' => self::CANCEL],
        ];
        foreach ($routes as $pattern => $actions) {
            if (!preg_match($pattern, $path, $matches)) {
                continue;
            }
            if (!isset($actions[$method])) {
                throw new ApiException(
                    405,
                    ApiException::TYPE_INVALID_REQUEST,
                    'method_not_allowed',
                    __('The method is not allowed for this endpoint.')->render(),
                    null,
                    ['Allow' => implode(', ', array_keys($actions))]
                );
            }

            return ['action' => $actions[$method], 'session_id' => $matches[1] ?? null, 'path' => $path];
        }

        throw new ApiException(
            404,
            ApiException::TYPE_INVALID_REQUEST,
            'not_found',
            __('Endpoint not found.')->render()
        );
    }
}
