<?php
/**
 * Settings screen, under Settings > Barepush.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class Admin
{
    public const CAP  = 'manage_options';
    public const PAGE = 'barepush';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_barepush_keys', [self::class, 'handle_keys']);
        add_action('admin_post_barepush_settings', [self::class, 'handle_settings']);
        add_action('admin_post_barepush_test', [self::class, 'handle_test']);
    }

    public static function menu(): void
    {
        add_options_page(
            __('Barepush', 'barepush'),
            __('Barepush', 'barepush'),
            self::CAP,
            self::PAGE,
            [self::class, 'render']
        );
    }

    private static function redirect(string $notice): void
    {
        wp_safe_redirect(add_query_arg('barepush_notice', $notice, admin_url('options-general.php?page=' . self::PAGE)));
        exit;
    }

    private static function require_cap(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to do this.', 'barepush'));
        }
    }

    public static function handle_keys(): void
    {
        self::require_cap();
        check_admin_referer('barepush_keys');

        self::redirect(VAPID::generate() ? 'keys_ok' : 'keys_err');
    }

    public static function handle_settings(): void
    {
        self::require_cap();
        check_admin_referer('barepush_settings');

        // WordPress adds slashes to $_POST, so unslash before sanitizing.
        $email = sanitize_email((string) wp_unslash($_POST['barepush_email'] ?? ''));
        if (is_email($email)) {
            update_option(VAPID::OPTION_EMAIL, $email);
        }

        $views = min(20, absint(wp_unslash($_POST['barepush_prompt_views'] ?? 2)));
        update_option(Front::OPTION_PROMPT, $views);

        self::redirect('saved');
    }

    public static function handle_test(): void
    {
        self::require_cap();
        check_admin_referer('barepush_test');

        self::redirect('test_' . Notifier::send_all());
    }

    public static function render(): void
    {
        $has    = VAPID::has_keys();
        $count  = Subscriptions::count();
        $secure = is_ssl() || in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
        // Read-only: names which confirmation message to show. Nothing acts on it.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice = isset($_GET['barepush_notice']) ? sanitize_key((string) wp_unslash($_GET['barepush_notice'])) : '';
        $action = static fn (string $a, string $n): string => wp_nonce_url(admin_url('admin-post.php?action=' . $a), $n);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Barepush', 'barepush'); ?></h1>
            <p class="description" style="max-width:760px;">
                <?php esc_html_e('Self-hosted Web Push. Notifications are sent without a payload: the browser fetches what to display from this site, so nothing has to be encrypted and no third-party service is involved.', 'barepush'); ?>
            </p>

            <?php if ($notice) : ?>
                <div class="notice notice-info is-dismissible"><p><?php
                    echo esc_html(match (true) {
                        'keys_ok' === $notice            => __('VAPID keys generated.', 'barepush'),
                        'keys_err' === $notice           => __('Failed: this server has no OpenSSL elliptic-curve support.', 'barepush'),
                        'saved' === $notice              => __('Settings saved.', 'barepush'),
                        str_starts_with($notice, 'test_') => sprintf(
                            /* translators: %d: number of subscribers the test reached. */
                            __('Test notification accepted for %d subscriber(s).', 'barepush'),
                            (int) substr($notice, 5)
                        ),
                        default                          => '',
                    });
                ?></p></div>
            <?php endif; ?>

            <?php if (! $secure) : ?>
                <div class="notice notice-warning"><p><?php esc_html_e('This site is not served over HTTPS. Browsers only allow Web Push on HTTPS (or localhost).', 'barepush'); ?></p></div>
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('VAPID keys', 'barepush'); ?></th>
                    <td>
                        <?php if ($has) : ?>
                            <p><strong style="color:#1e7a4f;">&#10003; <?php esc_html_e('Generated', 'barepush'); ?></strong></p>
                            <p class="description" style="word-break:break-all;"><code><?php echo esc_html(VAPID::public_key()); ?></code></p>
                        <?php else : ?>
                            <p><strong style="color:#b32d2e;">&#10007; <?php esc_html_e('No keys yet', 'barepush'); ?></strong></p>
                        <?php endif; ?>
                        <p>
                            <a class="button" href="<?php echo esc_url($action('barepush_keys', 'barepush_keys')); ?>"
                               onclick="return <?php echo $has ? "confirm('" . esc_js(__('Regenerating the keys invalidates every existing subscription. Continue?', 'barepush')) . "')" : 'true'; ?>;">
                                <?php echo $has ? esc_html__('Regenerate keys', 'barepush') : esc_html__('Generate keys', 'barepush'); ?>
                            </a>
                        </p>
                        <p class="description"><?php esc_html_e('The private key never leaves your database and is never loaded on front-end requests.', 'barepush'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Subscribers', 'barepush'); ?></th>
                    <td><strong style="font-size:20px;"><?php echo (int) $count; ?></strong></td>
                </tr>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="barepush_settings">
                <?php wp_nonce_field('barepush_settings'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="barepush_email"><?php esc_html_e('Contact email', 'barepush'); ?></label></th>
                        <td>
                            <input type="email" id="barepush_email" name="barepush_email" class="regular-text"
                                   value="<?php echo esc_attr(VAPID::contact_email()); ?>">
                            <p class="description"><?php esc_html_e('Required by the VAPID spec. Push services use it to reach you if your sending misbehaves. It is included in the signature, never shown publicly.', 'barepush'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="barepush_prompt_views"><?php esc_html_e('Automatic prompt', 'barepush'); ?></label></th>
                        <td>
                            <input type="number" id="barepush_prompt_views" name="barepush_prompt_views" min="0" max="20" step="1"
                                   value="<?php echo (int) get_option(Front::OPTION_PROMPT, 2); ?>" class="small-text">
                            <p class="description"><?php esc_html_e('Show the opt-in bar after this many page views in a session. Set to 0 to never show it and rely on your own button instead.', 'barepush'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <h2><?php esc_html_e('Test', 'barepush'); ?></h2>
            <p class="description"><?php esc_html_e('Pushes the current payload (your latest post) to every subscriber.', 'barepush'); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url($action('barepush_test', 'barepush_test')); ?>"
                   onclick="return confirm('<?php echo esc_js(__('Send a test notification to all subscribers?', 'barepush')); ?>');"
                   <?php echo $has && $count ? '' : 'aria-disabled="true" style="pointer-events:none;opacity:.5;"'; ?>>
                    <?php esc_html_e('Send a test', 'barepush'); ?>
                </a>
            </p>

            <h2><?php esc_html_e('Adding the button', 'barepush'); ?></h2>
            <p><?php esc_html_e('Use the shortcode:', 'barepush'); ?> <code>[barepush_button label="Subscribe"]</code></p>
            <p><?php esc_html_e('Or, in a template:', 'barepush'); ?> <code>echo Barepush\Front::button();</code></p>
            <p><?php esc_html_e('Or add the attribute to any element of your own:', 'barepush'); ?> <code>&lt;button data-barepush&gt;…&lt;/button&gt;</code></p>
        </div>
        <?php
    }
}
