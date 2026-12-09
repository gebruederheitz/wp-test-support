<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;
use WP_REST_Request;

/**
 * Each test gets a REST server of its own, built when it is first used, so
 * rest_api_init fires in every test.
 */
final class RestTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // A server that exists before the first snapshot, as one created
        // by an earlier test class or at load time would.
        rest_get_server();
    }

    public function testServesARouteRegisteredOnRestApiInit(): void
    {
        self::addRoute('/a');

        $response = rest_do_request(new WP_REST_Request('GET', '/wpts/v1/a'));

        $this->assertSame(200, $response->get_status());
        $this->assertSame('/a', $response->get_data());
    }

    #[Depends('testServesARouteRegisteredOnRestApiInit')]
    public function testRegistersRoutesAgainInTheNextTest(): void
    {
        self::addRoute('/b');

        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey(
            '/wpts/v1/b',
            $routes,
            'rest_api_init ran again',
        );
        $this->assertArrayNotHasKey(
            '/wpts/v1/a',
            $routes,
            'the earlier route is gone',
        );
    }

    /**
     * @param non-falsy-string $path
     */
    private static function addRoute(string $path): void
    {
        add_action('rest_api_init', static function () use ($path): void {
            register_rest_route('wpts/v1', $path, [
                'methods' => 'GET',
                'callback' => static fn(): string => $path,
                'permission_callback' => '__return_true',
            ]);
        });
    }
}
