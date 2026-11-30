<?php

namespace WeDevs\Wpuf\Legacy\Admin;

/**
 * AI Form Handler
 *
 * Handles AI form generation functionality
 *
 * Develop's copy for a site on the classic UI (ADR 0010): develop's Vue AI form
 * builder page. Changed in develop's copy: no hooks of its own (the new
 * Admin\Forms\AI_Form_Handler keeps the admin actions and hands a classic site
 * to these methods), the template part is the classic copy, and develop's
 * Admin::enqueue_ai_form_builder_scripts() is enqueue_scripts() here with the
 * bundle from assets/legacy.
 *
 * @since 4.2.1
 */
class AI_Form_Handler {

    /**
     * Constructor
     */
    public function __construct() {
        // Changed in develop's copy: the new handler owns the admin actions.
    }

    /**
     * Determine the form type based on the HTTP referer or action parameter
     *
     * @return string 'post' or 'profile'
     */
    private function get_form_type_from_referer() {
        // First check the action parameter - this is more reliable
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

        if ( $action === 'wpuf_profile_form_template' ) {
            return 'profile';
        }

        if ( $action === 'post_form_template' ) {
            return 'post';
        }

        // Fallback to referer check
        $referer = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';

        if ( strpos( $referer, 'wpuf-profile-forms' ) !== false ) {
            return 'profile';
        }

        return 'post'; // Default to post forms
    }

    /**
     * Handle AI form template action
     */
    public function handle_ai_form_template() {
        // Verify nonce
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wpuf_create_from_template' ) ) {
            wp_die( __( 'Security check failed', 'wp-user-frontend' ) );
        }

