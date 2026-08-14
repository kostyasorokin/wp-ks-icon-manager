<?php
/**
 * What editor.js needs loaded before it runs.
 *
 * Hand-written: wp-scripts generates this from a bundle, and there is none here. Without it the
 * editor script registers with no dependencies and the block silently fails.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

return [
    'dependencies' => [
        'wp-api-fetch',
        'wp-block-editor',
        'wp-blocks',
        'wp-components',
        'wp-element',
        'wp-i18n',
        'wp-server-side-render',
    ],

    // Read by register_block_script_handle() during `init`, long after the bootstrap defined it.
    'version'      => KS_ICON_MANAGER_VERSION,
];
