<?php
/**
 * Table creation, schema upgrades, rewrite rules.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Activator
{
    public const OPTION_DB_VERSION = 'barepush_db_version';

    public static function activate(): void
    {
        self::install_table();
        update_option(self::OPTION_DB_VERSION, BAREPUSH_DB_VERSION, false);

        // The service worker is served from a rewrite rule, so the rules must be rebuilt.
        ServiceWorker::rewrite();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    /**
     * Replays the schema when the plugin is updated in place, since activation
     * hooks do not fire on update.
     */
    public static function maybe_upgrade(): void
    {
        if (get_option(self::OPTION_DB_VERSION) === BAREPUSH_DB_VERSION) {
            return;
        }
        self::install_table();
        update_option(self::OPTION_DB_VERSION, BAREPUSH_DB_VERSION, false);

        add_action('init', static function (): void {
            flush_rewrite_rules();
        }, 99);
    }

    private static function install_table(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table   = Subscriptions::table();
        $collate = $wpdb->get_charset_collate();

        // endpoint is the browser-issued subscription URL and is unique per device.
        // It is long, hence the 191-char index prefix (utf8mb4 key length limit).
        dbDelta(
            "CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                endpoint TEXT NOT NULL,
                p256dh VARCHAR(255) NOT NULL DEFAULT '',
                auth VARCHAR(255) NOT NULL DEFAULT '',
                segments TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY (id),
                KEY endpoint (endpoint(191))
            ) {$collate};"
        );
    }

    /** Removes the subscriptions table and every stored option. Never called automatically. */
    public static function uninstall(): void
    {
        global $wpdb;

        $table = Subscriptions::table();
        $wpdb->query("DROP TABLE IF EXISTS {$table}"); // phpcs:ignore WordPress.DB

        delete_option(VAPID::OPTION);
        delete_option(VAPID::OPTION_EMAIL);
        delete_option(self::OPTION_DB_VERSION);
    }
}
