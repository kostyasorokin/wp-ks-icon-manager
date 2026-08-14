<?php
/**
 * Where a set's files come from, and therefore who may write them.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Registry;

defined( 'ABSPATH' ) || exit;

enum SetSource {

    /** Rewritten wholesale on provisioning, so the upload handler must refuse these directories. */
    case Library;

    /** The site's own drawings. */
    case Custom;
}
