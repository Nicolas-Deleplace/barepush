<?php
/**
 * Runs when the plugin is deleted from the WordPress admin.
 *
 * Deleting a plugin is an explicit act, so the subscriptions table and the stored keys
 * go with it. Deactivation, by contrast, leaves everything untouched.
 *
 * @package Barepush
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/src/Subscriptions.php';
require_once __DIR__ . '/src/VAPID.php';
require_once __DIR__ . '/src/Activator.php';

Barepush\Activator::uninstall();

delete_option('barepush_prompt_views');
