<?php
/**
 * Pro User Directory scope: profile tabs AJAX, public files, public search fields,
 * the activity route and the profile preview routes. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

class ProUserDirectoryScopeTest extends WP_UnitTestCase {

    public static function wpSetUpBeforeClass( $factory ) {
        if ( ! defined( 'WPUF_PRO_ROOT' ) ) {
            return;
        }

        // The suite does not switch Pro modules on: load the module files the rules use.
        $ud = WPUF_PRO_ROOT . '/modules/user-directory/';

        foreach (
            [
                'WPUF\UserDirectory\Admin\FieldPrivacy'           => 'includes/Admin/FieldPrivacy.php',
                'WPUF\UserDirectory\FieldVisibility'              => 'includes/FieldVisibility.php',
                'WPUF\UserDirectory\BlockConfig'                  => 'includes/BlockConfig.php',
                'WPUF\UserDirectory\PrettyUrls'                   => 'includes/PrettyUrls.php',
                'WPUF\UserDirectory\BlockFields'                  => 'includes/BlockFields.php',
                'WPUF\UserDirectory\Blocks'                       => 'includes/Blocks.php',
                'WPUF\UserDirectory\ShortCode'                    => 'includes/ShortCode.php',
                'WPUF\UserDirectory\FileHelper'                   => 'includes/FileHelper.php',
                'WPUF\UserDirectory\UserTabsAjaxHandler'          => 'includes/UserTabsAjaxHandler.php',
                'WPUF\UserDirectory\Api\WPUF_Pro_REST_Controller' => 'includes/Api/WPUF_Pro_REST_Controller.php',
                'WPUF\UserDirectory\Api\User_Listing'             => 'includes/Api/User_Listing.php',
                'WPUF\UserDirectory\Api\User_Profile'             => 'includes/Api/User_Profile.php',
            ] as $class => $file
        ) {
            if ( ! class_exists( $class ) ) {
                require_once $ud . $file;
            }
        }

        if ( ! function_exists( 'wpuf_ud_is_listed_member' ) ) {
            require_once $ud . 'functions/users.php';
        }

        if ( ! defined( 'WPUF_UD_TEMPLATES' ) ) {
            define( 'WPUF_UD_TEMPLATES', $ud . 'templates' );
        }

        if ( ! defined( 'WPUF_UD_ROOT' ) ) {
            define( 'WPUF_UD_ROOT', untrailingslashit( $ud ) );
            define( 'WPUF_UD_ROOT_URI', plugins_url( '', $ud . 'userlisting.php' ) );
            define( 'WPUF_UD_ASSET_URI', WPUF_UD_ROOT_URI . '/assets' );
            define( 'WPUF_UD_VERSION', '2.0.0' );
        }

        if ( ! function_exists( 'wpuf_get_user_meta_fields' ) ) {
            require_once $ud . 'functions/common.php';
        }

        if ( ! function_exists( 'wpuf_get_block_wrapper_attributes' ) ) {
            require_once $ud . 'functions/template-helpers.php';
        }

        if ( ! function_exists( 'wpuf_ud_show_contact_info' ) ) {
            require_once $ud . 'includes/ProfileDataHelper.php';
        }

        if ( ! class_exists( 'WPUF_User_Activity' ) ) {
            require_once WPUF_PRO_ROOT . '/modules/user-activity/user_activity.php';

            // Only the class is wanted: the module's trackers would write to a table the suite does not create.
            global $wp_filter;

            foreach ( $wp_filter as $hook => $callbacks ) {
                foreach ( $callbacks->callbacks as $priority => $items ) {
                    foreach ( $items as $item ) {
                        if ( is_array( $item['function'] ) && $item['function'][0] instanceof WPUF_User_Activity ) {
                            remove_action( $hook, $item['function'], $priority );
                        }
                    }
                }
            }
        }
    }

    public function set_up() {
        parent::set_up();

        if ( ! defined( 'WPUF_PRO_ROOT' ) || ! function_exists( 'wpuf_ud_is_listed_member' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }
    }

    public function tear_down() {
        remove_filter( 'wpuf_ud_member_hidden_file_ids', 'wpuf_ud_hidden_file_ids', 10 );
        unregister_meta_key( 'user', 'zpublic' );
        parent::tear_down();
    }

    private function directory( array $settings ) {
        $store = wpuf()->platform()->get( UserDirectoryStore::class );
        $base  = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) $store->create( 'Members', array_merge( $base, $settings ) );
    }

    public function test_member_is_listed_only_by_a_published_directory_or_block() {
        $subscriber = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $author     = self::factory()->user->create( [ 'role' => 'author' ] );
        $editor     = self::factory()->user->create( [ 'role' => 'editor' ] );

        $this->directory( [ 'roles' => [ 'subscriber' ] ] );
        self::factory()->post->create(
            [
                'post_type'    => 'page',
                'post_content' => '<!-- wp:wpuf-ud/directory {"roles":"author"} /-->',
            ]
        );

        wp_set_current_user( 0 );

        $this->assertTrue( wpuf_ud_is_listed_member( $subscriber ) );
        $this->assertTrue( wpuf_ud_is_listed_member( $author ) );
        $this->assertFalse( wpuf_ud_is_listed_member( $editor ) );

        // The member themself and user managers always.
        wp_set_current_user( $editor );
        $this->assertTrue( wpuf_ud_is_listed_member( $editor ) );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertTrue( wpuf_ud_is_listed_member( $subscriber ) );
    }

    public function test_files_tab_has_no_all_uploads_fallback_and_hides_private_field_files() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $post   = self::factory()->post->create( [ 'post_author' => $member ] );
        $shown  = self::factory()->attachment->create( [ 'post_author' => $member, 'post_parent' => $post, 'post_mime_type' => 'image/png', 'file' => 'a.png' ] );
        $hidden = self::factory()->attachment->create( [ 'post_author' => $member, 'post_parent' => $post, 'post_mime_type' => 'image/png', 'file' => 'b.png' ] );
        $loose  = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/png', 'file' => 'c.png' ] );

        // `address` is a field members control (a profile form opts it in) and set to "Only me".
        // The same opted-in fields as UserDirectoryMemberPrivacyTest: FieldVisibility caches them per request.
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        foreach ( [ 'wpuf_profile_phone', 'address', 'wpuf_social_linkedin' ] as $name ) {
            self::factory()->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_parent'  => $form,
                    'post_status'  => 'publish',
                    'post_content' => maybe_serialize( [ 'template' => 'text_field', 'name' => $name, 'label' => $name, 'is_meta' => 'yes', 'user_controls_visibility' => 'yes' ] ),
                ]
            );
        }
        update_user_meta( $member, 'address', (string) $hidden );
        update_user_meta( $member, 'wpuf_field_visibility_address', 'only_me' );
        add_filter( 'wpuf_ud_member_hidden_file_ids', 'wpuf_ud_hidden_file_ids', 10, 2 );

        wp_set_current_user( 0 );

        $this->assertSame( [ $shown ], array_map( 'intval', wpuf_ud_get_user_files( $member ) ) );
        $this->assertSame( [], wpuf_ud_get_user_files( $member, 'empty_field' ) );
        $this->assertNotContains( $loose, wpuf_ud_get_user_files( $member ) );

        // The member still sees their own field's file.
        wp_set_current_user( $member );
        $this->assertContains( $hidden, array_map( 'intval', wpuf_ud_get_user_files( $member ) ) );
    }

    public function test_profile_field_uploads_stay_visible_unless_only_me() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $public = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/png', 'file' => 'd.png' ] );
        $mine   = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/png', 'file' => 'e.png' ] );
        $orphan = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/png', 'file' => 'f.png' ] );

        // A public file field and an "Only me" one (`address`: opted in, as in UserDirectoryMemberPrivacyTest).
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        foreach ( [ 'resume' => 'no', 'address' => 'yes', 'wpuf_profile_phone' => 'yes', 'wpuf_social_linkedin' => 'yes' ] as $name => $opt_in ) {
            self::factory()->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_parent'  => $form,
                    'post_status'  => 'publish',
                    'post_content' => maybe_serialize( [ 'template' => 'image_upload', 'input_type' => 'image_upload', 'name' => $name, 'label' => $name, 'is_meta' => 'yes', 'user_controls_visibility' => $opt_in ] ),
                ]
            );
        }

        update_user_meta( $member, 'resume', [ $public ] );
        update_user_meta( $member, 'address', [ $mine ] );
        update_user_meta( $member, 'wpuf_field_visibility_address', 'only_me' );
        add_filter( 'wpuf_ud_member_hidden_file_ids', 'wpuf_ud_hidden_file_ids', 10, 2 );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        $ids = array_map( 'intval', wpuf_ud_get_user_files( $member ) );

        $this->assertContains( $public, $ids, 'a public profile field file stays visible' );
        $this->assertNotContains( $mine, $ids, 'an "Only me" field file is hidden' );
        $this->assertNotContains( $orphan, $ids, 'an upload no field holds is not listed' );

        // The member sees their own "Only me" file.
        wp_set_current_user( $member );
        $this->assertContains( $mine, array_map( 'intval', wpuf_ud_get_user_files( $member ) ) );
    }

    public function test_tabs_accept_only_public_post_types() {
        $handler = ( new ReflectionClass( 'WPUF\UserDirectory\UserTabsAjaxHandler' ) )->newInstanceWithoutConstructor();
        $method  = new ReflectionMethod( $handler, 'public_post_type' );
        $method->setAccessible( true );

        $_POST['post_type'] = 'page';
        $this->assertSame( 'page', $method->invoke( $handler, false ) );

        $_POST['post_type'] = 'wpuf_input';
        $this->assertSame( 'post', $method->invoke( $handler, false ) );

        $_POST['post_type'] = 'all';
        $this->assertSame( 'post', $method->invoke( $handler, false ) );
        $this->assertSame( 'all', $method->invoke( $handler, true ) );

        unset( $_POST['post_type'] );
    }

    public function test_public_search_uses_login_and_email_only_when_the_directory_lists_them() {
        $listing = ( new ReflectionClass( 'WPUF\UserDirectory\Api\User_Listing' ) )->newInstanceWithoutConstructor();
        $method  = new ReflectionMethod( $listing, 'is_search_field_listed' );
        $method->setAccessible( true );

        $scope = [ 'fields' => [ 'display_name', 'username' ] ];

        $this->assertTrue( $method->invoke( $listing, 'display_name', $scope ) );
        $this->assertTrue( $method->invoke( $listing, 'user_login', $scope ) );
        $this->assertFalse( $method->invoke( $listing, 'user_email', $scope ) );
        $this->assertFalse( $method->invoke( $listing, 'email', $scope ) );
    }

    public function test_activity_route_answers_only_for_listed_members() {
        $listed   = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $unlisted = self::factory()->user->create( [ 'role' => 'editor' ] );

        $this->directory( [ 'roles' => [ 'subscriber' ] ] );
        wp_set_current_user( 0 );

        $activity = ( new ReflectionClass( 'WPUF_User_Activity' ) )->newInstanceWithoutConstructor();
        $request  = new WP_REST_Request( 'GET', '/wpuf/v1/user-activity/' . $listed );

        $request['user_id'] = $listed;
        $this->assertTrue( $activity->rest_can_read( $request ) );

        $request['user_id'] = $unlisted;
        $this->assertFalse( $activity->rest_can_read( $request ) );
    }

    /**
     * The block preview (edit_posts) searches and sorts only public fields below `list_users`:
     * no role, session or e-mail tests by search or sort order.
     */
    public function test_preview_searches_only_public_fields_below_list_users() {
        $admin   = self::factory()->user->create( [ 'role' => 'administrator', 'display_name' => 'Zed' ] );
        $listing = ( new ReflectionClass( 'WPUF\UserDirectory\Api\User_Listing' ) )->newInstanceWithoutConstructor();
        $ids     = function ( array $params ) use ( $listing ) {
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/preview' );

            foreach ( $params as $key => $value ) {
                $request->set_param( $key, $value );
            }

            return wp_list_pluck( $listing->get_users_preview( $request )->get_data()['users'], 'id' );
        };
        global $wpdb;
        $by_role = [ 'search_by' => $wpdb->prefix . 'capabilities', 'search' => 'administrator', 'per_page' => 50 ];

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $this->assertNotContains( $admin, $ids( $by_role ) );
        $this->assertNotContains( $admin, $ids( [ 'search_by' => 'user_email', 'search' => get_userdata( $admin )->user_email, 'per_page' => 50 ] ) );

        wp_set_current_user( $admin );
        $this->assertContains( $admin, $ids( $by_role ) );
    }

    /**
     * Keys that hold account or login data are never shown to other members, whatever a column or block asks.
     */
    public function test_private_meta_keys_are_hidden_from_other_members() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $viewer = self::factory()->user->create( [ 'role' => 'author' ] );

        $this->assertFalse( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, 'session_tokens', $viewer ) );
        $this->assertFalse( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, 'wp_capabilities', $viewer ) );
        $this->assertFalse( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, '_wpuf_subscription_pack', 0 ) );
        $this->assertTrue( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, 'first_name', $viewer ) );
        $this->assertTrue( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, 'city', $viewer ) );
        $this->assertTrue( \WPUF\UserDirectory\FieldVisibility::can_view_field( $member, 'session_tokens', $admin ) );
    }

    public function test_profile_preview_routes_need_edit_posts() {
        $profile = ( new ReflectionClass( 'WPUF\UserDirectory\Api\User_Profile' ) )->newInstanceWithoutConstructor();

        wp_set_current_user( 0 );
        $this->assertFalse( $profile->editor_permissions_check() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertFalse( $profile->editor_permissions_check() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $this->assertTrue( $profile->editor_permissions_check() );
    }

    /**
     * The "User Contact Info" block shows a member's e-mail and phone only to
     * viewers allowed to see contact details (logged in by default), like
     * every other directory and profile path; the website stays public.
     */
    public function test_contact_info_block_hides_email_and_phone_from_visitors() {
        $member = self::factory()->user->create(
            [
                'role'       => 'subscriber',
                'user_email' => 'hidden-member@example.test',
                'user_url'   => 'https://member.example.test',
            ]
        );
        update_user_meta( $member, 'wpuf_profile_phone', '+1 555 0100' );

        // The block's own template, as Blocks::render_user_contact_info_block() includes it.
        $render = function () use ( $member ) {
            $user       = get_userdata( $member );
            $attributes = [ 'showFields' => [ 'all' ] ];
            ob_start();
            include WPUF_PRO_ROOT . '/modules/user-directory/templates/user-profile/blocks/user-contact-info.php';

            return (string) ob_get_clean();
        };

        wp_set_current_user( 0 );
        $visitor = $render();
        $this->assertStringNotContainsString( 'hidden-member@example.test', $visitor );
        $this->assertStringNotContainsString( '555 0100', $visitor );
        $this->assertStringContainsString( 'member.example.test', $visitor, 'the website stays' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertStringContainsString( 'hidden-member@example.test', $render(), 'logged-in viewers still see it' );
    }

    /**
     * A visitor cannot use a member's full e-mail address as a search key,
     * whatever fields the request asks for, so the directory is no "is this
     * address a member" lookup; a logged-in viewer still finds the member.
     */
    public function test_visitors_cannot_find_members_by_email() {
        $member = self::factory()->user->create(
            [
                'role'         => 'subscriber',
                'user_email'   => 'lookup-target@example.test',
                'display_name' => 'Plain Name',
            ]
        );

        $search = function ( array $how ) {
            $found = wpuf_ud_get_users( array_merge( [ 'search' => 'lookup-target@example.test', 'roles' => 'all' ], $how ) );

            return wp_list_pluck( (array) ( $found['users'] ?? [] ), 'ID' );
        };

        wp_set_current_user( 0 );
        $this->assertNotContains( $member, $search( [ 'searchable_fields' => [ 'user_email' ] ] ), 'asked for the e-mail column' );
        $this->assertNotContains( $member, $search( [ 'searchable_fields' => [ 'user_login', 'user_email', 'display_name' ] ] ), 'the default columns' );
        $this->assertNotContains( $member, $search( [ 'search_meta_field' => 'user_email' ] ), 'as a meta key' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertContains( $member, $search( [ 'searchable_fields' => [ 'user_email' ] ] ) );
    }

    /**
     * A search in a directory block keeps the pre-filters of that block: beside another block, from a
     * synced pattern, and when the request does not say which block it is.
     */
    public function test_a_block_search_keeps_the_pre_filters_of_its_block() {
        update_option( 'wpuf_ud_block_fields', [ 'zteam', 'zgone' ] );
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'post_content' => maybe_serialize( [ 'input_type' => 'select', 'template' => 'dropdown_field', 'name' => 'zteam', 'label' => 'Team', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ], 'is_meta' => 'yes' ] ) ] );

        add_role( 'zteam_role', 'Team', [ 'read' => true ] );

        foreach ( [ 'red' => 'Zred', 'blue' => 'Zblue' ] as $team => $name ) {
            update_user_meta( self::factory()->user->create( [ 'role' => 'zteam_role', 'display_name' => $name ] ), 'zteam', $team );
        }

        add_filter( 'wpuf_ud_user_query_args', 'wpuf_ud_apply_facet_filters', 30, 2 );
        wp_set_current_user( 0 );

        $attrs = function ( array $rows ) {
            return [ 'roles' => 'zteam_role', 'pre_filters' => $rows ];
        };
        $block = function ( array $attrs ) {
            return '<!-- wp:wpuf-ud/directory ' . wp_json_encode( $attrs ) . ' /-->';
        };
        $key   = function ( array $attrs ) {
            return wpuf_ud_block_key( [ 'blockName' => 'wpuf-ud/directory', 'attrs' => $attrs ] );
        };
        $total = function ( array $params ) {
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/search' );
            $request->set_query_params( $params + [ 'block_id' => 'wpuf-directory-1', 'roles' => 'zteam_role' ] );

            return (int) $this->bare( 'WPUF\UserDirectory\Api\User_Listing' )->get_users_search( $request )->get_data()['usercount'];
        };

        $all  = $attrs( [] );
        $red  = $attrs( [ [ 'field' => 'zteam', 'value' => 'red' ] ] );
        $gone = $attrs( [ [ 'field' => 'zgone', 'value' => 'red' ] ] );
        $page = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => $block( $all ) . $block( $red ) . $block( $gone ) ] );

        $this->assertSame( 2, $total( [ 'page_id' => $page, 'block_key' => $key( $all ) ] ) );
        $this->assertSame( 1, $total( [ 'page_id' => $page, 'block_key' => $key( $red ) ] ) );
        $this->assertSame( 0, $total( [ 'page_id' => $page, 'block_key' => $key( $gone ) ] ) );

        // Nothing says which block: one with pre-filters, also without the block's id.
        foreach ( [ [], [ 'block_key' => 'x' ], [ 'block_id' => '' ], [ 'block_key' => [ 'x' ] ] ] as $params ) {
            $this->assertSame( 1, $total( $params + [ 'page_id' => $page ] ) );
        }

        // From a synced pattern, alone on the page and beside a directory block.
        $pattern = self::factory()->post->create( [ 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_content' => $block( $gone ) ] );

        foreach ( [ '', $block( $all ) ] as $beside ) {
            $page = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => $beside . '<!-- wp:block {"ref":' . $pattern . '} /-->' ] );
            $this->assertSame( 0, $total( [ 'page_id' => $page, 'block_key' => $key( $gone ) ] ) );
        }

        // A page kept in a cache sends no key: the page's own pattern, not another one of the site.
        self::factory()->post->create( [ 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_content' => $block( $red ) ] );
        $page = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => '<!-- wp:block {"ref":' . $pattern . '} /-->' ] );
        $this->assertSame( 0, $total( [ 'page_id' => $page ] ) );

        // The same roles and filters: the design and the cards tell the blocks apart, WordPress' own class does not.
        $this->assertNotSame( $key( $all ), $key( $all + [ 'directory_layout' => 'table' ] ) );
        $this->assertSame( $key( $all ), $key( $all + [ 'className' => 'wp-elements-1' ] ) );
        $page = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => $block( $all ) . $block( [ 'max_item' => 1 ] + $all ) ] );
        $this->assertSame( 1, $total( [ 'page_id' => $page, 'block_key' => $key( [ 'max_item' => 1 ] + $all ) ] ) );
        $this->assertSame( 2, $total( [ 'page_id' => $page, 'block_key' => $key( $all ) ] ) );

        // The key does not tell the pre-filters.
        $this->assertMatchesRegularExpression( '/^[0-9a-f]{12}$/', $key( $red ) );
        remove_role( 'zteam_role' );
    }

    /**
     * Free text (a text field, a custom meta key) finds nobody in a directory block, whoever wrote it and wherever it
     * is asked: the list, the address, a search, a profile. For a saved directory see UserDirectoryProFiltersTest.
     */
    public function test_free_text_is_never_matched_in_a_block() {
        update_option( 'wpuf_ud_block_fields', [ 'zteam', 'zcity' ] );
        add_role( 'ztext_role', 'Text', [ 'read' => true ] );
        $ann = self::factory()->user->create( [ 'role' => 'ztext_role', 'display_name' => 'Zann' ] );
        $ben = self::factory()->user->create( [ 'role' => 'ztext_role', 'display_name' => 'Zben' ] );
        update_user_meta( $ann, 'zcity', 'Rome' );
        update_user_meta( $ben, 'zcity', 'Oslo' );
        add_filter( 'wpuf_ud_user_query_args', 'wpuf_ud_apply_facet_filters', 30, 2 );
        add_filter(
            'wpuf_ud_facet_catalog',
            function ( $catalog ) {
                return $catalog + [ 'zteam' => [ 'label' => 'Team', 'type' => 'select', 'choices' => [ 'red' => 'Red', 'blue' => 'Blue' ] ] ];
            }
        );
        delete_transient( 'wpuf_ud_facet_catalog' );
        update_user_meta( $ann, 'zteam', 'red' );

        $rule    = function ( $field, $value ) {
            return [ 'roles' => 'ztext_role', 'pre_filters' => [ [ 'field' => $field, 'value' => $value ] ] ];
        };
        $visitor = [ 'roles' => 'ztext_role', 'filter_fields' => [ 'zteam', [ 'field' => 'zcity', 'custom' => true, 'label' => 'City' ] ] ];
        $names   = function ( $html ) {
            return array_values( array_filter( [ 'Zann', 'Zben' ], function ( $name ) use ( $html ) { return false !== strpos( $html, $name ); } ) );
        };
        $list    = function ( array $attributes ) use ( $names ) {
            return $names( $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( $attributes + [ 'directory_layout' => 'table', 'table_columns' => [ 'display_name' ] ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) ) );
        };
        $search  = function ( array $attributes, array $params = [] ) {
            $page    = self::factory()->post->create( [ 'post_type' => 'page', 'post_author' => get_users( [ 'role' => 'administrator', 'fields' => 'ID' ] )[0], 'post_content' => '<!-- wp:wpuf-ud/directory ' . wp_json_encode( $attributes ) . ' /-->' ] );
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/search' );
            $request->set_query_params( $params + [ 'page_id' => $page, 'block_id' => 'wpuf-directory-1', 'roles' => 'ztext_role' ] );

            return (int) $this->bare( 'WPUF\UserDirectory\Api\User_Listing' )->get_users_search( $request )->get_data()['usercount'];
        };
        $profile = function ( array $attributes, $user ) {
            $_GET['id'] = (string) $user;
            $found      = $this->call( $this->bare( 'WPUF\UserDirectory\Blocks' ), 'get_profile_user_from_query', $attributes );
            unset( $_GET['id'] );

            return (bool) $found;
        };

        // An admin's block, an admin as the viewer and a visitor.
        foreach ( [ get_users( [ 'role' => 'administrator', 'fields' => 'ID' ] )[0], 0 ] as $viewer ) {
            wp_set_current_user( $viewer );
            $this->assertSame( [ [], 0, false ], [ $list( $rule( 'zcity', 'Rome' ) ), $search( $rule( 'zcity', 'Rome' ) ), $profile( $rule( 'zcity', 'Rome' ), $ann ) ], "text, viewer $viewer" );
            $this->assertSame( [ [ 'Zann' ], 1, true, false ], [ $list( $rule( 'zteam', 'red' ) ), $search( $rule( 'zteam', 'red' ) ), $profile( $rule( 'zteam', 'red' ), $ann ), $profile( $rule( 'zteam', 'red' ), $ben ) ], "choice, viewer $viewer" );

            // The visitor's own text is ignored, a choice is not.
            $_GET['facets'] = [ 'zcity' => 'Rome' ];
            $this->assertSame( [ 'Zann', 'Zben' ], $list( $visitor ) );
            $_GET['facets'] = [ 'zteam' => 'red' ];
            $this->assertSame( [ 'Zann' ], $list( $visitor ) );
            unset( $_GET['facets'] );
            $this->assertSame( [ 2, 1 ], [ $search( $visitor, [ 'facets' => [ 'zcity' => 'Rome' ] ] ), $search( $visitor, [ 'facets' => [ 'zteam' => 'red' ] ] ) ] );
        }

        // A field no administrator allowed for blocks (wpuf-pro#2111): a rule lists nobody, a filter is not there.
        update_option( 'wpuf_ud_block_fields', [] );
        $this->assertSame( [ [], 0, false ], [ $list( $rule( 'zteam', 'red' ) ), $search( $rule( 'zteam', 'red' ) ), $profile( $rule( 'zteam', 'red' ), $ann ) ] );
        $_GET['facets'] = [ 'zteam' => 'red' ];
        $this->assertSame( [ 'Zann', 'Zben' ], $list( $visitor ) );
        unset( $_GET['facets'] );
        $this->assertSame( [ [], [ 'wp_role', 'user_registered' ] ], [ array_keys( wpuf_ud_visitor_facets( $visitor + [ 'facet_text' => false ] ) ), array_keys( wpuf_ud_visitor_facets( [ 'filter_fields' => [ 'wp_role', 'user_registered' ], 'facet_text' => false ] ) ) ] );
        $this->assertSame( [ 'zteam', 'zcity' ], array_keys( wpuf_ud_visitor_facets( $visitor ) ), 'a saved directory is not asked' );
        update_option( 'wpuf_ud_block_fields', [ 'zteam', 'zcity' ] );

        // Files, posts and messages of a member open only when a directory lists them.
        $this->assertTrue( wpuf_ud_is_listed_member( $ann ) );

        foreach ( get_posts( [ 'post_type' => 'page', 'numberposts' => -1, 'fields' => 'ids', 's' => 'ztext_role' ] ) as $page ) {
            wp_delete_post( $page, true );
        }

        $search( $rule( 'zcity', 'Rome' ) );
        $this->assertFalse( wpuf_ud_is_listed_member( $ann ), 'only a text rule' );

        delete_transient( 'wpuf_ud_facet_catalog' );
        remove_role( 'ztext_role' );
    }

    /**
     * A block names a member field in the content of a page, which every author can write: it counts only when an
     * administrator allowed the field for blocks, a secret one never (wpuf-pro#2111).
     */
    public function test_a_block_uses_only_the_fields_an_administrator_allowed() {
        add_role( 'zfields_role', 'Fields', [ 'read' => true ] );
        $member = self::factory()->user->create( [ 'role' => 'zfields_role', 'display_name' => 'Zmember', 'first_name' => 'Zfirst' ] );
        self::factory()->user->create( [ 'role' => 'zfields_role', 'display_name' => 'Zother' ] );
        $file   = self::factory()->attachment->create_object( 'zfile.pdf', 0, [ 'post_mime_type' => 'application/pdf', 'post_title' => 'zfile', 'post_author' => $member ] );

        foreach ( [ 'zphone' => 'z-phone-1', 'zcity' => 'z-city-1', 'ztoken' => 'z-secret-1', '_zhidden' => 'z-secret-2', 'zpublic' => 'z-public-1', 'zdocs' => [ $file ], 'zfiles' => [ $file ] ] as $key => $value ) {
            update_user_meta( $member, $key, $value );
        }

        register_meta( 'user', 'zpublic', [ 'type' => 'string', 'single' => true, 'show_in_rest' => true ] );
        update_option( 'wpuf_ud_block_fields', [ 'zcity', 'zdocs', 'ztoken', '_zhidden' ] );
        $this->assertSame( [ 'zcity', 'zdocs', 'ztoken', '_zhidden' ], get_option( 'wpuf_ud_block_fields' ), 'also when a secret key got into the option' );

        $blocks = $this->bare( 'WPUF\UserDirectory\Blocks' );
        $author = self::factory()->user->create( [ 'role' => 'author' ] );
        $user   = get_userdata( $member );
        $shown  = function ( $render, $value ) {
            return array_values( array_filter( [ 'zphone', 'zcity', 'ztoken', '_zhidden', 'zpublic', 'first_name' ], function ( $key ) use ( $render, $value ) { return false !== strpos( $render( $key ), $value[ $key ] ); } ) );
        };
        $values = [ 'zphone' => 'z-phone-1', 'zcity' => 'z-city-1', 'ztoken' => 'z-secret-1', '_zhidden' => 'z-secret-2', 'zpublic' => 'z-public-1', 'first_name' => 'Zfirst' ];
        $search = function ( $key, $term, $content = '' ) use ( $author ) {
            $content = $content ? $content : '<!-- wp:wpuf-ud/directory ' . wp_json_encode( [ 'roles' => 'zfields_role', 'searchable_fields' => [ $key, 'display_name' ], 'available_sort_options' => [ $key ] ] ) . ' /-->';
            $page    = self::factory()->post->create( [ 'post_author' => $author, 'post_content' => $content ] );
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/search' );
            $request->set_query_params( [ 'page_id' => $page, 'block_id' => '[' === $content[0] ? 'shortcode_1' : 'wpuf-directory-1', 'roles' => 'zfields_role', 'search' => $term, 'search_by' => $key ] );

            return (int) $this->bare( 'WPUF\UserDirectory\Api\User_Listing' )->get_users_search( $request )->get_data()['usercount'];
        };

        foreach ( [ 0, $author ] as $viewer ) {
            wp_set_current_user( $viewer );

            $this->assertSame( [ 'zcity', 'zpublic', 'first_name' ], $shown( function ( $key ) use ( $blocks, $user ) { return $this->call( $blocks, 'render_user_custom_field_block', [ 'attrs' => [ 'metaFieldKey' => $key ] ], [ 'wpuf-ud/userObject' => $user ] ); }, $values ), 'Custom Field block' );
            $this->assertSame( [ 'zcity', 'zpublic', 'first_name' ], $shown( function ( $key ) use ( $blocks, $user ) { return $this->call( $blocks, 'render_table_cell', $user, $key ); }, $values ), 'column' );

            foreach ( [ 'zdocs' => true, 'zfiles' => false ] as $key => $expected ) {
                $html = $this->call( $blocks, 'render_user_files_block', [ 'attrs' => [ 'metaFieldKey' => $key ] ], [ 'wpuf-ud/userObject' => $user ] );
                $this->assertSame( $expected, false !== strpos( $html, 'zfile' ), "Files block, $key" );
            }

            $this->assertSame( [ 1, 0, 0, 0 ], [ $search( 'zcity', 'z-city' ), $search( 'zphone', 'z-phone' ), $search( 'ztoken', 'z-secret' ), $search( '_zhidden', 'z-secret' ) ], 'search' );
            $this->assertSame( [ 1, 0 ], [ $search( 'zcity', 'z-city', '[wpuf_user_listing roles="zfields_role" searchable_fields="zcity"]' ), $search( 'zphone', 'z-phone', '[wpuf_user_listing roles="zfields_role" searchable_fields="zphone" columns="zphone"]' ) ], 'shortcode' );
        }

        // Columns, search, sort and order of a block or a shortcode, where nothing or not everything is left.
        $clean = [ \WPUF\UserDirectory\BlockFields::class, 'clean' ];
        $this->assertSame( [ 'orderby' => 'id', 'searchable_fields' => [ 'user_login', 'zcity' ], 'available_sort_options' => [], 'table_columns' => [ 'display_name' ] ], $clean( [ 'orderby' => 'zphone', 'searchable_fields' => [ 'user_login', 'zphone', 'zcity' ], 'available_sort_options' => [ 'ztoken' ], 'table_columns' => [ 'zphone' ] ] ) );
        $this->assertSame( [ 'columns' => 'zcity', 'orderby' => 'zcity' ], $clean( [ 'columns' => 'zphone,zcity', 'orderby' => 'zcity' ] ) );

        remove_role( 'zfields_role' );
    }

    /**
     * After the update the pages of administrators and editors stay as they are: the fields their blocks name are allowed.
     */
    public function test_the_first_run_allows_the_fields_editors_already_use() {
        $page = function ( $role, $key, array $extra = [] ) {
            return self::factory()->post->create( $extra + [ 'post_type' => 'page', 'post_author' => self::factory()->user->create( [ 'role' => $role ] ), 'post_content' => '<!-- wp:group --><div><!-- wp:wpuf-ud/directory {"searchable_fields":["display_name","s' . $key . '"],"orderby":"o' . $key . '","filter_fields":["f' . $key . '","wp_role"],"pre_filters":[{"field":"r' . $key . '","value":"x"}]} --><!-- wp:wpuf-ud/custom-field {"metaFieldKey":"' . $key . '"} /--><!-- /wp:wpuf-ud/directory --></div><!-- /wp:group -->' ] );
        };

        $page( 'administrator', 'zadmin' );
        $page( 'editor', 'zeditor', [ 'post_type' => 'wp_block' ] );
        $page( 'administrator', 'zold_token' );
        $page( 'administrator', 'ztrash', [ 'post_status' => 'trash' ] );
        $page( 'author', 'zauthor' );
        self::factory()->post->create( [ 'post_author' => self::factory()->user->create( [ 'role' => 'administrator' ] ), 'post_content' => '[wpuf_user_listing' . "\n" . 'columns="display_name,zcolumn"]' ] );
        update_option( 'widget_block', [ 2 => [ 'content' => '<!-- wp:wpuf-ud/custom-field {"metaFieldKey":"zwidget"} /-->' ], '_multiwidget' => 1 ] );
        update_option( 'widget_text', [ 2 => [ 'text' => '[wpuf_user_listing searchable_fields="ztext"]' ] ] );
        // A guest's post through a form belongs to the default owner, often an administrator.
        update_post_meta( $page( 'administrator', 'zform' ), '_wpuf_form_id', 5 );

        delete_option( 'wpuf_ud_block_fields' );
        $keys = \WPUF\UserDirectory\BlockFields::all();
        sort( $keys );
        $this->assertSame( [ 'fzadmin', 'fzeditor', 'ozadmin', 'ozeditor', 'rzadmin', 'rzeditor', 'szadmin', 'szeditor', 'zadmin', 'zcolumn', 'zeditor', 'ztext', 'zwidget' ], $keys );

        // Once: what is written later needs an administrator's yes.
        $page( 'administrator', 'zlater' );
        $this->assertFalse( \WPUF\UserDirectory\BlockFields::allowed( 'zlater' ) );
    }

    /**
     * The list is a setting of WordPress: administrators only, and no secret key gets in.
     */
    public function test_only_administrators_allow_a_field() {
        ( $this->bare( 'WPUF\UserDirectory\BlockFields' ) )->register_setting();
        update_option( 'wpuf_ud_block_fields', [] );
        $save = function ( $role ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
            $request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
            $request->set_param( 'wpuf_ud_block_fields', [ 'zcity', 'session_tokens', '_zhidden', 'zapi_key', 'display_name', 'zcity' ] );

            return [ rest_do_request( $request )->get_status(), get_option( 'wpuf_ud_block_fields' ) ];
        };

        $this->assertSame( [ 403, [] ], $save( 'editor' ) );
        $this->assertSame( [ 200, [ 'zcity' ] ], $save( 'administrator' ) );
        $this->assertSame( [ 'zcity', 'zphone' ], \WPUF\UserDirectory\BlockFields::choices( [ 'zcity', 'zphone', 'session_tokens' ] ), 'an administrator picks from all' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $this->assertSame( [ 'zcity' ], \WPUF\UserDirectory\BlockFields::choices( [ 'zcity', 'zphone', 'session_tokens' ] ) );

        unregister_setting( 'wpuf_user_directory', 'wpuf_ud_block_fields' );
    }

    private function bare( $class ) {
        return ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
    }

    private function call( $object, $method, ...$args ) {
        $reflection = new ReflectionMethod( $object, $method );
        $reflection->setAccessible( true );

        return $reflection->invoke( $object, ...$args );
    }

    /**
     * A shortcode in a member's name or bio does not run when the page's shortcodes run over the
     * directory and profile blocks.
     */
    public function test_a_shortcode_in_a_members_data_does_not_run_in_the_blocks() {
        add_shortcode( 'wpuf_test_canary', fn() => 'CANARY_FIRED' );
        $member = get_userdata( self::factory()->user->create( [ 'role' => 'subscriber', 'display_name' => 'Ann [wpuf_test_canary]', 'description' => 'Bio [wpuf_test_canary]' ] ) );
        $blocks = $this->bare( 'WPUF\UserDirectory\Blocks' );

        foreach ( [ 'name', 'bio' ] as $name ) {
            $html = $this->call( $blocks, 'render_parsed_block_with_context', [ 'blockName' => 'wpuf-ud/' . $name, 'attrs' => [] ], [ 'wpuf-ud/userObject' => $member ] );
            $this->assertStringContainsString( 'wpuf_test_canary', $html, $name );
            $this->assertStringNotContainsString( 'CANARY_FIRED', do_shortcode( $html ), $name );
        }

        $table = $blocks->render_user_directory_block( [ 'directory_layout' => 'table', 'table_columns' => [ 'display_name' ], 'enable_search' => false ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) );
        $this->assertStringContainsString( 'wpuf_test_canary', $table );
        $this->assertStringNotContainsString( 'CANARY_FIRED', do_shortcode( $table ) );
        remove_shortcode( 'wpuf_test_canary' );
    }

    /**
     * A field with several values is one line of text, its label apart from it; an empty one is left out.
     */
    public function test_the_custom_field_block_shows_a_list_as_text() {
        update_option( 'wpuf_ud_block_fields', [ 'wpuf_skills' ] );
        $member = get_userdata( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $blocks = $this->bare( 'WPUF\UserDirectory\Blocks' );
        $text   = function ( $value ) use ( $member, $blocks ) {
            update_user_meta( $member->ID, 'wpuf_skills', $value );

            return trim( wp_strip_all_tags( $this->call( $blocks, 'render_parsed_block_with_context', [ 'blockName' => 'wpuf-ud/custom-field', 'attrs' => [ 'metaFieldKey' => 'wpuf_skills', 'fieldLabel' => 'Skills' ] ], [ 'wpuf-ud/userObject' => $member ] ) ) );
        };

        $this->assertSame( 'Skills: Medicine, Science', $text( [ 'Medicine', 'Science' ] ) );
        $this->assertSame( 'Skills: Main street 1, Dhaka', $text( [ 'street' => 'Main street 1', 'zip' => '', 'more' => [ 'city' => 'Dhaka' ] ] ) );
        $this->assertSame( 'Skills: Medicine', $text( 'Medicine' ) );
        $this->assertSame( '', $text( [ '', [] ] ) );
    }

    /**
     * The width and the font picked in the editor are on the block's wrapper; an unknown width is not.
     */
    public function test_the_directory_block_prints_its_width_and_font() {
        $open = function ( array $attributes ) {
            $html = $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( $attributes + [ 'directory_layout' => 'table', 'table_columns' => [ 'display_name' ], 'enable_search' => false ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) );

            return substr( $html, 0, (int) strpos( $html, '>' ) );
        };

        self::factory()->user->create();
        $this->assertStringContainsString( 'wp-block-wpuf-ud-directory', $open( [] ) );
        $this->assertStringNotContainsString( 'align', $open( [] ) );
        $this->assertStringContainsString( ' alignwide', $open( [ 'align' => 'wide' ] ) );
        $this->assertStringContainsString( ' alignfull', $open( [ 'align' => 'full' ] ) );
        $this->assertStringNotContainsString( 'align', $open( [ 'align' => 'left' ] ) );
        $this->assertStringContainsString( 'has-inter-font-family', $open( [ 'fontFamily' => 'inter' ] ) );
    }

    /**
     * The view switch closes the row of the search on the new UI; the classic UI keeps it on a line below.
     */
    public function test_the_view_switch_is_in_the_row_of_the_search_on_the_new_ui() {
        self::factory()->user->create();
        $row = function () {
            $html = $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( [ 'directory_layout' => 'roundGrids', 'enable_search' => true, 'enable_view_toggle' => true, 'default_view' => 'list', 'table_columns' => [ 'display_name' ] ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) );
            $page = new DOMDocument();
            @$page->loadHTML( '<?xml encoding="utf-8"?>' . $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- HTML5 tags.
            $find = new DOMXPath( $page );

            $this->assertSame( 1, $find->query( '//*[contains(@class,"wpuf-ud-view-switch")]' )->length );
            $this->assertSame( 1, $find->query( '//*[contains(@class,"wpuf-user-listing")]/*[contains(@class,"wpuf-user-list-container")]' )->length );

            return $find->query( '//*[contains(@class,"wpuf-user-directory-header")]//*[contains(@class,"wpuf-ud-view-switch")]' )->length;
        };

        $this->assertSame( 1, $row() );

        add_filter( 'wpuf_ui', fn() => 'classic' );
        $this->assertSame( 0, $row() );
    }

    /**
     * "Open the filter panel by default" opens the panel of the block on the new UI, and a form without
     * the chosen fields leaves the view switch in place.
     */
    public function test_the_filter_panel_of_the_block_opens_by_default() {
        update_option( 'wpuf_ud_block_fields', [ 'team' ] );
        self::factory()->user->create();
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'post_content' => maybe_serialize( [ 'input_type' => 'select', 'template' => 'dropdown_field', 'name' => 'team', 'label' => 'Team', 'is_meta' => 'yes', 'options' => [ 'red' => 'Red' ] ] ) ] );
        $html = function ( array $attributes ) use ( $form ) {
            return $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( $attributes + [ 'directory_layout' => 'roundGrids', 'enable_search' => false, 'enable_view_toggle' => true, 'default_view' => 'list', 'table_columns' => [ 'display_name' ], 'linked_form_id' => $form, 'filter_fields' => [ 'team' ] ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) );
        };

        $this->assertMatchesRegularExpression( '/wpuf-ud-facets-popover[^>]* hidden>/', $html( [] ) );
        $this->assertStringContainsString( 'aria-expanded="false"', $html( [] ) );

        $open = $html( [ 'filters_expanded' => true ] );
        $this->assertDoesNotMatchRegularExpression( '/wpuf-ud-facets-popover[^>]* hidden>/', $open );
        $this->assertStringContainsString( 'wpuf-ud-facets--open', $open );
        $this->assertStringContainsString( 'aria-expanded="true"', $open );

        $none = $html( [ 'filter_fields' => [ 'gone' ] ] );
        $this->assertStringNotContainsString( 'wpuf-ud-facets-trigger', $none );
        $this->assertStringContainsString( 'wpuf-ud-view-switch', $none );

        add_filter( 'wpuf_ui', fn() => 'classic' );
        $this->assertStringNotContainsString( 'wpuf-ud-facets--open', $html( [ 'filters_expanded' => true ] ) );
    }

    /**
     * Separate corners, split block spacing, shadow, typography and gradients of a group, columns,
     * column and profile are valid CSS (they were left out, printed "Array" or stopped the page).
     */
    public function test_the_wrapper_blocks_print_every_saved_style() {
        $blocks = $this->bare( 'WPUF\UserDirectory\Blocks' );
        $radius = [ 'topLeft' => '8px', 'topRight' => 'var:preset|spacing|20', 'bottomLeft' => '3px' ];

        foreach ( [ 'group', 'columns', 'column', 'profile' ] as $block ) {
            $html = function ( array $attributes ) use ( $blocks, $block ) {
                return $this->call( $blocks, "build_{$block}_block_wrapper_attributes", $attributes );
            };

            $this->assertStringContainsString( 'border-radius: 8px var(--wp--preset--spacing--20) 0 3px', $html( [ 'style' => [ 'border' => [ 'radius' => $radius ] ] ] ), $block );
            $this->assertStringContainsString( 'border-radius: 5px', $html( [ 'style' => [ 'border' => [ 'radius' => '5px' ] ] ] ), $block );
            $this->assertStringContainsString( 'gap: 10px var(--wp--preset--spacing--40)', $html( [ 'style' => [ 'spacing' => [ 'blockGap' => [ 'top' => '10px', 'left' => 'var:preset|spacing|40' ] ] ] ] ), $block );
            $this->assertStringContainsString( 'gap: var(--wp--style--block-gap, 0.5em) 20px', $html( [ 'style' => [ 'spacing' => [ 'blockGap' => [ 'left' => '20px' ] ] ] ] ), $block );
            $this->assertStringContainsString( 'gap: 0', $html( [ 'style' => [ 'spacing' => [ 'blockGap' => '0' ] ] ] ), $block );

            $look = $html( [ 'gradient' => 'sunset', 'fontSize' => 'large', 'style' => [ 'shadow' => 'var:preset|shadow|natural', 'typography' => [ 'lineHeight' => '1.8' ] ] ] );
            $this->assertStringContainsString( 'box-shadow: var(--wp--preset--shadow--natural)', $look, $block );
            $this->assertStringContainsString( 'line-height: 1.8', $look, $block );
            $this->assertStringContainsString( 'has-background has-sunset-gradient-background', $look, $block );
            $this->assertStringContainsString( 'has-large-font-size', $look, $block );
            $this->assertSame( 1, substr_count( $html( [ 'style' => [ 'color' => [ 'gradient' => 'linear-gradient(90deg,#f00,#00f)' ] ] ] ), 'linear-gradient(90deg,#f00,#00f)' ), $block );

            // Since WordPress 7.1 the editor saves a gradient of core blocks in `background`, before in `color`.
            foreach ( [ 'background', 'color' ] as $place ) {
                $preset = $html( [ 'style' => [ $place => [ 'gradient' => 'var:preset|gradient|vivid-cyan-blue-to-vivid-purple' ] ] ] );
                $this->assertStringContainsString( 'background: var(--wp--preset--gradient--vivid-cyan-blue-to-vivid-purple)', $preset, "$block $place" );
                $this->assertStringContainsString( 'background: linear-gradient(90deg,rgb(1,2,3),#00f)', $html( [ 'style' => [ $place => [ 'gradient' => 'linear-gradient(90deg,rgb(1,2,3),#00f)' ] ] ] ), "$block $place" );
            }

            $this->assertStringContainsString( 'has-border-color has-accent-border-color', $html( [ 'borderColor' => 'accent' ] ), $block );

            // The color pickers of the editor write rgb() and rgba().
            $picked = $html( [ 'style' => [ 'shadow' => '6px 6px 9px rgba(0,0,0,0.2)', 'color' => [ 'gradient' => 'linear-gradient(135deg,rgb(6,147,227) 0%,rgba(155,81,224,0.5) 100%)' ] ] ] );
            $this->assertStringContainsString( 'box-shadow: 6px 6px 9px rgba(0,0,0,0.2)', $picked, $block );
            $this->assertStringContainsString( 'linear-gradient(135deg,rgb(6,147,227) 0%,rgba(155,81,224,0.5) 100%)', $picked, $block );

            // Text that is no CSS value does not leave the attribute, and one value cannot bring other properties.
            $this->assertStringNotContainsString( 'fixed', $html( [ 'style' => [ 'shadow' => 'none;position:fixed', 'border' => [ 'radius' => '1px;position:fixed' ], 'typography' => [ 'fontSize' => '1px;position:fixed' ] ] ] ), $block );
            $this->assertStringNotContainsString( '<b', $html( [ 'style' => [ 'border' => [ 'radius' => [ 'topLeft' => '"><b>' ] ], 'spacing' => [ 'blockGap' => [ 'top' => '"><b>' ] ], 'typography' => [ 'fontSize' => '"><b>' ] ] ] ), $block );
            $this->assertStringNotContainsString( 'style=', $html( [ 'style' => [ 'border' => [ 'width' => [ 'top' => '1px' ] ], 'dimensions' => [ 'minHeight' => [ '1px' ] ] ] ] ), $block );
        }

        $this->assertStringContainsString( 'border-radius: 8px var(--wp--preset--spacing--20) 0 3px', wpuf_get_block_wrapper_attributes( [ 'style' => [ 'border' => [ 'radius' => $radius ] ] ], 'files' ) );
        $this->assertStringContainsString( 'background: var(--wp--preset--gradient--sunset)', wpuf_get_block_wrapper_attributes( [ 'gradient' => 'sunset' ], 'user-profile' ) );
        $this->assertStringContainsString( 'background: linear-gradient(#fff,#000)', wpuf_get_block_wrapper_attributes( [ 'style' => [ 'background' => [ 'gradient' => 'linear-gradient(#fff,#000)' ] ] ], 'user-profile' ) );
    }

    /**
     * A letter that matches nobody leaves the search and the view switch in place; a directory that is
     * empty by its own settings is only the message.
     */
    public function test_a_choice_that_matches_nobody_keeps_the_toolbar() {
        if ( ! function_exists( 'wpuf_ud_sanitize_az_letter' ) ) {
            $this->markTestSkipped( 'The letter index is not loaded.' );
        }

        self::factory()->user->create( [ 'role' => 'subscriber', 'display_name' => 'Ann' ] );
        $html = function ( array $attributes = [] ) {
            return $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( $attributes + [ 'roles' => 'subscriber', 'directory_layout' => 'roundGrids', 'enable_search' => true, 'enable_view_toggle' => true, 'az_index' => true, 'table_columns' => [ 'display_name' ] ], '', new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] ) );
        };

        $nobody = function ( $args ) {
            return [ 'include' => [ PHP_INT_MAX ] ] + $args;
        };

        add_filter( 'wpuf_ud_user_query_args', $nobody, 99 );
        $_GET['az_letter'] = 'Q';
        $none              = $html();
        unset( $_GET['az_letter'] );
        remove_filter( 'wpuf_ud_user_query_args', $nobody, 99 );

        foreach ( [ 'wpuf-ud-search-input', 'wpuf-ud-view-switch', 'wpuf-user-list-container', 'role="list"', 'No users found.', 'Try adjusting your search or filter' ] as $part ) {
            $this->assertStringContainsString( $part, $none );
        }

        // Always a place for the page links: the script shows them after the choice is taken back.
        $this->assertMatchesRegularExpression( '/wpuf-ud-pagination"[^>]*><\/div>/', $none );
        $this->assertSame( 1, substr_count( $html(), 'wpuf-ud-pagination"' ) );
        self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $this->assertSame( 1, substr_count( $html( [ 'users_per_page' => 1, 'per_page' => 1, 'max_item_per_page' => 1 ] ), 'wpuf-ud-pagination"' ) );

        $empty = $html( [ 'roles' => 'wpuf_no_such_role' ] );
        $this->assertStringContainsString( 'No users found.', $empty );
        $this->assertStringNotContainsString( 'wpuf-ud-search-input', $empty );
    }

    /**
     * Lists in the address where one value is expected are no choice: no error, no warning.
     */
    public function test_lists_in_the_address_are_not_a_choice() {
        if ( ! function_exists( 'wpuf_ud_get_active_tag_slug' ) ) {
            require_once WPUF_PRO_ROOT . '/modules/user-directory/functions/tags.php';
        }

        $_GET['wpuf_tag'] = [ 'x' ];
        $this->assertSame( '', wpuf_ud_get_active_tag_slug() );
        unset( $_GET['wpuf_tag'] );
        set_query_var( 'wpuf_user_tag', [ 'x' ] );
        $this->assertSame( '', wpuf_ud_get_active_tag_slug() );
        set_query_var( 'wpuf_user_tag', 'Night Owl' );
        $this->assertSame( 'night-owl', wpuf_ud_get_active_tag_slug() );
        set_query_var( 'wpuf_user_tag', '' );

        $this->assertSame( [ 'team' => [ 'red' ], 'city' => 'Rome' ], wpuf_ud_sanitize_facets( [ 'team' => [ 'red', '' ], 'bad' => [ 'a' => [ 'b' => '1' ] ], 'city' => 'Rome' ] ) );
    }

    /**
     * The table shows a phone number only to viewers allowed to see contact details, as the e-mail.
     */
    public function test_the_block_table_hides_the_phone_from_visitors() {
        $member = get_userdata( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        update_user_meta( $member->ID, 'wpuf_profile_phone', '+1 555 0100' );
        update_option( 'wpuf_ud_block_fields', [ 'wpuf_profile_phone' ] );
        $blocks = $this->bare( 'WPUF\UserDirectory\Blocks' );

        wp_set_current_user( 0 );
        $this->assertStringNotContainsString( '555 0100', $this->call( $blocks, 'render_table_cell', $member, 'wpuf_profile_phone' ) );
        wp_set_current_user( $member->ID );
        $this->assertStringContainsString( '555 0100', $this->call( $blocks, 'render_table_cell', $member, 'wpuf_profile_phone' ) );
    }

    /**
     * The editor gives a user to the parts of a block by context: one saved as an attribute puts a
     * login name and an e-mail address into the page.
     */
    public function test_no_block_saves_a_user_in_the_page() {
        foreach ( glob( WPUF_PRO_ROOT . '/modules/user-directory/src/js/blocks/*/block.json' ) as $file ) {
            $block = json_decode( file_get_contents( $file ), true );

            $this->assertSame( [], array_intersect( [ 'user', 'userObject' ], array_keys( $block['attributes'] ?? [] ) ), $block['name'] );
        }
    }

    public function test_the_block_list_sorted_by_a_field_keeps_members_without_a_value() {
        $ids = self::factory()->user->create_many( 3, [ 'role' => 'author' ] );

        add_user_meta( $ids[0], 'wpuf_team', 'delta' );
        add_user_meta( $ids[1], 'wpuf_team', 'bravo' );

        $result = wpuf_ud_get_users(
            [
                'roles'        => [ 'author' ],
                'orderby'      => 'wpuf_team',
                'order'        => 'asc',
                'directory_id' => 1,
            ]
        );

        $this->assertSame( [ $ids[1], $ids[0], $ids[2] ], wp_list_pluck( $result['users'], 'ID' ) );
        $this->assertSame( 3, $result['total'] );
    }

    /**
     * `?search_by=` and `?orderby=` take only the fields the directory offers: no test of a hidden value.
     */
    public function test_the_page_address_cannot_search_or_sort_by_a_hidden_field() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        update_user_meta( $member, 'secret_code', 'zq81' );
        $seen = [];
        add_filter(
            'wpuf_ud_user_query_args',
            function ( $args ) use ( &$seen ) {
                $seen[] = $args;

                return $args;
            }
        );
        wp_set_current_user( 0 );

        require_once WPUF_PRO_ROOT . '/modules/user-directory/includes/ShortCode.php';
        $shortcode = $this->bare( 'WPUF\UserDirectory\ShortCode' );
        $atts      = $this->call( $shortcode, 'parse_attributes', [] );

        $_GET = [ 'search' => 'zq81', 'search_by' => 'secret_code' ];
        $this->call( $shortcode, 'prepare_template_data', $atts, 'x' );
        $this->assertStringNotContainsString( 'secret_code', wp_json_encode( $seen ) );

        $_GET = [ 'search' => 'zq81', 'search_by' => 'first_name' ];
        $this->call( $shortcode, 'prepare_template_data', $atts, 'x' );
        $this->assertStringContainsString( 'first_name', wp_json_encode( $seen ), 'an offered field still works' );

        $seen  = [];
        $block = new WP_Block( [ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ] );

        foreach ( [ 'secret_code' => false, 'user_email' => false, 'display_name' => true ] as $orderby => $allowed ) {
            $_GET = [ 'orderby' => $orderby ];
            $seen = [];
            $this->bare( 'WPUF\UserDirectory\Blocks' )->render_user_directory_block( [ 'enable_search' => false ], '', $block );
            $this->assertSame( $allowed, false !== strpos( wp_json_encode( $seen[0] ), $orderby ), $orderby );
        }

        $_GET = [];
    }

    /**
     * The first render of a profile lists only comments on published posts without a password, as its tabs route does.
     */
    public function test_profile_comments_leave_out_private_and_password_posts() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        foreach ( [ 'open' => [], 'private' => [ 'post_status' => 'private' ], 'locked' => [ 'post_password' => 'x' ] ] as $name => $post ) {
            self::factory()->comment->create( [ 'comment_post_ID' => self::factory()->post->create( $post ), 'user_id' => $member, 'comment_content' => 'on-' . $name, 'comment_approved' => 1 ] );
        }

        wp_set_current_user( 0 );
        $html = $this->call( $this->bare( 'WPUF\UserDirectory\Blocks' ), 'render_parsed_block_with_context', [ 'blockName' => 'wpuf-ud/tabs', 'attrs' => [ 'enabledTabs' => [ 'comments' ] ] ], [ 'wpuf-ud/userObject' => get_userdata( $member ) ] );

        $this->assertStringContainsString( 'on-open', $html );
        $this->assertStringNotContainsString( 'on-private', $html );
        $this->assertStringNotContainsString( 'on-locked', $html );
    }
}
