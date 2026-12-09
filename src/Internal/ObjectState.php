<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Closure;

/**
 * Reads and writes all properties of an object, private ones included, so
 * an object WordPress changes in place can be put back in place: everything
 * that holds it keeps holding the same object.
 *
 * @internal
 */
final class ObjectState
{
    /**
     * @param list<string> $copyMembers Array properties whose object members
     *     are copied too (one level), because WordPress changes them in place
     * @return array<string, mixed>
     */
    public static function capture(
        object $object,
        array $copyMembers = [],
    ): array {
        /** @var array<string, mixed> $properties */
        $properties = Closure::bind(
            fn(): array => get_object_vars($this),
            $object,
            $object::class,
        )();

        return self::copyMembers($properties, $copyMembers);
    }

    /**
     * @param array<string, mixed> $properties From capture()
     * @param list<string> $copyMembers The same as for capture()
     */
    public static function apply(
        object $object,
        array $properties,
        array $copyMembers = [],
    ): void {
        // Copies again, so the captured state stays intact for the next time.
        $properties = self::copyMembers($properties, $copyMembers);

        Closure::bind(
            function (array $properties): void {
                foreach ($properties as $name => $value) {
                    $this->$name = $value;
                }
            },
            $object,
            $object::class,
        )($properties);
    }

    /**
     * The instance of a singleton, if it has been created; null otherwise.
     *
     * @param class-string $class
     */
    public static function singleton(
        string $class,
        string $property = 'instance',
    ): ?object {
        if (
            !class_exists($class, false) ||
            !property_exists($class, $property)
        ) {
            return null;
        }

        $instance = Closure::bind(
            static fn(): mixed => $class::$$property,
            null,
            $class,
        )();

        return is_object($instance) ? $instance : null;
    }

    /**
     * Drops the instance of a singleton, so its next use creates it anew.
     *
     * @param class-string $class
     */
    public static function forgetSingleton(
        string $class,
        string $property = 'instance',
    ): void {
        if (class_exists($class, false) && property_exists($class, $property)) {
            Closure::bind(
                static function () use ($class, $property): void {
                    $class::$$property = null;
                },
                null,
                $class,
            )();
        }
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string> $names
     * @return array<string, mixed>
     */
    private static function copyMembers(array $properties, array $names): array
    {
        foreach ($names as $name) {
            if (is_array($properties[$name] ?? null)) {
                $properties[$name] = array_map(
                    static fn(mixed $member): mixed => is_object($member)
                        ? clone $member
                        : $member,
                    $properties[$name],
                );
            }
        }

        return $properties;
    }
}
