<?php
/**
 * Service list. Each service declares its own hooks with #[Hook].
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager;

use KonstantinSorokin\IconManager\Admin\ManagerPage;
use KonstantinSorokin\IconManager\Admin\Notices;
use KonstantinSorokin\IconManager\Admin\UploadHandler;
use KonstantinSorokin\IconManager\Block\IconBlock;
use KonstantinSorokin\IconManager\Picker\Picker;
use KonstantinSorokin\IconManager\Provisioner\Provisioner;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Render\Assets;
use KonstantinSorokin\IconManager\Rest\IconsController;
use KonstantinSorokin\IconManager\Rest\SetsController;
use KonstantinSorokin\IconManager\Storage\Paths;
use KonstantinSorokin\IconManager\Support\HookBinder;

defined( 'ABSPATH' ) || exit;

final class Plugin {

    public static function boot(): void {
        array_map(
            HookBinder::bind( ... ),
            [
                new SetRegistry(),
                new Paths(),
                new Provisioner(),
                new ManagerPage(),
                new Notices(),
                new UploadHandler(),
                new IconsController(),
                new SetsController(),
                new Assets(),
                new IconBlock(),
                new Picker(),
            ]
        );
    }

    public static function activate(): void {
        Paths::ensure();
    }

    public static function deactivate(): void { }
}
