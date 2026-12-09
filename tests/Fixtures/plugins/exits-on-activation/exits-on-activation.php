<?php

/**
 * Plugin Name: Exits on Activation
 * Description: Ends the install process quietly, like a stray exit or wp_die() would.
 */

register_activation_hook(__FILE__, static function (): void {
    exit(0);
});
