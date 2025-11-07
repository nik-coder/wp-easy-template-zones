<?php
namespace ETZ\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meta_Box {
    private static $instance = null;

    public static function instance() : self {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'add_meta_boxes', [ $this, 'register_meta_box' ] );
        add_action( 'save_post', [ $this, 'save' ], 10, 2 );
    }

    public function register_meta_box() : void {
        $post_types = get_post_types( [ 'public' => true, 'show_ui' => true ], 'names' );
        foreach ( $post_types as $pt ) {
            add_meta_box(
                'etz_template_zones',
                __( 'Elementor Template Zones', 'easy-template-zones' ),
                [ $this, 'render' ],
                $pt,
                'side',
                'default'
            );
        }
    }

    private function get_elementor_templates() : array {
        return get_posts( [
            'post_type'      => 'elementor_library',
            'posts_per_page' => 200,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
            'suppress_filters' => false,
            'no_found_rows'  => true,
        ] );
    }

    private function get_template_type( int $post_id ) : string {
        // Prefer taxonomy term if available.
        if ( taxonomy_exists( 'elementor_library_type' ) ) {
            $terms = get_the_terms( $post_id, 'elementor_library_type' );
            if ( $terms && ! is_wp_error( $terms ) ) {
                // Use the first term's slug as the type (e.g., header, footer, section, page).
                return sanitize_key( $terms[0]->slug );
            }
        }
        // Fallback to meta used by Elementor.
        $meta = get_post_meta( $post_id, '_elementor_template_type', true );
        return $meta ? sanitize_key( $meta ) : '';
    }

    private function filter_templates_by_types( array $templates, array $allowed_types ) : array {
        $out = [];
        foreach ( $templates as $tpl ) {
            $type = $this->get_template_type( (int) $tpl->ID );
            if ( $type && in_array( $type, $allowed_types, true ) ) {
                $out[] = $tpl;
            }
        }
        return $out;
    }

    private function get_templates_for_zone( string $zone ) : array {
        $all = $this->get_elementor_templates();
        switch ( $zone ) {
            case 'header':
                $list = $this->filter_templates_by_types( $all, [ 'header' ] );
                // Fallback to sections if no dedicated header templates exist.
                if ( empty( $list ) ) {
                    $list = $this->filter_templates_by_types( $all, [ 'section' ] );
                }
                return $list;
            case 'footer':
                $list = $this->filter_templates_by_types( $all, [ 'footer' ] );
                if ( empty( $list ) ) {
                    $list = $this->filter_templates_by_types( $all, [ 'section' ] );
                }
                return $list;
            case 'inner':
            default:
                // Inner (below header) should use "section" templates.
                return $this->filter_templates_by_types( $all, [ 'section' ] );
        }
    }

    public function render( $post ) : void {
        wp_nonce_field( 'etz_save', 'etz_nonce' );
        $header = get_post_meta( $post->ID, '_etz_header_template_id', true );
        $footer = get_post_meta( $post->ID, '_etz_footer_template_id', true );
        $inner  = get_post_meta( $post->ID, '_etz_inner_template_id', true );

        // Fetch per-zone filtered template lists.
        $header_templates = $this->get_templates_for_zone( 'header' );
        $inner_templates  = $this->get_templates_for_zone( 'inner' );
        $footer_templates = $this->get_templates_for_zone( 'footer' );

        echo '<p>' . esc_html__( 'Select Elementor templates to insert into this page.', 'easy-template-zones' ) . '</p>';
        $this->render_select( 'etz_header_template_id', $header, $header_templates, __( 'Header template', 'easy-template-zones' ) );
        $this->render_select( 'etz_inner_template_id', $inner, $inner_templates, __( 'Inner (below header) template', 'easy-template-zones' ) );
        $this->render_select( 'etz_footer_template_id', $footer, $footer_templates, __( 'Footer template', 'easy-template-zones' ) );
        echo '<p><small>' . esc_html__( 'Create templates under Templates → Add New in Elementor.', 'easy-template-zones' ) . '</small></p>';
    }

    private function render_select( string $field_name, $current, array $templates, string $label ) : void {
        echo '<label style="display:block;margin:6px 0 2px;">' . esc_html( $label ) . '</label>';
        echo '<select name="' . esc_attr( $field_name ) . '" style="width:100%">';
        echo '<option value="0">' . esc_html__( '— None —', 'easy-template-zones' ) . '</option>';

        // Ensure currently selected template stays selectable even if it no longer matches filters.
        $printed_current = false;
        $current_id = absint( $current );
        if ( $current_id ) {
            $current_post = get_post( $current_id );
            if ( $current_post && 'publish' === $current_post->post_status ) {
                printf(
                    '<option value="%d"%s>%s</option>',
                    $current_id,
                    selected( $current_id, $current_id, false ),
                    esc_html( $current_post->post_title )
                );
                $printed_current = true;
            }
        }

        foreach ( $templates as $tpl ) {
            // Skip duplicate if current already printed and present in list.
            if ( $printed_current && $current_id && (int) $tpl->ID === $current_id ) { continue; }
            printf(
                '<option value="%d"%s>%s</option>',
                absint( $tpl->ID ),
                selected( $current, $tpl->ID, false ),
                esc_html( $tpl->post_title )
            );
        }
        echo '</select>';
    }

    public function save( int $post_id, $post ) : void {
        if ( ! isset( $_POST['etz_nonce'] ) || ! wp_verify_nonce( $_POST['etz_nonce'], 'etz_save' ) ) { return; }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
        if ( wp_is_post_revision( $post_id ) ) { return; }

        $fields = [
            '_etz_header_template_id' => 'etz_header_template_id',
            '_etz_inner_template_id'  => 'etz_inner_template_id',
            '_etz_footer_template_id' => 'etz_footer_template_id',
        ];

        foreach ( $fields as $meta_key => $field ) {
            $val = isset( $_POST[ $field ] ) ? absint( $_POST[ $field ] ) : 0;
            if ( $val ) {
                update_post_meta( $post_id, $meta_key, $val );
            } else {
                delete_post_meta( $post_id, $meta_key );
            }
        }
    }
}
