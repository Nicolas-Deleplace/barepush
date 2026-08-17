<?php
/**
 * Front end: opt-in script, its configuration, and the subscribe button.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Front
{
    public const OPTION_PROMPT = 'barepush_prompt_views';
    public const HANDLE        = 'barepush';

    public static function register(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_shortcode('barepush_button', [self::class, 'shortcode']);
    }

    public static function enqueue(): void
    {
        if (! VAPID::has_keys()) {
            return; // no keys, no opt-in
        }

        // Version taken from the file's mtime rather than the plugin version: a fix
        // shipped without a version bump would otherwise stay cached in the browser.
        $file = BAREPUSH_DIR . 'assets/barepush.js';
        $ver  = file_exists($file) ? (string) filemtime($file) : BAREPUSH_VERSION;

        wp_enqueue_script(
            self::HANDLE,
            BAREPUSH_URL . 'assets/barepush.js',
            [],
            $ver,
            ['strategy' => 'defer', 'in_footer' => true]
        );

        wp_localize_script(self::HANDLE, 'BarepushConfig', [
            'publicKey'   => VAPID::public_key(),
            'subscribe'   => esc_url_raw(rest_url(Subscriptions::REST_NAMESPACE . '/subscribe')),
            'unsubscribe' => esc_url_raw(rest_url(Subscriptions::REST_NAMESPACE . '/unsubscribe')),
            'sw'          => ServiceWorker::url(),
            'nonce'       => wp_create_nonce('wp_rest'),
            'promptAfter' => (int) get_option(self::OPTION_PROMPT, 2),
            'i18n'        => [
                'prompt'     => __('Get a notification when we publish something new?', 'barepush'),
                'accept'     => __('Enable', 'barepush'),
                'dismiss'    => __('Not now', 'barepush'),
                'done'       => __('You are subscribed to notifications.', 'barepush'),
                'subscribed' => __('Subscribed', 'barepush'),
                'blocked'    => __('Notifications are blocked. Allow them for this site in your browser settings.', 'barepush'),
                'failed'     => __('Subscription failed, please try again later.', 'barepush'),
            ],
        ]);
    }

    /**
     * Subscribe button. Falls back to its href when push is unsupported, so the
     * markup stays useful (point it at your feed).
     *
     * @param array<string,string>|string $atts
     */
    public static function shortcode($atts = []): string
    {
        $a = shortcode_atts([
            'label'    => __('Subscribe to notifications', 'barepush'),
            'class'    => 'barepush-button',
            'fallback' => get_feed_link(),
        ], (array) $atts, 'barepush_button');

        return self::button((string) $a['label'], (string) $a['class'], (string) $a['fallback']);
    }

    /** Template helper: echo Barepush\Front::button() anywhere in a theme. */
    public static function button(string $label = '', string $class = 'barepush-button', string $fallback = ''): string
    {
        if (! VAPID::has_keys()) {
            return '';
        }
        $label    = '' !== $label ? $label : __('Subscribe to notifications', 'barepush');
        $fallback = '' !== $fallback ? $fallback : (string) get_feed_link();

        return sprintf(
            '<a class="%s" href="%s" data-barepush rel="nofollow">%s</a>',
            esc_attr($class),
            esc_url($fallback),
            esc_html($label)
        );
    }
}
