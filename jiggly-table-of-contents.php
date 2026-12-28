<?php
/**
 * Plugin Name: Jiggly Table of Contents
 * Plugin URI: https://jigglysoftware.com/table-of-contents/
 * Description: A table of contents for posts and pages with automatic placement, a block, a shortcode, and multilingual anchor IDs.
 * Version: 1.3.1
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Jiggly Software
 * Author URI: https://jigglysoftware.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: jiggly-table-of-contents
 * Domain Path: /languages
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

define( 'JIGGLY_TOC_FILE', __FILE__ );
define( 'JIGGLY_TOC_VERSION', '1.3.1' );
define( 'JIGGLY_TOC_DIR', plugin_dir_path( __FILE__ ) );
define( 'JIGGLY_TOC_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/settings-schema.php';
// Not shipped in every build.
if ( is_readable( __DIR__ . '/includes/class-jiggly-toc-extras.php' ) ) {
	require_once __DIR__ . '/includes/class-jiggly-toc-extras.php';
}
require_once __DIR__ . '/includes/class-jiggly-toc-multilingual.php';
require_once __DIR__ . '/includes/class-jiggly-toc-parser.php';
require_once __DIR__ . '/includes/class-jiggly-toc-renderer.php';
require_once __DIR__ . '/includes/class-jiggly-toc-frontend.php';
require_once __DIR__ . '/includes/class-jiggly-toc-click-tracking.php';
require_once __DIR__ . '/includes/class-jiggly-toc-shortcode.php';
require_once __DIR__ . '/includes/class-jiggly-toc-sitemap.php';
require_once __DIR__ . '/includes/class-jiggly-toc-block.php';
require_once __DIR__ . '/includes/class-jiggly-toc-widget.php';
require_once __DIR__ . '/includes/class-jiggly-toc-compact-widget.php';
require_once __DIR__ . '/includes/class-jiggly-toc-classic.php';
require_once __DIR__ . '/includes/class-jiggly-toc-metabox.php';
require_once __DIR__ . '/includes/class-jiggly-toc-transfer.php';
require_once __DIR__ . '/includes/class-jiggly-toc-migrate.php';
require_once __DIR__ . '/includes/class-jiggly-toc-migrate-posts.php';
require_once __DIR__ . '/includes/class-jiggly-toc-block-migration.php';
require_once __DIR__ . '/includes/class-jiggly-toc-wizard.php';
require_once __DIR__ . '/includes/class-jiggly-toc-review-prompt.php';
require_once __DIR__ . '/includes/class-jiggly-toc-preview.php';
require_once __DIR__ . '/includes/easy-mode.php';
require_once __DIR__ . '/includes/uninstall-manifest.php';
require_once __DIR__ . '/includes/class-jiggly-toc-plugin.php';

register_activation_hook( JIGGLY_TOC_FILE, array( 'Jiggly_Toc_Wizard', 'on_activate' ) );
register_activation_hook( JIGGLY_TOC_FILE, array( 'Jiggly_TOC_Review_Prompt', 'on_activate' ) );
register_activation_hook( JIGGLY_TOC_FILE, array( 'Jiggly_Toc_Migrate_Posts', 'on_activate' ) );
register_deactivation_hook( JIGGLY_TOC_FILE, array( 'Jiggly_Toc_Migrate_Posts', 'on_deactivate' ) );

require_once __DIR__ . '/vendor-jiggly/kit/register.php';
jiggly_kit_register( trim( (string) file_get_contents( __DIR__ . '/vendor-jiggly/kit/KIT_VERSION' ) ), __DIR__ . '/vendor-jiggly/kit' );
add_action( 'jiggly_kit_ready', 'jiggly_toc_boot' );