        // Check permissions
        if ( ! current_user_can( wpuf_admin_role() ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'wp-user-frontend' ) );
        }

        // Determine form type
        $form_type = $this->get_form_type_from_referer();

        // Remove admin notices for this page
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );

        // Let Admin enqueue + localize assets consistently
        do_action( 'wpuf_load_ai_form_builder_page', $form_type );

        // Set up proper admin page variables
        set_current_screen( 'wpuf-ai-form-generation' );
        global $title, $parent_file, $submenu_file;
        $title = __( 'Create Form with AI', 'wp-user-frontend' );
        $parent_file = ( $form_type === 'profile' ) ? 'wpuf-profile-forms' : 'wpuf-post-forms';
        $submenu_file = 'wpuf-ai-form-generation';

        // Include admin header
        require_once ABSPATH . 'wp-admin/admin-header.php';

        // Include the unified AI form builder template
        include WPUF_INCLUDES . '/Legacy/views/ai-form-builder.php';

        // Include admin footer
        require_once ABSPATH . 'wp-admin/admin-footer.php';
        exit;
    }

    /**
     * Handle AI form generating action
     */
    public function handle_ai_form_generating() {
        // Verify nonce
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wpuf_ai_generate_form' ) ) {
            wp_die( __( 'Security check failed', 'wp-user-frontend' ) );
        }

        // Check permissions
        if ( ! current_user_can( wpuf_admin_role() ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'wp-user-frontend' ) );
        }

        // Determine form type
        $form_type = $this->get_form_type_from_referer();

        // Remove admin notices for this page
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );

        // Let Admin enqueue + localize assets consistently
        do_action( 'wpuf_load_ai_form_builder_page', $form_type );

        // Set up proper admin page variables
        set_current_screen( 'wpuf-ai-form-generating' );
        global $title, $parent_file, $submenu_file;
        $title = __( 'Generating Form', 'wp-user-frontend' );
        $parent_file = ( $form_type === 'profile' ) ? 'wpuf-profile-forms' : 'wpuf-post-forms';
        $submenu_file = 'wpuf-ai-form-generation';

        // Include admin header
        require_once ABSPATH . 'wp-admin/admin-header.php';

        // Include the unified AI form builder template
        include WPUF_INCLUDES . '/Legacy/views/ai-form-builder.php';

        // Include admin footer
        require_once ABSPATH . 'wp-admin/admin-footer.php';
        exit;
    }

    /**
     * Handle AI form success action
     */
    public function handle_ai_form_success() {
        // Verify nonce
        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wpuf_ai_success' ) ) {
            wp_die( __( 'Security check failed', 'wp-user-frontend' ) );
        }

        // Check permissions
        if ( ! current_user_can( wpuf_admin_role() ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'wp-user-frontend' ) );
        }

        // Determine form type
        $form_type = $this->get_form_type_from_referer();

        // Remove admin notices for this page
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );

        // Let Admin enqueue + localize assets consistently
        do_action( 'wpuf_load_ai_form_builder_page', $form_type );

        // Set up proper admin page variables
        set_current_screen( 'wpuf-ai-form-success' );
        global $title, $parent_file, $submenu_file;
        $title = __( 'Form Created Successfully', 'wp-user-frontend' );
        $parent_file = ( $form_type === 'profile' ) ? 'wpuf-profile-forms' : 'wpuf-post-forms';
        $submenu_file = 'wpuf-ai-form-success';

        // Include admin header
        require_once ABSPATH . 'wp-admin/admin-header.php';

        // Include the unified AI form builder template
        include WPUF_INCLUDES . '/Legacy/views/ai-form-builder.php';

        // Include admin footer
        require_once ABSPATH . 'wp-admin/admin-footer.php';
        exit;
    }

    /**
     * Develop's Admin::enqueue_ai_form_builder_scripts() (the
     * `wpuf_load_ai_form_builder_page` listener on a classic site).
     *
     * @param string $form_type post|profile
     *
     * @return void
     */
    public function enqueue_scripts( $form_type = 'post' ) {
        // Develop's handles (includes/Assets.php), the files from assets/legacy: the
        // new UI may have registered the same handle names for its own bundle.
        wp_deregister_script( 'wpuf-ai-form-builder' );
        wp_deregister_style( 'wpuf-ai-form-builder' );
        wp_enqueue_script( 'wpuf-ai-form-builder', WPUF_ASSET_URI . '/legacy/js/ai-form-builder.min.js', [], WPUF_VERSION, true );
        wp_enqueue_style( 'wpuf-ai-form-builder', WPUF_ASSET_URI . '/legacy/css/ai-form-builder.css', [], WPUF_VERSION );

        // Get AI settings
        $ai_settings = get_option('wpuf_ai', []);

        // Determine if we should expose API key status based on user capabilities
        $show_api_status = current_user_can( wpuf_admin_role() );

        // Get AI Manager instance for templates
        $ai_manager = wpuf()->ai_manager;

        // Prepare localization data
        $localize_data = [
            'version'              => WPUF_VERSION,
            'assetUrl'             => WPUF_ASSET_URI,
            'siteUrl'              => site_url(),
            'nonce'                => wp_create_nonce( 'wp_rest' ),
            'rest_url'             => esc_url_raw( rest_url() ),
            'endpoints'            => [
                'generate'     => esc_url_raw( rest_url( 'wpuf/v1/ai-form-builder/generate' ) ),
                'createForm'   => esc_url_raw( rest_url( 'wpuf/v1/ai-form-builder/create-form' ) ),
                'integrations' => esc_url_raw( rest_url( 'wpuf/v1/ai-form-builder/integrations' ) ),
            ],
            'formType'             => $form_type, // Pass form type to frontend
            'provider'             => $ai_settings['ai_provider'] ?? 'openai',
            'model'                => $ai_settings['ai_model'] ?? 'gpt-3.5-turbo',
            'hasApiKey'            => $show_api_status ? !empty($ai_settings['ai_api_key']) : null,
            'isProActive'          => class_exists( 'WP_User_Frontend_Pro' ),
            'temperature'          => floatval( $ai_settings['temperature'] ?? 0.7 ),
            'maxTokens'            => intval( $ai_settings['max_tokens'] ?? 2000 ),
            'promptTemplates'      => $ai_manager->get_all_prompt_templates(),
            'promptAIInstructions' => $ai_manager->get_all_prompt_ai_instructions(),
            'i18n' => [
                'errorTitle' => __('Error', 'wp-user-frontend'),
                'errorMessage' => __('Something went wrong. Please try again.', 'wp-user-frontend'),
                'invalidRequest' => __('Invalid Request', 'wp-user-frontend'),
                'nonFormRequest' => __('I can only help with form creation. Try: "Create a contact form"', 'wp-user-frontend'),
                'proFieldWarning' => __('Pro Feature Required', 'wp-user-frontend'),
                'proFieldMessage' => __('This field type requires WP User Frontend Pro. You can continue without it or upgrade to Pro for full functionality.', 'wp-user-frontend'),
                'continueWithoutPro' => __('Continue without Pro', 'wp-user-frontend'),
                'upgradeToPro' => __('Upgrade to Pro', 'wp-user-frontend'),
                'tryAgain' => __('Try Again', 'wp-user-frontend'),
                'close' => __('Close', 'wp-user-frontend'),
            ]
        ];

        /**
         * Filter the AI Form Builder localization data.
         *
         * Allows external code to modify or enrich the data passed to the frontend,
         * including custom templates, stages, prompts, or form details.
         *
         * @since 4.2.1
         *
         * @param array $localize_data Localization data array to be passed to wp_localize_script.
         */
        $localize_data = apply_filters( 'wpuf_ai_form_builder_localize_data', $localize_data );

        wp_localize_script(
            'wpuf-ai-form-builder',
            'wpufAIFormBuilder',
            $localize_data
        );


    }
}
