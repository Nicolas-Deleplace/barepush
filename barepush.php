<?php
/**
 * Plugin Name:       Barepush
 * Plugin URI:        https://github.com/nicolasdeleplace/barepush
 * Description:       Self-hosted Web Push notifications for WordPress. No SaaS, no SDK, no third-party dependency. Your keys, your database, your subscribers.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Nicolas Deleplace
 * Author URI:        https://cutscene.fr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       barepush
 * Domain Path:       /languages
 *
 * @package Barepush
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('BAREPUSH_VERSION', '1.0.0');
define('BAREPUSH_DB_VERSION', '1.0.0');
define('BAREPUSH_FILE', __FILE__);
define('BAREPUSH_DIR', plugin_dir_path(__FILE__));
define('BAREPUSH_URL', plugin_dir_url(__FILE__));

/**
 * PSR-4 autoloader: Barepush\Foo\Bar -> src/Foo/Bar.php
 *
 * Hand-rolled on purpose. The plugin ships no vendor directory and needs no build step.
 */
spl_autoload_register(static function (string $class): void {
    if (0 !== strncmp($class, 'Barepush\\', 9)) {
        return;
    }
    $path = BAREPUSH_DIR . 'src/' . str_replace('\\', '/', substr($class, 9)) . '.php';
    if (is_readable($path)) {
        require_once $path;
    }
});

register_activation_hook(__FILE__, ['Barepush\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['Barepush\\Activator', 'deactivate']);

add_action('plugins_loaded', static function (): void {
    Barepush\Activator::maybe_upgrade();
    Barepush\Plugin::boot();
});
