<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Api;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Api\RouteResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RouteResolverTest extends TestCase
{
    #[DataProvider('routes')]
    public function testResolvesRoutes(string $method, string $path, string $action, ?string $id): void
    {
        $this->assertSame(
            ['action' => $action, 'session_id' => $id, 'path' => '/' . trim($path, '/')],
            (new RouteResolver())->resolve($method, $path)
        );
    }

    public static function routes(): array
    {
        return [
            ['POST', '/checkout_sessions', RouteResolver::CREATE, null],
            ['GET', '/checkout_sessions/abc_1', RouteResolver::RETRIEVE, 'abc_1'],
            ['POST', '/checkout_sessions/abc_1', RouteResolver::UPDATE, 'abc_1'],
            ['POST', '/checkout_sessions/abc_1/complete', RouteResolver::COMPLETE, 'abc_1'],
            ['POST', '/checkout_sessions/abc_1/cancel/', RouteResolver::CANCEL, 'abc_1'],
        ];
    }

    public function testUnknownPathIs404(): void
    {
        try {
            (new RouteResolver())->resolve('GET', '/nope');
            $this->fail('Expected exception');
        } catch (ApiException $exception) {
            $this->assertSame(404, $exception->getHttpStatus());
        }
    }

    public function testWrongMethodIs405(): void
    {
        try {
            (new RouteResolver())->resolve('GET', '/checkout_sessions');
            $this->fail('Expected exception');
        } catch (ApiException $exception) {
            $this->assertSame(405, $exception->getHttpStatus());
        }
    }

    public function testSessionIdWithTraversalCharactersIsNotRouted(): void
    {
        $this->expectException(ApiException::class);
        (new RouteResolver())->resolve('GET', '/checkout_sessions/../etc');
    }
}
