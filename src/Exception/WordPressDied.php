<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Exception;

use RuntimeException;
use WP_Error;

/**
 * Thrown in place of wp_die() during tests, which would otherwise end the
 * PHPUnit process. Assert on it with expectException(WordPressDied::class).
 */
final class WordPressDied extends RuntimeException
{
    /**
     * @param array<array-key, mixed> $args The arguments passed to wp_die()
     */
    public function __construct(
        string $message,
        public readonly string $title = '',
        public readonly array $args = [],
    ) {
        $response = $args['response'] ?? 0;

        parent::__construct($message, is_int($response) ? $response : 0);
    }

    /**
     * The handler WordPress calls instead of its own: wp_die() and its Ajax,
     * JSON, JSONP, XML and XML-RPC variants.
     *
     * @internal
     */
    public static function takeOverWpDie(): void
    {
        $handler = static fn(): callable => [self::class, 'raise'];

        foreach (
            [
                'wp_die_handler',
                'wp_die_ajax_handler',
                'wp_die_json_handler',
                'wp_die_jsonp_handler',
                'wp_die_xml_handler',
                'wp_die_xmlrpc_handler',
            ]
            as $hook
        ) {
            add_filter($hook, $handler, PHP_INT_MAX, 0);
        }
    }

    /**
     * @internal
     */
    public static function raise(
        mixed $message = '',
        mixed $title = '',
        mixed $args = [],
    ): never {
        if ($message instanceof WP_Error) {
            $message = $message->get_error_message();
        }

        throw new self(
            is_scalar($message) ? (string) $message : '',
            is_scalar($title) ? (string) $title : '',
            is_array($args) ? $args : [],
        );
    }
}
