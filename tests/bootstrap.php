<?php
/**
 * Test bootstrap: no WordPress and no database, so the core functions used are stubbed below.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

// Never over HTTP: this file defines ABSPATH rather than checking it.
'cli' === PHP_SAPI || exit;

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/** Not autoload-dev: vendor/ is committed and ships, so test classes stay out of it. */
spl_autoload_register(
    static function ( string $className ): void {
        $prefix = 'KonstantinSorokin\\IconManager\\Tests\\';

        if ( ! str_starts_with( $className, $prefix ) ) {
            return;
        }

        $file = __DIR__ . '/' . str_replace( '\\', '/', substr( $className, strlen( $prefix ) ) ) . '.php';

        if ( is_readable( $file ) ) {
            require_once $file;
        }
    }
);

defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );

defined( 'KS_ICON_MANAGER_FILE' ) || define( 'KS_ICON_MANAGER_FILE', dirname( __DIR__ ) . '/ks-icon-manager.php' );
defined( 'KS_ICON_MANAGER_PATH' ) || define( 'KS_ICON_MANAGER_PATH', dirname( __DIR__ ) . '/' );
defined( 'KS_ICON_MANAGER_URL' ) || define( 'KS_ICON_MANAGER_URL', 'https://example.com/wp-content/plugins/ks-icon-manager/' );
defined( 'KS_ICON_MANAGER_VERSION' ) || define( 'KS_ICON_MANAGER_VERSION', '1.0.0' );

if ( ! function_exists( '__' ) ) {
    function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
        return $text;
    }
}

if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( string $text ): string { // phpcs:ignore
        return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( string $text ): string { // phpcs:ignore
        return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( mixed $data, int $options = 0, int $depth = 512 ): string|false { // phpcs:ignore
        return json_encode( $data, $options, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }
}

if ( ! function_exists( 'wp_basename' ) ) {
    /** WordPress's own body: it treats a backslash as a separator, which an uploaded name needs. */
    function wp_basename( string $path, string $suffix = '' ): string { // phpcs:ignore
        return urldecode( basename( str_replace( [ '%2F', '%5C' ], '/', urlencode( $path ) ), $suffix ) );
    }
}

if ( ! function_exists( 'remove_accents' ) ) {
    /** Pass-through: no test feeds an accent. */
    function remove_accents( string $text ): string { // phpcs:ignore
        return $text;
    }
}

if ( ! function_exists( 'trailingslashit' ) ) {
    function trailingslashit( string $value ): string { // phpcs:ignore
        return untrailingslashit( $value ) . '/';
    }
}

if ( ! function_exists( 'untrailingslashit' ) ) {
    function untrailingslashit( string $value ): string { // phpcs:ignore
        return rtrim( $value, '/\\' );
    }
}

if ( ! function_exists( 'sanitize_html_class' ) ) {
    /** WordPress's own rule: percent-escapes go first. */
    function sanitize_html_class( string $class ): string { // phpcs:ignore
        return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) preg_replace( '/%[a-fA-F0-9][a-fA-F0-9]/', '', $class ) );
    }
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
    /** True for a directory that already exists, as WordPress's does — TarGz caches the answer. */
    function wp_mkdir_p( string $target ): bool { // phpcs:ignore
        // phpcs:ignore WordPress.WP.AlternativeFunctions
        return is_dir( $target ) || mkdir( $target, 0777, true );
    }
}

if ( ! function_exists( 'wp_delete_file' ) ) {
    function wp_delete_file( string $file ): void { // phpcs:ignore
        if ( is_file( $file ) ) {
            unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
    }
}

if ( ! function_exists( 'wp_upload_dir' ) ) {
    /**
     * Nothing is written here: tests needing a real directory redirect Paths::root()
     * through its own filter instead.
     *
     * @return array<string, string>
     */
    function wp_upload_dir(): array { // phpcs:ignore
        return [
            'basedir' => sys_get_temp_dir() . '/ksIconManagerTestUploads',
            'baseurl' => 'https://example.com/wp-content/uploads',
        ];
    }
}

/** @var array<string, list<string>> $GLOBALS['ksIconManagerTestStyles'] Registered and enqueued handles. */
$GLOBALS['ksIconManagerTestStyles'] = [];

if ( ! function_exists( 'wp_register_style' ) ) {
    /**
     * @param list<string> $deps
     */
    function wp_register_style( string $handle, string $src, array $deps = [], string|bool|null $version = false, string $media = 'all' ): bool { // phpcs:ignore
        $GLOBALS['ksIconManagerTestStyles'][ $handle ][] = 'registered';

        return true;
    }
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
    function wp_enqueue_style( string $handle ): void { // phpcs:ignore
        $GLOBALS['ksIconManagerTestStyles'][ $handle ][] = 'enqueued';
    }
}

if ( ! function_exists( 'wp_style_is' ) ) {
    function wp_style_is( string $handle, string $status = 'enqueued' ): bool { // phpcs:ignore
        return in_array( $status, $GLOBALS['ksIconManagerTestStyles'][ $handle ] ?? [], true );
    }
}

/** @var array<string, mixed> $GLOBALS['ksIconManagerTestCache'] Keyed group-first, as wp_cache_* namespaces its keys. */
$GLOBALS['ksIconManagerTestCache'] = [];

if ( ! function_exists( 'wp_cache_get' ) ) {
    /** False for a miss, as WordPress does: Index tells a stored array from a miss by type. */
    function wp_cache_get( string $key, string $group = '', bool $force = false, ?bool &$found = null ): mixed { // phpcs:ignore
        $found = array_key_exists( $group . ':' . $key, $GLOBALS['ksIconManagerTestCache'] );

        return $found ? $GLOBALS['ksIconManagerTestCache'][ $group . ':' . $key ] : false;
    }
}

if ( ! function_exists( 'wp_cache_set' ) ) {
    function wp_cache_set( string $key, mixed $data, string $group = '', int $expire = 0 ): bool { // phpcs:ignore
        $GLOBALS['ksIconManagerTestCache'][ $group . ':' . $key ] = $data;

        return true;
    }
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
    function wp_cache_delete( string $key, string $group = '' ): bool { // phpcs:ignore
        unset( $GLOBALS['ksIconManagerTestCache'][ $group . ':' . $key ] );

        return true;
    }
}

/**
 * Stand-in options table, and one listener per filter.
 *
 * @var array<string, mixed>    $GLOBALS['ksIconManagerTestOptions']
 * @var array<string, callable> $GLOBALS['ksIconManagerTestFilters']
 */
$GLOBALS['ksIconManagerTestOptions'] = [];
$GLOBALS['ksIconManagerTestFilters'] = [];

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore
        return $GLOBALS['ksIconManagerTestOptions'][ $option ] ?? $default;
    }
}

if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( string $hookName, mixed $value, mixed ...$args ): mixed { // phpcs:ignore
        $listener = $GLOBALS['ksIconManagerTestFilters'][ $hookName ] ?? null;

        return is_callable( $listener ) ? $listener( $value, ...$args ) : $value;
    }
}
