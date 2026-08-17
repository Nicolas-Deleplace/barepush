<?php
/**
 * Sending: schedules a push on publication, and serves the payload the service
 * worker asks for.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Notifier
{
    public const HOOK = 'barepush_send';

    public static function register(): void
    {
        add_action('transition_post_status', [self::class, 'on_publish'], 10, 3);
        add_action(self::HOOK, [self::class, 'run'], 10, 1);
    }

    public static function on_publish(string $new, string $old, \WP_Post $post): void
    {
        if ('publish' !== $new || 'publish' === $old) {
            return;
        }

        /** @var array<int,string> $types */
        $types = (array) apply_filters('barepush_post_types', ['post']);
        if (! in_array($post->post_type, $types, true)) {
            return;
        }

        /** Return false to skip the notification for this post. */
        if (! apply_filters('barepush_should_notify', true, $post)) {
            return;
        }

        if (! wp_next_scheduled(self::HOOK, [(int) $post->ID])) {
            // Small delay: lets metadata and caches settle before the browsers come back for the payload.
            wp_schedule_single_event(time() + 30, self::HOOK, [(int) $post->ID]);
        }
    }

    public static function run(int $post_id): void
    {
        if (! VAPID::has_keys()) {
            return;
        }
        $post = get_post($post_id);
        if (! $post || 'publish' !== $post->post_status) {
            return;
        }
        foreach (Subscriptions::for_segment(self::primary_slug($post_id)) as $sub) {
            $code = self::send($sub);
            if (in_array($code, [404, 410], true)) {
                Subscriptions::delete_endpoint($sub->endpoint); // expired subscription
            }
        }
    }

    /** Top-level category slug of the post, used for segment targeting. */
    private static function primary_slug(int $post_id): string
    {
        $cats = get_the_category($post_id);
        if (! $cats) {
            return '';
        }
        $cat = $cats[0];
        $anc = get_ancestors($cat->term_id, 'category');
        $top = $anc ? (int) end($anc) : (int) $cat->term_id;
        $t   = get_term($top, 'category');
        return ($t instanceof \WP_Term) ? $t->slug : '';
    }

    /**
     * Data-less send to one subscriber. Returns the HTTP status code, 0 on network error.
     *
     * The status code matters: 201 means delivered to the push service, 410 means the
     * subscription is gone. Discarding it makes a rejected send indistinguishable from
     * a notification the user simply has not seen yet.
     */
    public static function send(object $sub): int
    {
        $res = wp_remote_post($sub->endpoint, [
            'timeout' => 8,
            'headers' => [
                'TTL'            => (string) apply_filters('barepush_ttl', DAY_IN_SECONDS),
                'Authorization'  => VAPID::auth_header($sub->endpoint),
                'Content-Length' => '0',
            ],
            'body'    => '',
        ]);
        return is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
    }

    /** Sends the current payload to every subscriber. Returns the number accepted. */
    public static function send_all(): int
    {
        if (! VAPID::has_keys()) {
            return 0;
        }
        $ok = 0;
        foreach (Subscriptions::for_segment('') as $sub) {
            $code = self::send($sub);
            if (in_array($code, [200, 201], true)) {
                $ok++;
            } elseif (in_array($code, [404, 410], true)) {
                Subscriptions::delete_endpoint($sub->endpoint);
            }
        }
        return $ok;
    }

    /**
     * REST: what the service worker should display.
     *
     * The browser passes its own subscription endpoint as `e`. That is the extension
     * point: `barepush_payload` receives (null, $endpoint) and any array returned wins
     * over the default "latest post" payload, so a companion plugin can answer
     * per-subscriber without ever encrypting a payload.
     */
    public static function payload(\WP_REST_Request $r): \WP_REST_Response
    {
        $endpoint = esc_url_raw((string) $r->get_param('e'));

        /** @var array<string,mixed>|null $custom */
        $custom = apply_filters('barepush_payload', null, $endpoint);
        if (is_array($custom)) {
            return new \WP_REST_Response($custom, 200);
        }

        $posts = get_posts([
            'numberposts' => 1,
            'post_status' => 'publish',
            'post_type'   => (array) apply_filters('barepush_post_types', ['post']),
        ]);

        if (! $posts) {
            return new \WP_REST_Response([
                'title' => get_bloginfo('name'),
                'body'  => '',
                'url'   => home_url('/'),
                'icon'  => '',
                'kind'  => 'post',
            ], 200);
        }

        $p   = $posts[0];
        $img = has_post_thumbnail($p) ? (string) get_the_post_thumbnail_url($p, 'medium') : '';

        return new \WP_REST_Response([
            'title' => get_bloginfo('name'),
            'body'  => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES, 'UTF-8'),
            'url'   => (string) get_permalink($p),
            'icon'  => $img,
            'kind'  => 'post',
        ], 200);
    }
}
