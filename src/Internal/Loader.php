<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Closure;

/**
 * Loads WordPress the way wp-config.php and wp-load.php would, from inside a
 * function: PHPUnit includes the bootstrap from a method, so true global
 * scope is out of reach either way.
 *
 * @internal
 */
final class Loader
{
    /**
     * @param ?Closure(): void $beforeLoad
     */
    public static function load(Site $site, ?Closure $beforeLoad = null): void
    {
        FunctionConflicts::check($site->coreDirectory);
        $site->defineConstants();
        // wp-settings.php loads the plugin API with require_once, so loading
        // it first is safe and lets hooks be added before WordPress runs.
        require_once ABSPATH . 'wp-includes/plugin.php';
        $site->addEarlyHooks();

        if ($beforeLoad !== null) {
            $beforeLoad();
        }

        self::requireWordPress($site->admin);
    }

    /**
     * Includes wp-settings.php. Variables that WordPress files create at
     * file scope without declaring them global end up local to this function;
     * they are copied to the global scope afterwards.
     */
    private static function requireWordPress(bool $admin): void
    {
        // wp-settings.php reads $table_prefix as a variable of the scope it
        // is included in (declared global only in newer WordPress versions).
        global $table_prefix;
        $table_prefix = Site::TABLE_PREFIX;

        require ABSPATH . 'wp-settings.php';

        if ($admin) {
            require_once ABSPATH . 'wp-admin/includes/admin.php';
        }

        foreach (get_defined_vars() as $name => $value) {
            if (!array_key_exists($name, $GLOBALS) && $name !== 'admin') {
                $GLOBALS[$name] = $value;
            }
        }
    }
}
