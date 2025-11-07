<?php
namespace ETZ\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Template_Type {
    private static $instance = null;

    public static function instance() : self {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        // Register header/footer terms after Elementor registers its taxonomy.
        add_action( 'init', [ $this, 'ensure_terms' ], 20 );
        // Synchronize taxonomy ↔ meta for Theme Builder visibility (Elementor Pro compatibility).
        add_action( 'init', [ $this, 'sync_template_type_meta' ], 30 );

        // Add a simple role selector on Elementor Template edit screens.
        add_action( 'add_meta_boxes', [ $this, 'add_type_metabox' ] );
        add_action( 'save_post_elementor_library', [ $this, 'save_type' ] );

        // Quick-create menu items for Header/Footer templates.
        add_action( 'admin_menu', [ $this, 'register_quick_create_menus' ] );

        // ETZ Templates hub (token settings + remote imports)
        add_action( 'admin_menu', [ $this, 'register_etz_templates_page' ] );
        add_action( 'admin_post_etz_save_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'admin_post_etz_import_template', [ $this, 'handle_import_template' ] );
    }

    public function ensure_terms() : void {
        if ( ! taxonomy_exists( 'elementor_library_type' ) ) { return; }
        if ( ! term_exists( 'header', 'elementor_library_type' ) ) {
            wp_insert_term( __( 'Header', 'easy-template-zones' ), 'elementor_library_type', [ 'slug' => 'header' ] );
        }
        if ( ! term_exists( 'footer', 'elementor_library_type' ) ) {
            wp_insert_term( __( 'Footer', 'easy-template-zones' ), 'elementor_library_type', [ 'slug' => 'footer' ] );
        }
        if ( ! term_exists( 'single', 'elementor_library_type' ) ) {
            wp_insert_term( __( 'Single', 'easy-template-zones' ), 'elementor_library_type', [ 'slug' => 'single' ] );
        }
        if ( ! term_exists( 'archive', 'elementor_library_type' ) ) {
            wp_insert_term( __( 'Archive', 'easy-template-zones' ), 'elementor_library_type', [ 'slug' => 'archive' ] );
        }
        if ( ! term_exists( 'loop-item', 'elementor_library_type' ) ) {
            wp_insert_term( __( 'Loop Item', 'easy-template-zones' ), 'elementor_library_type', [ 'slug' => 'loop-item' ] );
        }
    }

    public function add_type_metabox() : void {
        add_meta_box(
            'etz_tpl_type',
            __( 'Template Role (ETZ)', 'easy-template-zones' ),
            [ $this, 'render_type_metabox' ],
            'elementor_library',
            'side',
            'default'
        );
    }

    private function get_current_type( int $post_id ) : string {
        if ( taxonomy_exists( 'elementor_library_type' ) ) {
            $terms = get_the_terms( $post_id, 'elementor_library_type' );
            if ( $terms && ! is_wp_error( $terms ) ) {
                return sanitize_key( $terms[0]->slug );
            }
        }
        $meta = get_post_meta( $post_id, '_elementor_template_type', true );
        return $meta ? sanitize_key( $meta ) : '';
    }

    private function set_template_type( int $post_id, string $type ) : void {
        // Normalize values to Theme Builder slugs.
        $map = [
            'header' => 'header',
            'footer' => 'footer',
            'section' => 'section',
            'single' => 'single',
            'archive' => 'archive',
            'loop' => 'loop-item',
            'loop-item' => 'loop-item',
            'page' => 'single',
            '404' => 'single',
        ];
        $assign = isset( $map[ $type ] ) ? $map[ $type ] : 'single';

        // Replace taxonomy terms exclusively with our target.
        if ( taxonomy_exists( 'elementor_library_type' ) ) {
            wp_set_object_terms( $post_id, $assign, 'elementor_library_type', false );
        }
        // Mirror to meta for Elementor listings.
        update_post_meta( $post_id, '_elementor_template_type', $assign );
    }

    public function render_type_metabox( $post ) : void {
        wp_nonce_field( 'etz_tpl_type_save', 'etz_tpl_type_nonce' );
        $current = $this->get_current_type( $post->ID );

        echo '<p>' . esc_html__( 'Choose how this template should be used with ETZ.', 'easy-template-zones' ) . '</p>';

        $options = [
            ''         => __( 'Default (Elementor type)', 'easy-template-zones' ),
            'header'   => __( 'Global Header', 'easy-template-zones' ),
            'section'  => __( 'Inner Section', 'easy-template-zones' ),
            'footer'   => __( 'Global Footer', 'easy-template-zones' ),
            'single'   => __( 'Single (Theme Builder)', 'easy-template-zones' ),
            'archive'  => __( 'Archive (Theme Builder)', 'easy-template-zones' ),
            'loop-item'=> __( 'Loop Item (Theme Builder)', 'easy-template-zones' ),
        ];

        echo '<div>'; 
        foreach ( $options as $val => $label ) {
            printf(
                '<label style="display:block;margin:4px 0;"><input type="radio" name="etz_tpl_type" value="%s" %s /> %s</label>',
                esc_attr( $val ),
                checked( $current, $val, false ),
                esc_html( $label )
            );
        }
        echo '</div>';

        // Target post types selector.
        $public_pts = get_post_types( [ 'public' => true, 'show_ui' => true ], 'objects' );
        $targets = (array) get_post_meta( $post->ID, '_etz_target_types', true );
        echo '<hr /><p><strong>' . esc_html__( 'Limit to Post Types (optional)', 'easy-template-zones' ) . '</strong></p>';
        echo '<div style="max-height:160px;overflow:auto;border:1px solid #ddd;padding:6px;">';
        foreach ( $public_pts as $obj ) {
            $checked = in_array( $obj->name, $targets, true ) ? 'checked' : '';
            printf(
                '<label style="display:block;margin:2px 0;"><input type="checkbox" name="etz_target_post_types[]" value="%s" %s /> %s</label>',
                esc_attr( $obj->name ),
                $checked,
                esc_html( $obj->labels->singular_name )
            );
        }
        echo '</div>';

        echo '<p><small>' . esc_html__( 'Selecting Global Header/Footer will tag the template so it appears in the corresponding Theme Builder tabs. You can optionally limit a template to specific post types.', 'easy-template-zones' ) . '</small></p>';
    }

    public function save_type( int $post_id ) : void {
        if ( ! isset( $_POST['etz_tpl_type_nonce'] ) || ! wp_verify_nonce( $_POST['etz_tpl_type_nonce'], 'etz_tpl_type_save' ) ) { return; }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
        if ( wp_is_post_revision( $post_id ) ) { return; }
        if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }

        $val = isset( $_POST['etz_tpl_type'] ) ? sanitize_key( $_POST['etz_tpl_type'] ) : '';

        if ( in_array( $val, [ 'header', 'footer', 'section', 'single', 'archive', 'loop-item' ], true ) ) {
            $this->ensure_terms();
            $this->set_template_type( $post_id, $val );
        }

        // Save targeted post types.
        $targets = isset( $_POST['etz_target_post_types'] ) && is_array( $_POST['etz_target_post_types'] )
            ? array_values( array_map( 'sanitize_key', $_POST['etz_target_post_types'] ) )
            : [];
        if ( ! empty( $targets ) ) {
            update_post_meta( $post_id, '_etz_target_types', $targets );
        } else {
            delete_post_meta( $post_id, '_etz_target_types' );
        }
    }

