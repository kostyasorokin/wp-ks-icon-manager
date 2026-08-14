<?php
/**
 * Constants PHPStan cannot see, because the plugin defines them at load time.
 *
 * Values are irrelevant here — only the types matter. Loaded through
 * bootstrapFiles in phpstan.neon.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

define( 'KS_ICON_MANAGER_FILE', __FILE__ );
define( 'KS_ICON_MANAGER_PATH', dirname( __DIR__ ) . '/' );
define( 'KS_ICON_MANAGER_URL', 'https://example.com/wp-content/plugins/ks-icon-manager/' );
define( 'KS_ICON_MANAGER_VERSION', '1.0.0' );
