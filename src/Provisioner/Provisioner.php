<?php
/**
 * Downloading a pinned icon library into uploads.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Provisioner;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Registry\SetSource;
use KonstantinSorokin\IconManager\Storage\Index;
use KonstantinSorokin\IconManager\Storage\Paths;
use WP_Upgrader;

defined( 'ABSPATH' ) || exit;

/**
 * One archive per call: download, verify, unpack, index, record. The manager screen
 * fires one request per library, so a request killed by the host costs one download
 * rather than the lot. Never called on activation — activation must not hit the network.
 *
 * One archive may fill several sets, and then one call installs all of them; remove()
 * stays per set.
 *
 * Sets come from Source::all() and SetRegistry: a new library is a Source plus a
 * SetDefinition, with no edit here.
 */
final class Provisioner {

    /** Also the nonce action, which the manager screen mints from this constant. */
    public const string ACTION = 'ksIconManagerInstall';
    /** Its own nonce action, not ACTION's: a token minted to start a download must not delete a set. */
    public const string ACTION_REMOVE = 'ksIconManagerRemove';
    /** What is on disk, per slug: version, installedAt, files. Name collides with the `ksIconManagerSets` filter in another namespace. */
    public const string OPTION = 'ksIconManagerSets';
    /** Below this, the PHP time limit is worth naming when a download fails. */
    private const int COMFORTABLE_SECONDS = 60;
    /** WP_Upgrader appends '.lock', so the option is `ksIconManagerInstall.lock`. */
    private const string LOCK = self::ACTION;
    /** Longer than the largest archive takes on a slow line, short enough that a killed request does not wedge the button. */
    private const int LOCK_SECONDS = 900;
    /** @return array{ok: bool, message: string, files: int} */
    public static function install( string $slug ): array {
        $source = Source::all()[ $slug ] ?? null;
        $title  = self::title( $slug );

        if ( null === $source ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( '%s is not a downloadable icon set.', 'ks-icon-manager' ),
                    $title
                )
            );
        }

        // Before the download: no point fetching megabytes with nowhere to put them.
        if ( ! Paths::isWritable() ) {
            return self::result(
                false,
                __( 'The uploads directory cannot be written to, so there is nowhere to unpack the icons.', 'ks-icon-manager' )
            );
        }

        // One install at a time, whatever the set: two runs re-extract the same directory
        // while the other reads it, and remember() is read-modify-write over one option row.
        if ( ! self::lock() ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( '%s was not installed: another icon set is being installed right now. Wait for that to finish, then try again.', 'ks-icon-manager' ),
                    $title
                )
            );
        }

        try {
            return self::provision( $source, $title );
        } finally {
            self::unlock();
        }
    }

    /**
     * Runs with install()'s lock held.
     *
     * @return array{ok: bool, message: string, files: int}
     */
    private static function provision( Source $source, string $title ): array {
        // Best effort, not a gate: ensure() goes through WP_Filesystem, which asks some
        // hosts for FTP credentials nothing here can answer. TarGz makes its own directories.
        Paths::ensure();

        if ( ! function_exists( 'download_url' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // WordPress's own, so the site's proxy, timeout and certificate settings apply.
        $temp = download_url( $source->url );

        if ( is_wp_error( $temp ) ) {
            return self::result(
                false,
                sprintf(
                    /* translators: 1: icon set name, 2: error reported by WordPress. */
                    __( '%1$s could not be downloaded: %2$s', 'ks-icon-manager' ),
                    $title,
                    $temp->get_error_message()
                ) . self::timeLimitNote()
            );
        }

        try {
            $verified = Verifier::check( $source, $temp );

            if ( ! $verified->ok ) {
                return self::result( false, (string) $verified->error );
            }

            $files    = 0;
            $messages = [];

            // One download, then a pass over the stream per destination set: routing
            // entries to several roots would put the storage layout inside the tar reader.
            foreach ( $source->sets() as $slug ) {
                $result = self::unpack( $source, $slug, $temp );

                $files     += $result['files'];
                $messages[] = $result['message'];

                // Each set has its own directory, manifest and record: what landed before
                // the failure stays installed.
                if ( ! $result['ok'] ) {
                    return self::result( false, implode( ' ', $messages ), $files );
                }
            }

            return self::result( true, implode( ' ', $messages ), $files );
        } finally {
            // download_url() leaves the file in the system temp directory otherwise.
            wp_delete_file( $temp );
        }
    }

    /**
     * One destination set, called once per set the source fills against the same file.
     *
     * @param string $archive The verified tarball, still in the system temp directory.
     * @return array{ok: bool, message: string, files: int}
     */
    private static function unpack( Source $source, string $slug, string $archive ): array {
        $title = self::title( $slug );
        $root  = Paths::set( $slug );

        // Only once the archive is verified: a login page must not cost a working set. Wiped
        // per set, not per source (one archive fills two), so names dropped upstream go too.
        // Unconditional: the button for an installed set says Update and posts the same
        // version, and skipping the wipe there is what leaves stale files behind.
        self::deleteTree( $root );

        // deleteTree refuses to descend a symlinked set root but leaves the link itself, and
        // TarGz's is_link guard only covers the leaf — so a link here would let the extract
        // write through it, outside uploads. Unlinked before the extract makes a real dir.
        if ( is_link( untrailingslashit( $root ) ) ) {
            wp_delete_file( untrailingslashit( $root ) );
        }

        $map      = self::map( $source, $slug );
        $unpacked = TarGz::extract( $archive, $map, $root, self::namer( ... ) );

        // TarGz makes its directories with a bare wp_mkdir_p(), and the wipe took any guard.
        self::guard( $root, $map );

        $trouble = [] === $unpacked['errors'] ? '' : ' ' . implode( ' ', $unpacked['errors'] );

        if ( 0 === $unpacked['files'] ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( 'The %s archive unpacked to nothing at all.', 'ks-icon-manager' ),
                    $title
                ) . $trouble
            );
        }

        // Recorded before the index, so a failure below still records what is on disk.
        self::remember( $slug, $source->version, $unpacked['files'] );

        $manifest = Index::rebuild( $slug );

        if ( null === $manifest ) {
            return self::result(
                false,
                sprintf(
                    /* translators: 1: number of files unpacked, 2: icon set name. */
                    __( '%1$d files of %2$s were unpacked, but the search index could not be written. The icons render; the manager and the pickers will not find them.', 'ks-icon-manager' ),
                    $unpacked['files'],
                    $title
                ) . $trouble,
                $unpacked['files']
            );
        }

        // The manifest, not the extract count: that one also counts the licence file, so an
        // archive whose layout moved would unpack LICENSE alone and report a set installed.
        $icons = count( $manifest['icons'] );

        if ( 0 === $icons ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( 'The %s archive held no icons where this version expects them. The set was not installed.', 'ks-icon-manager' ),
                    $title
                ) . $trouble
            );
        }

        // Rewritten now that the real number is known; the first write covered the index
        // failing above, where only the file count exists.
        self::remember( $slug, $source->version, $icons );

        return self::result(
            true,
            sprintf(
                /* translators: 1: icon set name, 2: version number, 3: number of icons unpacked. */
                _n( '%1$s %2$s installed: %3$d icon.', '%1$s %2$s installed: %3$d icons.', $icons, 'ks-icon-manager' ),
                $title,
                $source->version,
                $icons
            ) . $trouble,
            $icons
        );
    }

    /**
     * The extract map for one destination set: TarGz writes into the single root it is
     * handed and knows nothing about sets. The licence rides along in the same pass —
     * fetching it separately would decompress the archive again.
     *
     * @return list<array{prefix: string, target: string}>
     */
    private static function map( Source $source, string $slug ): array {
        $map = [];

        foreach ( $source->extract as $entry ) {
            if ( $entry['set'] === $slug ) {
                $map[] = [
                    'prefix' => $entry['prefix'],
                    'target' => $entry['target'],
                ];
            }
        }

        $map[] = [
            'prefix' => $source->licencePath,
            'target' => '',
        ];

        return $map;
    }

    /**
     * What the manager screen shows per downloadable set.
     *
     * @return array<string, array{installed: bool, version: ?string, files: int, updatedAt: ?int}>
     */
    public static function status(): array {
        $status = [];

        foreach ( array_keys( Source::all() ) as $slug ) {
            $record = self::record( $slug );
            $files  = self::count( $slug, (int) ( $record['files'] ?? 0 ) );

            $status[ $slug ] = [
                // The manifest, not the option: files deleted under WordPress read as absent.
                'installed' => $files > 0 && null !== Index::read( $slug ),
                'version'   => isset( $record['version'] ) ? (string) $record['version'] : null,
                'files'     => $files,
                'updatedAt' => isset( $record['installedAt'] ) ? (int) $record['installedAt'] : null,
            ];
        }

        return $status;
    }

    /**
     * Library sets only: `custom` and `logo` hold the site's own uploads, which Remove must
     * not wipe. One set at a time even where two came out of one archive.
     *
     * @return array{ok: bool, message: string, files: int}
     */
    public static function remove( string $slug ): array {
        $set = SetRegistry::get( $slug );

        if ( null === $set || SetSource::Library !== $set->source ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( '%s is not a downloaded set; nothing was removed.', 'ks-icon-manager' ),
                    null === $set ? $slug : $set->title
                )
            );
        }

        // The same lock install() takes: both write the same directory, and forget() and
        // remember() are read-modify-write over one option row.
        if ( ! self::lock() ) {
            return self::result(
                false,
                sprintf(
                    /* translators: %s: icon set name. */
                    __( '%s was not removed: another icon set is being installed or removed right now. Wait for that to finish, then try again.', 'ks-icon-manager' ),
                    $set->title
                )
            );
        }

        try {
            // From the manifest, not deleteTree()'s count: that would include the guards.
            $icons = count( Index::read( $slug )['icons'] ?? [] );

            self::deleteTree( Paths::set( $slug ) );

            // invalidate() drops the cached manifest; the file has to go separately.
            wp_delete_file( Paths::index( $slug ) );
            Index::invalidate( $slug );
            self::forget( $slug );
        } finally {
            self::unlock();
        }

        return self::result(
            true,
            sprintf(
                /* translators: 1: icon set name, 2: number of icons removed. */
                _n( '%1$s removed: %2$d icon deleted.', '%1$s removed: %2$d icons deleted.', $icons, 'ks-icon-manager' ),
                $set->title,
                $icons
            ),
            $icons
        );
    }

    #[Hook( 'wp_ajax_' . self::ACTION )]
    public function ajaxInstall(): void {
        self::respond( self::ACTION, __( 'You are not allowed to install icon sets.', 'ks-icon-manager' ), self::install( ... ) );
    }

    #[Hook( 'wp_ajax_' . self::ACTION_REMOVE )]
    public function ajaxRemove(): void {
        self::respond( self::ACTION_REMOVE, __( 'You are not allowed to remove icon sets.', 'ks-icon-manager' ), self::remove( ... ) );
    }

    /**
     * Shared body of both ajax handlers, answering in install()'s shape so the screen treats
     * both replies alike.
     *
     * @param callable(string): array{ok: bool, message: string, files: int} $op
     */
    private static function respond( string $nonceAction, string $denied, callable $op ): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this line is the check; the read only picks which field carries the nonce.
        check_ajax_referer( $nonceAction, isset( $_REQUEST['nonce'] ) ? 'nonce' : false );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( self::result( false, $denied ), 403 );
        }

        // is_string first: ?set[]=x arrives as an array, and sanitize_key() would fatal on it.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_ajax_referer above.
        $requested = isset( $_REQUEST['set'] ) && is_string( $_REQUEST['set'] ) ? sanitize_key( wp_unslash( $_REQUEST['set'] ) ) : '';
        $result    = $op( $requested );

        if ( $result['ok'] ) {
            wp_send_json_success( $result );
        }

        wp_send_json_error( $result );
    }

    /**
     * The basename to write for one archive entry, or null to leave it in the archive.
     * The pattern is IconId's: a name the id parser refuses could never be rendered.
     * Both licence spellings land as LICENSE.txt, so every set root reads the same.
     */
    private static function namer( string $entry ): ?string {
        $base = basename( $entry );

        if ( 'LICENSE' === $base || 'LICENSE.txt' === $base ) {
            return 'LICENSE.txt';
        }

        if ( ! str_ends_with( $base, '.svg' ) ) {
            return null;
        }

        $name = substr( $base, 0, -4 );

        // \z, not $: $ matches before a final newline, so `home\n.svg` would pass.
        return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $name ) ? $name . '.svg' : null;
    }

    /**
     * Wipe a directory. Direct, like the writes in TarGz: an FTP-backed WP_Filesystem cannot
     * remove what the PHP user created. Symlinks are unlinked, never descended into.
     */
    private static function deleteTree( string $directory ): void {
        $directory = trailingslashit( $directory );
        $real      = realpath( untrailingslashit( $directory ) );
        $root      = realpath( untrailingslashit( Paths::root() ) );

        // Resolved, not compared as strings: is_dir() follows a link, so a set directory
        // replaced by one would send the recursion wherever it points while the untouched
        // string still read as being under the root.
        if ( false === $real || false === $root
            || ! str_starts_with( trailingslashit( $real ), trailingslashit( $root ) )
            || is_link( untrailingslashit( $directory ) )
            || ! is_dir( $directory ) ) {
            return;
        }

        $entries = scandir( $directory );

        foreach ( is_array( $entries ) ? $entries : [] as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }

            $path = $directory . $entry;

            if ( is_dir( $path ) && ! is_link( $path ) ) {
                self::deleteTree( $path );
                continue;
            }

            wp_delete_file( $path );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- direct filesystem by design; a directory the host will not drop is not worth an error once its contents are gone.
        @rmdir( $directory );
    }

    /**
     * The silence guard, over the set root and every directory the extract map addresses —
     * the same file Paths::ensure() drops into everything it makes.
     *
     * @param list<array{prefix: string, target: string}> $map
     */
    private static function guard( string $root, array $map ): void {
        $root        = trailingslashit( $root );
        $directories = [ $root ];

        foreach ( $map as $entry ) {
            if ( '' !== $entry['target'] ) {
                $directories[] = $root . trailingslashit( $entry['target'] );
            }
        }

        foreach ( array_unique( $directories ) as $directory ) {
            $guard = $directory . 'index.php';

            if ( is_dir( $directory ) && ! file_exists( $guard ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- direct filesystem by design, like the unpacking itself.
                file_put_contents( $guard, Paths::GUARD );
            }
        }
    }

    /**
     * Site-wide mutex, public because the archive restore writes the same directories.
     *
     * WP_Upgrader's, not add_option(): add_option() reads before it writes
     * and its INSERT carries ON DUPLICATE KEY UPDATE, so two clicks a millisecond apart both
     * come back true. The timeout releases a lock whose request died before its finally ran.
     */
    public static function lock(): bool {
        if ( ! class_exists( WP_Upgrader::class ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        return WP_Upgrader::create_lock( self::LOCK, self::LOCK_SECONDS );
    }

    public static function unlock(): void {
        WP_Upgrader::release_lock( self::LOCK );
    }

    /**
     * The manifest is the live count; the recorded one answers for a set with no index yet.
     * Not Index::search(): status() runs on every admin page through the notice, and search()
     * allocates and sorts a row per variant to answer a number. One file per variant.
     */
    private static function count( string $slug, int $recorded ): int {
        $manifest = Index::read( $slug );
        $total    = 0;

        foreach ( $manifest['icons'] ?? [] as $variants ) {
            $total += max( 1, count( $variants ) );
        }

        return $total > 0 ? $total : $recorded;
    }

    /** The slug itself for a set the registry does not know: a filter may have taken it away. */
    private static function title( string $slug ): string {
        $set = SetRegistry::get( $slug );

        return null === $set ? $slug : $set->title;
    }

    /** @return array<string, mixed> */
    private static function record( string $slug ): array {
        $stored = get_option( self::OPTION, [] );
        $record = is_array( $stored ) ? ( $stored[ $slug ] ?? null ) : null;

        return is_array( $record ) ? $record : [];
    }

    private static function remember( string $slug, string $version, int $files ): void {
        $stored = get_option( self::OPTION, [] );
        $stored = is_array( $stored ) ? $stored : [];

        $stored[ $slug ] = [
            'version'     => $version,
            'installedAt' => time(),
            'files'       => $files,
        ];

        // Not autoloaded: only the manager screen asks.
        update_option( self::OPTION, $stored, false );
    }

    private static function forget( string $slug ): void {
        $stored = get_option( self::OPTION, [] );

        if ( ! is_array( $stored ) || ! isset( $stored[ $slug ] ) ) {
            return;
        }

        unset( $stored[ $slug ] );
        update_option( self::OPTION, $stored, false );
    }

    /** Reported rather than fought: set_time_limit() is disabled on exactly the hosts where the limit bites. */
    private static function timeLimitNote(): string {
        $limit = (int) ini_get( 'max_execution_time' );

        if ( $limit <= 0 || $limit >= self::COMFORTABLE_SECONDS ) {
            return '';
        }

        return ' ' . sprintf(
            /* translators: %d: the server's PHP max_execution_time, in seconds. */
            __( 'This server stops a request after %d seconds, which may be too short for the download.', 'ks-icon-manager' ),
            $limit
        );
    }

    /** @return array{ok: bool, message: string, files: int} */
    private static function result( bool $ok, string $message, int $files = 0 ): array {
        return [
            'ok'      => $ok,
            'message' => $message,
            'files'   => $files,
        ];
    }
}
