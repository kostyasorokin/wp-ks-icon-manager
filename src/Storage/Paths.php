<?php
/**
 * Where icons live on disk. Every other class asks here rather than joining its own.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Storage;

use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use WP_Filesystem_Base;

defined( 'ABSPATH' ) || exit;

final class Paths {

    /** Leading dot: the manifests sit beside the sets without reading as one. */
    private const string INDEX_DIR = '.index';
    /** Public: the provisioner guards its own directories and must not carry a second copy of the string. */
    public const string GUARD = "<?php\n// Silence is golden.\n";
    /** Remembered for the request: every WP_Filesystem() call builds a new object, and ensure() runs on every write path. */
    private static ?bool $connected = null;

    /** uploads/icons/, trailing slash included. */
    public static function root(): string {
        $uploads = wp_upload_dir();
        $default = trailingslashit( $uploads['basedir'] ) . 'icons/';
        $root    = apply_filters( 'ksIconManagerRoot', $default );

        return trailingslashit( is_string( $root ) && '' !== $root ? $root : $default );
    }

    /** Tracks root() only while `ksIconManagerRoot` is unfiltered: a site that moves the directory must serve it from this address. */
    public static function url(): string {
        $uploads = wp_upload_dir();

        return trailingslashit( $uploads['baseurl'] ) . 'icons/';
    }

    public static function set( string $slug ): string {
        return self::root() . $slug . '/';
    }

    /**
     * '<root><set>/<variant>/<name>.svg', the variant dropped for a set that has none. Joined
     * unchecked: IconId's segment pattern admits neither a dot nor a slash, so no stored id
     * can climb out of its set directory.
     */
    public static function file( IconId $id, SetDefinition $set ): string {
        $variant = $set->hasVariants() ? $set->resolveVariant( $id->variant ) : null;

        return self::set( $set->slug ) . ( null === $variant ? '' : $variant . '/' ) . $id->name . '.svg';
    }

    public static function indexDir(): string {
        return self::root() . self::INDEX_DIR . '/';
    }

    public static function index( string $slug ): string {
        return self::indexDir() . $slug . '.json';
    }

    /**
     * Create the directories the plugin writes to. False rather than a throw: this runs on
     * activation, where a fatal leaves a plugin that cannot be activated at all.
     */
    public static function ensure(): bool {
        $filesystem = self::filesystem();

        if ( ! $filesystem instanceof WP_Filesystem_Base ) {
            return false;
        }

        $required = [ self::root(), self::indexDir() ];
        $library  = [];

        // Library directories belong to the provisioner, which writes its own guard; this
        // puts one back on a set installed before the guard existed.
        foreach ( SetRegistry::all() as $set ) {
            if ( $set->isWritable() ) {
                $required[] = self::set( $set->slug );

                continue;
            }

            $library[] = self::set( $set->slug );

            foreach ( $set->variants as $variant ) {
                $library[] = self::set( $set->slug ) . $variant . '/';
            }
        }

        // mkdir() does not recurse, hence the root first.
        foreach ( $required as $directory ) {
            if ( ! $filesystem->is_dir( $directory ) && ! $filesystem->mkdir( $directory ) ) {
                return false;
            }

            self::guard( $filesystem, $directory );
        }

        foreach ( $library as $directory ) {
            if ( $filesystem->is_dir( $directory ) ) {
                self::guard( $filesystem, $directory );
            }
        }

        return true;
    }

    /** Asked before offering an upload or a download, so the failure is named rather than discovered halfway. */
    public static function isWritable(): bool {
        $root = untrailingslashit( self::root() );

        // Before the first run the directory does not exist, so the question is whether
        // uploads/ would let it be created.
        return wp_is_writable( is_dir( $root ) ? $root : dirname( $root ) );
    }

    /** Best effort: a directory that exists but rejects the guard is still usable. */
    private static function guard( WP_Filesystem_Base $filesystem, string $directory ): void {
        $guard = $directory . 'index.php';

        if ( ! $filesystem->exists( $guard ) ) {
            $filesystem->put_contents( $guard, self::GUARD );
        }
    }

    /**
     * The global, initialised on first use; null when WordPress wants FTP credentials.
     *
     * The boolean decides, not the type of the global: wp-admin/includes/file.php assigns
     * $wp_filesystem before it connects, so on a host answering 'ftpext' with no credentials
     * the global is a WP_Filesystem_Base whose first call is a TypeError out of ftp_pwd()
     * rather than a false — a fatal that would land in activate().
     *
     * One cache for the plugin, not one per class: WP_Filesystem() builds a fresh object and
     * connects again on every call.
     */
    public static function filesystem(): ?WP_Filesystem_Base {
        global $wp_filesystem;

        if ( null === self::$connected ) {
            if ( ! function_exists( 'WP_Filesystem' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            self::$connected = true === WP_Filesystem();
        }

        return self::$connected && $wp_filesystem instanceof WP_Filesystem_Base ? $wp_filesystem : null;
    }
}
