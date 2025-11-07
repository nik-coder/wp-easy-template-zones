<?php
/**
 * Plugin Name: Easy Template Zones
 * Description: Per-post selection of Elementor templates for header, footer, and inner content (below header). Works with Elementor (free).
 * Requires Plugins: elementor
 * Version: 0.1.0
 * Author: Nikolaj Popovic
 * Text Domain: easy-template-zones
 * License: GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ETZ_VERSION', '0.1.0' );
define( 'ETZ_PLUGIN_FILE', __FILE__ );
define( 'ETZ_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

add_action( 'plugins_loaded', function() {
    if ( ! did_action( 'elementor/loaded' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Elementor Template Zones requires Elementor (free) to be active.', 'easy-template-zones' ) . '</p></div>';
        } );
        return;
    }

    require_once ETZ_PLUGIN_DIR . 'includes/class-etz-plugin.php';
    // Removed per-post dropdown meta box to rely on global roles and imports.
    // require_once ETZ_PLUGIN_DIR . 'includes/admin/class-etz-meta-box.php';
    require_once ETZ_PLUGIN_DIR . 'includes/admin/class-etz-template-type.php';

    ETZ\Plugin::instance();
    // ETZ\Admin\Meta_Box::instance();
    ETZ\Admin\Template_Type::instance();
} );

register_activation_hook( __FILE__, function() {
    // Ensure our taxonomy terms exist after activation if Elementor is active.
    if ( taxonomy_exists( 'elementor_library_type' ) ) {
        if ( ! term_exists( 'header', 'elementor_library_type' ) ) {
            wp_insert_term( 'header', 'elementor_library_type' );
        }
        if ( ! term_exists( 'footer', 'elementor_library_type' ) ) {
            wp_insert_term( 'footer', 'elementor_library_type' );
        }
    }
} );
