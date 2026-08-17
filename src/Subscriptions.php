<?php
/**
 * Subscription storage and public REST endpoints.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Subscriptions
{
    public const REST_NAMESPACE = 'barepush/v1';

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'barepush_subs';
    }

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'rest']);
    }

    public static function rest(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/subscribe', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true', // public: subscribing is anonymous
            'callback'            => [self::class, 'subscribe'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/unsubscribe', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'unsubscribe'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/payload', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => [Notifier::class, 'payload'],
        ]);
    }

    public static function subscribe(\WP_REST_Request $r): \WP_REST_Response
    {
        $sub      = $r->get_param('subscription');
        $endpoint = is_array($sub) ? esc_url_raw((string) ($sub['endpoint'] ?? '')) : '';
        $keys     = (is_array($sub) && is_array($sub['keys'] ?? null)) ? $sub['keys'] : [];

        if (! $endpoint || empty($keys['p256dh']) || empty($keys['auth'])) {
            return new \WP_REST_Response(['ok' => false, 'error' => 'invalid_subscription'], 400);
        }

        // Only accept endpoints from real push services, not arbitrary URLs.
        if (! self::is_allowed_endpoint($endpoint)) {
            return new \WP_REST_Response(['ok' => false, 'error' => 'endpoint_not_allowed'], 400);
        }

        $segments = array_values(array_filter(array_map('sanitize_key', (array) $r->get_param('segments'))));

        self::store($endpoint, (string) $keys['p256dh'], (string) $keys['auth'], $segments);

        return new \WP_REST_Response(['ok' => true], 200);
    }

    /**
     * Inserts or updates a subscription. Public so companion code can register a
     * subscription while arming its own kind of reminder.
     *
     * @param array<int,string> $segments
     */
    public static function store(string $endpoint, string $p256dh, string $auth, array $segments = []): void
    {
        global $wpdb;

        $t = self::table();

        // A table name cannot be a prepared placeholder, so it is interpolated. It comes
        // from $wpdb->prefix and never from a request. The endpoint is prepared.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE endpoint = %s", $endpoint));

        $data = [
            'endpoint'   => $endpoint,
            'p256dh'     => sanitize_text_field($p256dh),
            'auth'       => sanitize_text_field($auth),
            'segments'   => (string) wp_json_encode($segments),
            'updated_at' => current_time('mysql'),
        ];

        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update($t, $data, ['id' => (int) $existing]);
        } else {
            $data['created_at'] = current_time('mysql');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->insert($t, $data);
        }
    }

    public static function unsubscribe(\WP_REST_Request $r): \WP_REST_Response
    {
        $endpoint = esc_url_raw((string) $r->get_param('endpoint'));
        if ($endpoint) {
            self::delete_endpoint($endpoint);
        }
        return new \WP_REST_Response(['ok' => true], 200);
    }

    public static function count(): int
    {
        global $wpdb;

        // Own table, no user input in the query, admin-only display.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table());
    }

    /**
     * Subscribers concerned by a segment. An empty segment list on the subscriber's
     * side means "send me everything".
     *
     * @return array<int,object>
     */
    public static function for_segment(string $segment): array
    {
        global $wpdb;

        // Own table, no user input in the query. Segment filtering happens in PHP below,
        // because a subscriber with no segments must match every segment.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results('SELECT * FROM ' . self::table());
        if (! $rows) {
            return [];
        }
        if ('' === $segment) {
            return $rows;
        }
        $out = [];
        foreach ($rows as $row) {
            $segs = json_decode((string) $row->segments, true);
            if (! is_array($segs) || ! $segs || in_array($segment, $segs, true)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    public static function find(string $endpoint): ?object
    {
        global $wpdb;
        $t = self::table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE endpoint = %s", $endpoint));
        return $row ?: null;
    }

    public static function delete_endpoint(string $endpoint): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(self::table(), ['endpoint' => $endpoint]);
    }

    /**
     * Push services are a short, known list. Filter `barepush_endpoint_hosts` accepts
     * an array of host suffixes if a new one appears before the plugin is updated.
     */
    private static function is_allowed_endpoint(string $endpoint): bool
    {
        $host = (string) wp_parse_url($endpoint, PHP_URL_HOST);
        if ('' === $host || 'https' !== wp_parse_url($endpoint, PHP_URL_SCHEME)) {
            return false;
        }

        /** @var array<int,string> $hosts */
        $hosts = (array) apply_filters('barepush_endpoint_hosts', [
            'push.services.mozilla.com',
            'fcm.googleapis.com',
            'android.googleapis.com',
            'notify.windows.com',
            'push.apple.com',
            'updates.push.services.mozilla.com',
        ]);

        foreach ($hosts as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }
        return false;
    }
}
