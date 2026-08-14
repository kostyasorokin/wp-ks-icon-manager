<?php
/**
 * Plugin Name: KS Icon Manager
 * Plugin URI:  https://github.com/kostyasorokin/wp-ks-icon-manager
 * Description: One icon source for a whole site. Downloads Heroicons and Bootstrap Icons into uploads, accepts sanitised SVG of your own, and renders any of them inline through a static API, a block and a picker other code can reuse.
 * Version:     1.0.0
 * Author:      Konstantin Sorokin
 * Author URI:  https://konstantinsorokin.com
 * License:     GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: ks-icon-manager
 * Domain Path: /languages/
 * Requires at least: 6.7
 * Requires PHP: 8.5
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

const KS_ICON_MANAGER_VERSION = '1.0.0';

define( 'KS_ICON_MANAGER_FILE', __FILE__ );
define( 'KS_ICON_MANAGER_PATH', plugin_dir_path( __FILE__ ) );
define( 'KS_ICON_MANAGER_URL', plugin_dir_url( __FILE__ ) );

/**
 * Show an admin notice instead of loading.
 *
 * A callable, not a string: __() before `init` warns since WP 6.7.
 *
 * @param callable(): string $problem Sentence completing "KS Icon Manager …".
 */
function ksIconManagerHalt( callable $problem ): void {
    add_action(
        'admin_notices',
        static function () use ( $problem ) {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }

            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
                esc_html__( 'KS Icon Manager', 'ks-icon-manager' ),
                esc_html( call_user_func( $problem ) )
            );
        }
    );
}

$ksIconManagerAutoload = __DIR__ . '/vendor/autoload.php';

if ( is_readable( $ksIconManagerAutoload ) ) {
    require_once $ksIconManagerAutoload;
}

// Another plugin's vendor/ may have won the ClassLoader race.
if ( ! class_exists( 'KonstantinSorokin\IconManager\Plugin' ) ) {
    ksIconManagerHalt(
        static function () {
            return __( 'could not load its classes. Run "composer install" in the plugin directory, or reinstall the plugin.', 'ks-icon-manager' );
        }
    );

    return;
}

KonstantinSorokin\IconManager\Plugin::boot();

register_activation_hook( __FILE__, array( 'KonstantinSorokin\IconManager\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'KonstantinSorokin\IconManager\Plugin', 'deactivate' ) );
