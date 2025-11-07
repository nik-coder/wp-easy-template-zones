<?php
namespace ETZ;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Plugin {
    private static $instance = null;

    public static function instance() : self {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_body_open', [ $this, 'render_header_zone' ] );
        add_action( 'wp_footer', [ $this, 'render_footer_zone' ] );
        add_filter( 'the_content', [ $this, 'inject_inner_zone' ], 5 );
    }

    private function get_meta( int $post_id, string $key ) : int {
        $val = get_post_meta( $post_id, $key, true );
        return is_numeric( $val ) ? absint( $val ) : 0;
    }

    private function render_elementor_template( int $template_id ) : string {
        if ( ! $template_id || ! class_exists( '\\Elementor\\Plugin' ) ) { return ''; }
        if ( 'publish' !== get_post_status( $template_id ) ) { return ''; }
        if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) { return ''; }
        return (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $template_id, true );
    }

    private function get_global_template_id( string $zone ) : int {
        $type = ( 'header' === $zone ) ? 'header' : ( 'footer' === $zone ? 'footer' : '' );
        if ( ! $type ) { return 0; }

        $post_type = '';
        if ( is_singular() ) {
            $post_type = get_post_type( get_queried_object_id() );
        }

        $args = [
            'post_type'      => 'elementor_library',
            'posts_per_page' => 1,
            'post_status'    => 'publish',
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'suppress_filters' => false,
            'no_found_rows'  => true,
            'fields'         => 'ids',
        ];

        // Restrict by header/footer type via taxonomy or meta.
        if ( taxonomy_exists( 'elementor_library_type' ) ) {
            $args['tax_query'] = [
                [ 'taxonomy' => 'elementor_library_type', 'field' => 'slug', 'terms' => [ $type ] ],
            ];
        } else {
            $args['meta_query'] = [
                [ 'key' => '_elementor_template_type', 'value' => $type ],
            ];
        }

        // Prefer templates targeted to current post type if specified.
        if ( $post_type ) {
            $args['meta_query'] = isset( $args['meta_query'] ) ? $args['meta_query'] : [];
            $args['meta_query'][] = [ 'relation' => 'OR',
                [ 'key' => '_etz_target_types', 'compare' => 'NOT EXISTS' ],
                [ 'key' => '_etz_target_types', 'value' => '"' . $post_type . '"', 'compare' => 'LIKE' ],
            ];
        }

        $ids = get_posts( $args );
        if ( ! empty( $ids ) ) {
            return absint( $ids[0] );
        }
        return 0;
    }

    public function render_header_zone() : void {
        if ( ! is_singular() ) { return; }
        $post_id = get_queried_object_id();
        $tpl_id  = $this->get_meta( $post_id, '_etz_header_template_id' );
        if ( ! $tpl_id ) {
            $tpl_id = $this->get_global_template_id( 'header' );
        }
        if ( $tpl_id ) {
            echo '<div class="etz-zone etz-zone--header" aria-label="Header">';
            echo $this->render_elementor_template( $tpl_id );
            echo '</div>';
        }
    }

    public function render_footer_zone() : void {
        if ( ! is_singular() ) { return; }
        $post_id = get_queried_object_id();
        $tpl_id  = $this->get_meta( $post_id, '_etz_footer_template_id' );
        if ( ! $tpl_id ) {
            $tpl_id = $this->get_global_template_id( 'footer' );
        }
        if ( $tpl_id ) {
            echo '<div class="etz-zone etz-zone--footer" aria-label="Footer">';
            echo $this->render_elementor_template( $tpl_id );
            echo '</div>';
        }
    }

    public function inject_inner_zone( $content ) {
        if ( ! is_singular() || is_admin() ) { return $content; }
        $post_id = get_queried_object_id();
        $tpl_id  = $this->get_meta( $post_id, '_etz_inner_template_id' );
        if ( $tpl_id ) {
            $html = $this->render_elementor_template( $tpl_id );
            if ( $html ) {
                return '<div class="etz-zone etz-zone--inner" aria-label="Inner Content">' . $html . '</div>' . $content;
            }
        }
        return $content;
    }
}