    public function register_quick_create_menus() : void {
        // Add under Templates (Elementor Library) menu.
        $parent = 'edit.php?post_type=elementor_library';
        $hook_header = add_submenu_page(
            $parent,
            __( 'Add Header Template', 'easy-template-zones' ),
            __( 'Add Header Template', 'easy-template-zones' ),
            'edit_posts',
            'etz-add-header-template',
            '__return_null' // We will redirect before page renders.
        );
        $hook_footer = add_submenu_page(
            $parent,
            __( 'Add Footer Template', 'easy-template-zones' ),
            __( 'Add Footer Template', 'easy-template-zones' ),
            'edit_posts',
            'etz-add-footer-template',
            '__return_null'
        );

        // Perform redirects early, before any output, to avoid "headers already sent" warnings.
        if ( $hook_header ) {
            add_action( 'load-' . $hook_header, [ $this, 'quick_create_header' ] );
        }
        if ( $hook_footer ) {
            add_action( 'load-' . $hook_footer, [ $this, 'quick_create_footer' ] );
        }
    }

    private function quick_create( string $type ) : void {
        if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'easy-template-zones' ) ); }
        $title = ( 'header' === $type ) ? __( 'Header Template', 'easy-template-zones' ) : __( 'Footer Template', 'easy-template-zones' );
        $post_id = wp_insert_post( [
            'post_type'   => 'elementor_library',
            'post_status' => 'draft',
            'post_title'  => $title,
        ] );
        if ( is_wp_error( $post_id ) ) { wp_die( $post_id ); }

        // Ensure taxonomy/terms then assign exclusively.
        $this->ensure_terms();
        $this->set_template_type( $post_id, $type );

        // Redirect to Elementor editor if available.
        $url = admin_url( 'post.php?post=' . $post_id . ( class_exists( '\\Elementor\\Plugin' ) ? '&action=elementor' : '&action=edit' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function quick_create_header() : void { $this->quick_create( 'header' ); }
    public function quick_create_footer() : void { $this->quick_create( 'footer' ); }
    public function register_etz_templates_page() : void {
        $parent = 'edit.php?post_type=elementor_library';
        add_submenu_page(
            $parent,
            __( 'ETZ Templates', 'easy-template-zones' ),
            __( 'ETZ Templates', 'easy-template-zones' ),
            'manage_options',
            'etz-templates',
            [ $this, 'render_etz_templates_page' ]
        );
    }

    private function get_option( string $key, $default = '' ) {
        $val = get_option( $key, $default );
        return $val;
    }

    private function is_enabled() : bool {
        return (bool) $this->get_option( 'etz_vendor_enabled', false ) && ! empty( $this->get_option( 'etz_vendor_token', '' ) ) && ! empty( $this->get_option( 'etz_vendor_endpoint', '' ) );
    }

    public function render_etz_templates_page() : void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'easy-template-zones' ) ); }
        $token    = esc_attr( (string) $this->get_option( 'etz_vendor_token', '' ) );
        $endpoint = esc_attr( (string) $this->get_option( 'etz_vendor_endpoint', '' ) );
        $enabled  = (bool) $this->get_option( 'etz_vendor_enabled', false );
        echo '<div class="wrap"><h1>' . esc_html__( 'ETZ Templates', 'easy-template-zones' ) . '</h1>';
        if ( isset( $_GET['etz_msg'] ) ) {
            echo '<div class="notice notice-success"><p>' . esc_html( wp_unslash( $_GET['etz_msg'] ) ) . '</p></div>';
        }
        if ( isset( $_GET['etz_err'] ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html( wp_unslash( $_GET['etz_err'] ) ) . '</p></div>';
        }
        echo '<h2>' . esc_html__( 'THIS IS A BETA FEATURE', 'easy-template-zones' ) . '</h2>';
        echo '<h2>' . esc_html__( 'Vendor Access', 'easy-template-zones' ) . '</h2>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'etz_save_settings', 'etz_settings_nonce' );
        echo '<input type="hidden" name="action" value="etz_save_settings" />';
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th><label for="etz_vendor_token">' . esc_html__( 'Access Token', 'easy-template-zones' ) . '</label></th><td>';
        echo '<input type="password" id="etz_vendor_token" name="etz_vendor_token" value="' . $token . '" class="regular-text" autocomplete="off" /></td></tr>';
        echo '<tr><th><label for="etz_vendor_endpoint">' . esc_html__( 'Endpoint URL (HTTPS)', 'easy-template-zones' ) . '</label></th><td>';
        echo '<input type="url" id="etz_vendor_endpoint" name="etz_vendor_endpoint" value="' . $endpoint . '" class="regular-text code" placeholder="https://api.example.com/etz/templates" /></td></tr>';
        echo '<tr><th>' . esc_html__( 'Enable', 'easy-template-zones' ) . '</th><td>';
        echo '<label><input type="checkbox" name="etz_vendor_enabled" value="1" ' . checked( $enabled, true, false ) . ' /> ' . esc_html__( 'Enable remote template import', 'easy-template-zones' ) . '</label></td></tr>';
        echo '</tbody></table>';
        submit_button( __( 'Save', 'easy-template-zones' ) );
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__( 'Import Templates', 'easy-template-zones' ) . '</h2>';
        if ( ! $this->is_enabled() ) {
            echo '<p>' . esc_html__( 'Add and enable a valid token and endpoint to import templates.', 'easy-template-zones' ) . '</p>';
        } else {
            // Catalog list from vendor
            $catalog = $this->fetch_catalog();
            if ( is_wp_error( $catalog ) ) {
                echo '<p class="description">' . esc_html( $catalog->get_error_message() ) . '</p>';
            } elseif ( ! empty( $catalog ) ) {
                echo '<h3>' . esc_html__( 'Available Templates', 'easy-template-zones' ) . '</h3>';
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Title', 'easy-template-zones' ) . '</th><th>' . esc_html__( 'Type', 'easy-template-zones' ) . '</th><th></th></tr></thead><tbody>';
                foreach ( $catalog as $item ) {
                    $title = isset( $item['title'] ) ? $item['title'] : ( 'Template ' . ( isset( $item['id'] ) ? $item['id'] : '' ) );
                    $type  = isset( $item['type'] ) ? $item['type'] : '';
                    echo '<tr>';
                    echo '<td>' . esc_html( $title ) . '</td>';
                    echo '<td><code>' . esc_html( $type ) . '</code></td>';
                    echo '<td>';
                    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
                    wp_nonce_field( 'etz_import_template', 'etz_import_nonce' );
                    echo '<input type="hidden" name="action" value="etz_import_template" />';
                    echo '<input type="hidden" name="template_id" value="' . esc_attr( (string) ( $item['id'] ?? '' ) ) . '" />';
                    echo '<input type="hidden" name="type" value="' . esc_attr( (string) $type ) . '" />';
                    submit_button( __( 'Import', 'easy-template-zones' ), 'secondary', 'submit', false );
                    echo '</form>';
                    echo '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
                echo '<hr />';
            }
            $types = [
                'header'  => __( 'Import Global Header', 'easy-template-zones' ),
                'footer'  => __( 'Import Global Footer', 'easy-template-zones' ),
                'section' => __( 'Import Inner Section', 'easy-template-zones' ),
                'page'    => __( 'Import Single (Page) Template', 'easy-template-zones' ),
                'archive' => __( 'Import Archive Template', 'easy-template-zones' ),
                'loop'    => __( 'Import Loop Template', 'easy-template-zones' ),
                '404'     => __( 'Import 404 Template', 'easy-template-zones' ),
            ];
            echo '<ul>';
            foreach ( $types as $type => $label ) {
                echo '<li style="margin:8px 0;">';
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
                wp_nonce_field( 'etz_import_template', 'etz_import_nonce' );
                echo '<input type="hidden" name="action" value="etz_import_template" />';
                echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '" />';
                submit_button( $label, 'primary', 'submit', false );
                echo '</form>';
                echo '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }

    public function handle_save_settings() : void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'easy-template-zones' ) ); }
        if ( ! isset( $_POST['etz_settings_nonce'] ) || ! wp_verify_nonce( $_POST['etz_settings_nonce'], 'etz_save_settings' ) ) { wp_die( esc_html__( 'Invalid nonce', 'easy-template-zones' ) ); }
        $token    = isset( $_POST['etz_vendor_token'] ) ? sanitize_text_field( wp_unslash( $_POST['etz_vendor_token'] ) ) : '';
        $endpoint = isset( $_POST['etz_vendor_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['etz_vendor_endpoint'] ) ) : '';
        $enabled  = ! empty( $_POST['etz_vendor_enabled'] ) ? 1 : 0;
        // Require HTTPS endpoint.
        if ( $endpoint && 0 !== strpos( $endpoint, 'https://' ) ) {
            $endpoint = '';
        }
        update_option( 'etz_vendor_token', $token, false );
        update_option( 'etz_vendor_endpoint', $endpoint, false );
        update_option( 'etz_vendor_enabled', $enabled, false );
        $url = add_query_arg( [ 'page' => 'etz-templates', 'etz_msg' => rawurlencode( __( 'Settings saved.', 'easy-template-zones' ) ) ], admin_url( 'edit.php?post_type=elementor_library' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function handle_import_template() : void {
        if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'easy-template-zones' ) ); }
        if ( ! isset( $_POST['etz_import_nonce'] ) || ! wp_verify_nonce( $_POST['etz_import_nonce'], 'etz_import_template' ) ) { wp_die( esc_html__( 'Invalid nonce', 'easy-template-zones' ) ); }
        if ( ! $this->is_enabled() ) { wp_die( esc_html__( 'Import disabled.', 'easy-template-zones' ) ); }

        $type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
        $template_id = isset( $_POST['template_id'] ) ? sanitize_text_field( wp_unslash( $_POST['template_id'] ) ) : '';

        if ( $template_id ) {
            $data = $this->fetch_template_by_id( $template_id );
            if ( is_wp_error( $data ) ) {
                $this->redirect_with_error( $data->get_error_message() );
            }
            $type  = isset( $data['type'] ) ? sanitize_key( $data['type'] ) : ( $type ?: 'page' );
            $title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : ( 'ETZ ' . ucfirst( (string) $type ) );
            $elems = isset( $data['elements'] ) && is_array( $data['elements'] ) ? $data['elements'] : [];
            $imported_id = $this->import_template_data( $type, $title, $elems );
            if ( is_wp_error( $imported_id ) ) { $this->redirect_with_error( $imported_id->get_error_message() ); }
            // Optional vendor-provided targets
            if ( isset( $data['targets'] ) && is_array( $data['targets'] ) ) {
                $targets = array_values( array_map( 'sanitize_key', $data['targets'] ) );
                if ( ! empty( $targets ) ) { update_post_meta( $imported_id, '_etz_target_types', $targets ); }
            }
            $msg = __( 'Template imported.', 'easy-template-zones' );
            $url = add_query_arg( [ 'page' => 'etz-templates', 'etz_msg' => rawurlencode( $msg ) ], admin_url( 'edit.php?post_type=elementor_library' ) );
            wp_safe_redirect( $url );
            exit;
        }

        if ( ! in_array( $type, [ 'header', 'footer', 'section', 'page', 'archive', 'loop', '404' ], true ) ) { wp_die( esc_html__( 'Invalid type.', 'easy-template-zones' ) ); }

        $data = $this->fetch_template_by_type( $type );
        if ( is_wp_error( $data ) ) { $this->redirect_with_error( $data->get_error_message() ); }
        $title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : ( 'ETZ ' . ucfirst( $type ) );
        $elems = isset( $data['elements'] ) && is_array( $data['elements'] ) ? $data['elements'] : [];
        $imported_id = $this->import_template_data( $type, $title, $elems );
        if ( is_wp_error( $imported_id ) ) { $this->redirect_with_error( $imported_id->get_error_message() ); }
        if ( isset( $data['targets'] ) && is_array( $data['targets'] ) ) {
            $targets = array_values( array_map( 'sanitize_key', $data['targets'] ) );
            if ( ! empty( $targets ) ) { update_post_meta( $imported_id, '_etz_target_types', $targets ); }
        }

        $msg = __( 'Template imported.', 'easy-template-zones' );
        $url = add_query_arg( [ 'page' => 'etz-templates', 'etz_msg' => rawurlencode( $msg ) ], admin_url( 'edit.php?post_type=elementor_library' ) );
        wp_safe_redirect( $url );
        exit;
    }
    private function redirect_with_error( string $message ) : void {
        $url = add_query_arg( [ 'page' => 'etz-templates', 'etz_err' => rawurlencode( $message ) ], admin_url( 'edit.php?post_type=elementor_library' ) );
        wp_safe_redirect( $url );
        exit;
    }

    private function fetch_catalog() {
        $endpoint = (string) $this->get_option( 'etz_vendor_endpoint', '' );
        $token    = (string) $this->get_option( 'etz_vendor_token', '' );
        $urls = [ add_query_arg( [ 'catalog' => 1 ], $endpoint ), trailingslashit( $endpoint ) . 'catalog' ];
        foreach ( $urls as $url ) {
            $resp = wp_remote_get( $url, [
                'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ],
                'timeout' => 20, 'sslverify' => true,
            ] );
            if ( is_wp_error( $resp ) ) { continue; }
            $code = wp_remote_retrieve_response_code( $resp );
            $body = wp_remote_retrieve_body( $resp );
            if ( 200 !== $code || empty( $body ) ) { continue; }
            $data = json_decode( $body, true );
            if ( is_array( $data ) ) {
                if ( isset( $data['templates'] ) && is_array( $data['templates'] ) ) { return $data['templates']; }
                if ( isset( $data['catalog'] ) && is_array( $data['catalog'] ) ) { return $data['catalog']; }
                return $data; // assume array of items
            }
        }
        return [];
    }

    private function fetch_template_by_type( string $type ) {
        $endpoint = (string) $this->get_option( 'etz_vendor_endpoint', '' );
        $token    = (string) $this->get_option( 'etz_vendor_token', '' );
        $url = add_query_arg( [ 'type' => $type ], $endpoint );
        $resp = wp_remote_get( $url, [ 'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ], 'timeout' => 20, 'sslverify' => true ] );
        if ( is_wp_error( $resp ) ) { return $resp; }
        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );
        if ( 200 !== $code || empty( $body ) ) { return new \WP_Error( 'etz_remote_error', __( 'Remote service error.', 'easy-template-zones' ) ); }
        $data = json_decode( $body, true );
        if ( ! is_array( $data ) ) { return new \WP_Error( 'etz_invalid', __( 'Invalid template payload.', 'easy-template-zones' ) ); }
        return $data;
    }

    private function fetch_template_by_id( string $id ) {
        $endpoint = (string) $this->get_option( 'etz_vendor_endpoint', '' );
        $token    = (string) $this->get_option( 'etz_vendor_token', '' );
        // Try download_url in catalog; fallback to endpoint?id=ID
        $catalog = $this->fetch_catalog();
        if ( is_array( $catalog ) ) {
            foreach ( $catalog as $item ) {
                if ( isset( $item['id'] ) && (string) $item['id'] === (string) $id && ! empty( $item['download_url'] ) ) {
                    $resp = wp_remote_get( $item['download_url'], [ 'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ], 'timeout' => 20, 'sslverify' => true ] );
                    if ( ! is_wp_error( $resp ) ) {
                        $code = wp_remote_retrieve_response_code( $resp );
                        $body = wp_remote_retrieve_body( $resp );
                        if ( 200 === $code && ! empty( $body ) ) {
                            $data = json_decode( $body, true );
                            if ( is_array( $data ) ) { return $data; }
                        }
                    }
                }
            }
        }
        $url = add_query_arg( [ 'id' => rawurlencode( $id ) ], $endpoint );
        $resp = wp_remote_get( $url, [ 'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ], 'timeout' => 20, 'sslverify' => true ] );
        if ( is_wp_error( $resp ) ) { return $resp; }
        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );
        if ( 200 !== $code || empty( $body ) ) { return new \WP_Error( 'etz_remote_error', __( 'Remote service error.', 'easy-template-zones' ) ); }
        $data = json_decode( $body, true );
        if ( ! is_array( $data ) ) { return new \WP_Error( 'etz_invalid', __( 'Invalid template payload.', 'easy-template-zones' ) ); }
        return $data;
    }

    private function import_template_data( string $type, string $title, array $elements ) {
        $encoded  = wp_json_encode( $elements );
        if ( ! $encoded ) { return new \WP_Error( 'etz_empty', __( 'Empty/invalid elements.', 'easy-template-zones' ) ); }
        $post_id = wp_insert_post( [ 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => $title ] );
        if ( is_wp_error( $post_id ) ) { return $post_id; }
        $this->ensure_terms();
        $this->set_template_type( $post_id, $type );
        update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
        update_post_meta( $post_id, '_elementor_data', wp_slash( $encoded ) );
        return $post_id;
    }

    public function sync_template_type_meta() : void {
        if ( ! post_type_exists( 'elementor_library' ) ) { return; }
        $terms = [ 'header', 'footer', 'single', 'archive', 'section', 'loop-item' ];
        $query = new \WP_Query( [
            'post_type'      => 'elementor_library',
            'post_status'    => 'any',
            'posts_per_page' => 200,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ] );
        if ( empty( $query->posts ) ) { return; }
        foreach ( $query->posts as $pid ) {
            $assign = '';
            if ( taxonomy_exists( 'elementor_library_type' ) ) {
                $ts = wp_get_object_terms( $pid, 'elementor_library_type', [ 'fields' => 'slugs' ] );
                if ( is_array( $ts ) && ! empty( $ts ) ) {
                    foreach ( $ts as $slug ) {
                        if ( in_array( $slug, $terms, true ) ) { $assign = $slug; break; }
                    }
                }
            }
            if ( ! $assign ) {
                $meta = get_post_meta( $pid, '_elementor_template_type', true );
                if ( $meta && in_array( $meta, $terms, true ) ) { $assign = $meta; }
            }
            if ( $assign ) {
                if ( 'loop' === $assign ) { $assign = 'loop-item'; }
                if ( taxonomy_exists( 'elementor_library_type' ) ) {
                    wp_set_object_terms( $pid, $assign, 'elementor_library_type', false );
                }
                update_post_meta( $pid, '_elementor_template_type', $assign );
            }
        }
    }
}
