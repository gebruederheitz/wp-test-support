<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use WP_Block_Bindings_Registry;
use WP_Block_Pattern_Categories_Registry;
use WP_Block_Patterns_Registry;
use WP_Block_Styles_Registry;
use WP_Block_Type;
use WP_Block_Type_Registry;

/**
 * The block registries are singletons, not globals: what a test registers
 * there is unregistered afterwards, and block types a test unregistered or
 * replaced are registered again.
 *
 * @internal
 */
final readonly class BlockRegistrySnapshot
{
    /**
     * @param array<string, WP_Block_Type> $blockTypes
     * @param array<string, list<string>> $blockStyles Style names per block
     * @param list<string> $patterns
     * @param list<string> $patternCategories
     * @param list<string> $bindingSources
     */
    private function __construct(
        private array $blockTypes,
        private array $blockStyles,
        private array $patterns,
        private array $patternCategories,
        private array $bindingSources,
    ) {}

    public static function take(): self
    {
        return new self(
            WP_Block_Type_Registry::get_instance()->get_all_registered(),
            self::blockStyles(),
            self::patternNames(),
            self::names(
                WP_Block_Pattern_Categories_Registry::get_instance()->get_all_registered(),
            ),
            class_exists(WP_Block_Bindings_Registry::class)
                ? array_keys(
                    WP_Block_Bindings_Registry::get_instance()->get_all_registered(),
                )
                : [],
        );
    }

    public function restore(): void
    {
        $types = WP_Block_Type_Registry::get_instance();

        foreach ($types->get_all_registered() as $name => $type) {
            if (($this->blockTypes[$name] ?? null) !== $type) {
                $types->unregister($name);
            }
        }

        foreach ($this->blockTypes as $name => $type) {
            if (!$types->is_registered($name)) {
                $types->register($type);
            }
        }

        $styles = WP_Block_Styles_Registry::get_instance();

        foreach (self::blockStyles() as $block => $names) {
            foreach (
                array_diff($names, $this->blockStyles[$block] ?? [])
                as $name
            ) {
                $styles->unregister($block, $name);
            }
        }

        $patterns = WP_Block_Patterns_Registry::get_instance();

        foreach (array_diff(self::patternNames(), $this->patterns) as $name) {
            $patterns->unregister($name);
        }

        $categories = WP_Block_Pattern_Categories_Registry::get_instance();

        foreach (
            array_diff(
                self::names($categories->get_all_registered()),
                $this->patternCategories,
            )
            as $name
        ) {
            $categories->unregister($name);
        }

        if (class_exists(WP_Block_Bindings_Registry::class)) {
            $bindings = WP_Block_Bindings_Registry::get_instance();

            foreach (
                array_diff(
                    array_keys($bindings->get_all_registered()),
                    $this->bindingSources,
                )
                as $name
            ) {
                $bindings->unregister($name);
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private static function blockStyles(): array
    {
        return array_map(
            static fn(array $styles): array => array_map(
                'strval',
                array_keys($styles),
            ),
            WP_Block_Styles_Registry::get_instance()->get_all_registered(),
        );
    }

    /**
     * Pattern names without get_all_registered(), which renders every
     * pattern's content.
     *
     * @return list<string>
     */
    private static function patternNames(): array
    {
        $registry = WP_Block_Patterns_Registry::get_instance();
        $read = static fn(
            WP_Block_Patterns_Registry $registry,
        ): mixed => property_exists($registry, 'registered_patterns')
            ? $registry->registered_patterns
            : null;
        $patterns = \Closure::bind(
            $read,
            null,
            WP_Block_Patterns_Registry::class,
        )($registry);

        return is_array($patterns)
            ? array_map('strval', array_keys($patterns))
            : self::names($registry->get_all_registered());
    }

    /**
     * @param array<array-key, mixed> $entries Registry entries with a "name" key
     * @return list<string>
     */
    private static function names(array $entries): array
    {
        $names = [];

        foreach ($entries as $entry) {
            if (is_array($entry) && is_string($entry['name'] ?? null)) {
                $names[] = $entry['name'];
            }
        }

        return $names;
    }
}
