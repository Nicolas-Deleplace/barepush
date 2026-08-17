<?php
/**
 * Module registration.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    /** Each module exposes a single static register() that wires its own hooks. */
    public static function boot(): void
    {
        Subscriptions::register();
        Notifier::register();
        ServiceWorker::register();
        Front::register();

        if (is_admin()) {
            Admin::register();
        }
    }
}
