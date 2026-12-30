<?php
/**
 * Pro's A-Z index, faceted filter and member tags on the React directory
 * (DirectoryFilters, MemberTags): the settings the screen may save, the
 * member query (letter, pre-filters, facets, tag) and the tag rules (pending
 * tags, the member's own visibility, the directory override), as the classic
 * directory applies them.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Platform\UserDirectory\DirectoryFilters;
use WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberTags;

class UserDirectoryProFiltersTest extends WP_UnitTestCase {

    private static $form;
    private static $users = [];
    private static $tags  = [];

    public static function wpSetUpBeforeClass( $factory ) {
        // The suite does not switch Pro modules on; load the module helpers the classes reuse.
        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/' : '';

        if ( ! $module || ! class_exists( DirectoryFilters::class ) || ! file_exists( $module . 'functions/users.php' ) ) {
            return;
        }

        foreach ( [ 'includes/Admin/FieldPrivacy.php' => 'WPUF\UserDirectory\Admin\FieldPrivacy', 'includes/FieldVisibility.php' => 'WPUF\UserDirectory\FieldVisibility', 'includes/Tags.php' => 'WPUF\UserDirectory\Tags' ] as $file => $class ) {
            if ( ! class_exists( $class ) ) {
                require_once $module . $file;
            }
        }

        foreach ( [ 'wpuf_ud_get_facet_catalog' => 'functions/users.php', 'wpuf_ud_get_visible_user_tags' => 'functions/tags.php' ] as $function => $file ) {
            if ( ! function_exists( $function ) ) {
                require_once $module . $file;
            }
        }

        register_taxonomy( 'wpuf_user_tag', 'user', [ 'hierarchical' => true ] );

        self::$form = $factory->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish', 'post_title' => 'Members form' ] );

        $fields = [
            [ 'input_type' => 'select', 'template' => 'dropdown_field', 'name' => 'team', 'label' => 'Team', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ] ],
            [ 'input_type' => 'checkbox', 'template' => 'checkbox_field', 'name' => 'skills', 'label' => 'Skills', 'options' => [ 'php' => 'PHP', 'js' => 'JS' ] ],
            [ 'input_type' => 'numeric_text', 'template' => 'numeric_text_field', 'name' => 'age', 'label' => 'Age' ],
            [ 'input_type' => 'text', 'template' => 'text_field', 'name' => 'city', 'label' => 'City' ],
        ];

        foreach ( $fields as $i => $field ) {
            $factory->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => self::$form, 'post_status' => 'publish', 'menu_order' => $i, 'post_content' => maybe_serialize( $field + [ 'is_meta' => 'yes' ] ) ] );
        }

        foreach ( [ 'alice' => [ 'Alice Ray', 'red', 'php | js', 30 ], 'bob' => [ 'Bob Stone', 'blue', 'php', 41 ], 'amy' => [ 'Amy Lin', 'blue', 'js', 25 ] ] as $login => $data ) {
            self::$users[ $login ] = $factory->user->create( [ 'role' => 'subscriber', 'user_login' => $login, 'display_name' => $data[0] ] );
            update_user_meta( self::$users[ $login ], 'team', $data[1] );
            update_user_meta( self::$users[ $login ], 'skills', $data[2] );
            update_user_meta( self::$users[ $login ], 'age', $data[3] );
        }

        $group             = wp_insert_term( 'Languages', 'wpuf_user_tag' );
        self::$tags['grp'] = (int) $group['term_id'];

        foreach ( [ 'go', 'rust' ] as $slug ) {
            $term                = wp_insert_term( ucfirst( $slug ), 'wpuf_user_tag', [ 'parent' => self::$tags['grp'] ] );
            self::$tags[ $slug ] = (int) $term['term_id'];
        }

        update_term_meta( self::$tags['rust'], 'wpuf_tag_status', 'pending' );
        wp_set_object_terms( self::$users['alice'], [ self::$tags['go'], self::$tags['rust'] ], 'wpuf_user_tag' );
        wp_set_object_terms( self::$users['bob'], [ self::$tags['go'] ], 'wpuf_user_tag' );
        update_user_meta( self::$users['bob'], 'wpuf_user_tags_visibility', 'logged_in' );
    }

    public function set_up() {
        parent::set_up();

        if ( ! self::$form ) {
            $this->markTestSkipped( 'A-Z index, faceted filter and member tags are WP User Frontend Pro (User Directory)' );
        }

        wp_set_current_user( 0 );

        // The module hooks its A-Z name-column constraint here; the suite restores hooks after each test.
        add_action( 'pre_user_query', 'wpuf_ud_az_pre_user_query' );
    }

    /**
     * Directory settings with the faceted filter on the fields of the test form.
     *
     * @param array $settings Overrides
     *
     * @return array
     */
    private function settings( array $settings = [] ) {
        return array_merge(
            [
                'roles'          => [ 'all' ],
                'az_index'       => true,
                'az_index_by'    => 'display_name',
                'filter_fields'  => [ 'team', 'skills', 'age' ],
                'pre_filters'    => [],
            ],
            $settings
        );
    }

    /**
     * Logins the member query returns for the settings and visitor query.
     *
     * @param array $settings Settings
     * @param array $query    Visitor's query
     *
     * @return string[]
     */
    private function logins( array $settings, array $query ) {
        $args = ( new DirectoryFilters() )->query( [ 'include' => array_values( self::$users ) ], $settings, $query );
        $args = ( new MemberTags() )->query( $args, $settings, $query );
        $list = wp_list_pluck( ( new WP_User_Query( $args + [ 'orderby' => 'login', 'order' => 'ASC' ] ) )->get_results(), 'user_login' );

        return $list;
    }

    public function test_settings_are_kept_to_the_allowed_values() {
        $out = ( new DirectoryFilters() )->sanitize(
            [],
            [
                'az_index'         => 'yes',
                'az_index_by'      => 'user_email',
                'filter_fields'    => [ 'team', 'city', 'nope', [ 'field' => 'age' ], 'team' ],
                'pre_filters'      => [ [ 'field' => 'team', 'value' => 'blue' ], [ 'field' => 'team', 'value' => 'green' ], [ 'field' => 'city', 'value' => 'x', 'match' => 'contains' ], [ 'field' => 'age', 'value' => '18-', 'match' => 'contains' ] ],
                'show_copy_link'   => '0',
                'filters_expanded' => 'true',
            ],
            []
        );

        $this->assertTrue( $out['az_index'] );
        $this->assertSame( 'display_name', $out['az_index_by'] );
        $this->assertSame( [ 'team', 'city', 'age' ], $out['filter_fields'] );
        $this->assertSame( [ [ 'field' => 'team', 'value' => 'blue' ], [ 'field' => 'team', 'value' => 'green' ], [ 'field' => 'city', 'value' => 'x', 'match' => 'contains' ], [ 'field' => 'age', 'value' => '18-' ] ], $out['pre_filters'] );
        $this->assertFalse( $out['show_copy_link'] );
        $this->assertTrue( $out['filters_expanded'] );
        // Only what the screen sends is touched.
        $this->assertSame( [ 'az_index' => false ], ( new DirectoryFilters() )->sanitize( [], [ 'az_index' => false ], [ 'filter_fields' => [ 'team' ] ] ) );

        $tags = ( new MemberTags() )->sanitize( [], [ 'show_member_tags' => 'false', 'tag_visibility_override' => 'admins' ] );
        $this->assertFalse( $tags['show_member_tags'] );
        $this->assertSame( 'everyone', $tags['tag_visibility_override'] );
    }

    public function test_letter_facets_and_pre_filters_narrow_the_members() {
        $this->assertSame( [ 'alice', 'amy' ], $this->logins( $this->settings(), [ 'az_letter' => 'A' ] ) );
        // The bar off: a letter in the URL does nothing.
        $this->assertSame( [ 'alice', 'amy', 'bob' ], $this->logins( $this->settings( [ 'az_index' => false ] ), [ 'az_letter' => 'A' ] ) );
        $this->assertSame( [ 'amy', 'bob' ], $this->logins( $this->settings(), [ 'facets' => [ 'team' => 'blue' ] ] ) );
        // Multiselect: any of the picked values (both WPUF storage forms).
        $this->assertSame( [ 'alice', 'amy' ], $this->logins( $this->settings(), [ 'facets' => [ 'skills' => [ 'js' ] ] ] ) );
        $this->assertSame( [ 'bob' ], $this->logins( $this->settings(), [ 'facets' => [ 'age' => '40-' ] ] ) );
        // Pre-filters always apply, with everything else.
        $settings = $this->settings( [ 'pre_filters' => [ [ 'field' => 'team', 'value' => 'blue' ] ] ] );
        $this->assertSame( [ 'amy', 'bob' ], $this->logins( $settings, [] ) );
        $this->assertSame( [ 'amy' ], $this->logins( $settings, [ 'az_letter' => 'A' ] ) );
    }

    public function test_a_pre_filter_that_lost_its_form_field_never_lists_everybody() {
        $rows = function ( $field, $value ) {
            return $this->settings( [ 'pre_filters' => [ [ 'field' => $field, 'value' => $value ] ] ] );
        };

        $this->assertSame( [], $this->logins( $rows( 'gone', 'blue' ), [] ) );
        $this->assertSame( [], $this->logins( $rows( 'gone', 'blue' ), [ 'facets' => [ 'team' => 'red' ] ] ) );
        // The members who still hold the value of a deleted field, nobody else.
        update_user_meta( self::$users['bob'], 'gone', 'blue' );
        update_user_meta( self::$users['amy'], 'gone', 'blueish' );
        $this->assertSame( [ 'bob' ], $this->logins( $rows( 'gone', 'blue' ), [] ) );
        // A choice taken out of the form still means the members who hold it.
        update_user_meta( self::$users['amy'], 'team', 'green' );
        $this->assertSame( [ 'amy' ], $this->logins( $rows( 'team', 'green' ), [] ) );
        $this->assertSame( [], $this->logins( $rows( 'team', 'black' ), [] ) );
        // A row without a value is not finished: no filter yet.
        $this->assertCount( 3, $this->logins( $rows( 'team', '' ), [] ) );
        // A key that may not be matched lists nobody.
        $this->assertSame( [], $this->logins( $rows( 'wp_capabilities', 'subscriber' ), [] ) );

        // Saving the directory again does not drop a saved row, only the admin does.
        $stored = $rows( 'team', 'black' );
        $save   = function ( array $input, array $stored ) {
            return ( new DirectoryFilters() )->sanitize( [], $input, $stored );
        };

        $this->assertSame( $stored['pre_filters'], $save( $stored, $stored )['pre_filters'] );
        $this->assertSame( [], $save( [ 'pre_filters' => [] ] + $stored, $stored )['pre_filters'] );
        $this->assertSame( $stored['pre_filters'], $save( $stored, [] )['pre_filters'] );
    }

    /**
     * One list of the fields of every registration form (#1582): no form is linked.
     */
    public function test_the_fields_come_from_every_form_of_the_site() {
        $form = function ( array $fields, $status = 'publish', $type = 'wpuf_profile' ) {
            $id = self::factory()->post->create( [ 'post_type' => $type, 'post_status' => $status ] );

            foreach ( $fields as $i => $field ) {
                self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $id, 'post_status' => 'publish', 'menu_order' => $i, 'post_content' => maybe_serialize( $field + [ 'is_meta' => 'yes' ] ) ] );
            }

            return $id;
        };
        $select = [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'X' ];

        $form(
            [
                [ 'name' => 'team', 'options' => [ 'green' => 'Green', 'red' => 'Other label' ] ] + $select,
                [ 'input_type' => 'text', 'template' => 'text_field', 'name' => 'skills', 'label' => 'Skills as text' ],
                [ 'input_type' => 'column_field', 'template' => 'column_field', 'name' => 'cols', 'inner_fields' => [ 'column-1' => [ [ 'name' => 'inside', 'options' => [ 'a' => 'A' ] ] + $select ], 'column-2' => [] ] ],
                [ 'input_type' => 'country_list', 'template' => 'country_list_field', 'name' => 'land', 'label' => 'Country' ],
                [ 'input_type' => 'country_list', 'template' => 'phone_field', 'name' => 'work_phone', 'label' => 'Phone' ],
                [ 'input_type' => 'text', 'template' => 'math_captcha', 'name' => 'math', 'label' => 'Captcha' ],
                [ 'input_type' => 'email', 'template' => 'email_address', 'name' => 'work_mail', 'label' => 'Mail' ],
                [ 'input_type' => 'password', 'template' => 'password', 'name' => 'password', 'label' => 'Password' ],
                [ 'input_type' => 'text', 'template' => 'text_field', 'name' => 'user_login', 'label' => 'Login' ],
                [ 'input_type' => 'text', 'template' => 'text_field', 'name' => 'api_token', 'label' => 'Token' ],
            ]
        );
        $form( [ [ 'name' => 'draft_only', 'options' => [ 'a' => 'A' ] ] + $select ], 'draft' );
        $form( [ [ 'name' => 'of_a_post', 'options' => [ 'a' => 'A' ] ] + $select ], 'publish', 'wpuf_forms' );

        $catalog = wpuf_ud_get_facet_catalog();

        // The choices of both forms, the label of the first; two types make it text.
        $this->assertSame( [ 'red' => 'Red', 'blue' => 'Blue', 'green' => 'Green' ], $catalog['team']['choices'] );
        $this->assertSame( [ 'text', [] ], [ $catalog['skills']['type'], $catalog['skills']['choices'] ] );
        $this->assertSame( 'text', $catalog['city']['type'] );
        $this->assertSame( [ 'a' => 'A' ], $catalog['inside']['choices'] );
        $this->assertSame( 'Bangladesh', $catalog['land']['choices']['BD'] );
        $this->assertArrayHasKey( 'subscriber', $catalog['wp_role']['choices'] );
        $this->assertSame( 'date', $catalog['user_registered']['type'] );
        $this->assertSame( [], array_intersect( [ 'work_phone', 'math', 'work_mail', 'password', 'user_login', 'api_token', 'draft_only', 'of_a_post', 'cols' ], array_keys( $catalog ) ) );
        $this->assertSame( array_keys( $catalog ), wp_list_pluck( ( new DirectoryFilters() )->options( [] )['facet_fields'], 'key' ) );
    }

    public function test_members_are_filtered_by_role_registration_date_and_text() {
        $settings = $this->settings( [ 'filter_fields' => [ 'wp_role', 'user_registered', 'city', [ 'field' => 'crm_score', 'custom' => true, 'label' => 'Score' ] ] ] );
        update_user_meta( self::$users['bob'], 'city', 'New Rome' );
        update_user_meta( self::$users['amy'], 'city', 'Paris' );
        update_user_meta( self::$users['amy'], 'crm_score', 'A 100%' );
        wp_update_user( [ 'ID' => self::$users['alice'], 'user_registered' => '2020-05-01 10:00:00' ] );
        get_userdata( self::$users['bob'] )->add_role( 'editor' );

        $with = function ( array $facets, array $more = [] ) use ( $settings ) {
            return $this->logins( $more + $settings, [ 'facets' => $facets ] );
        };

        $this->assertSame( [ 'bob' ], $with( [ 'wp_role' => [ 'editor' ] ] ) );
        $this->assertSame( [ 'alice', 'amy', 'bob' ], $with( [ 'wp_role' => [ 'editor', 'subscriber' ] ] ) );
        $this->assertSame( [ 'alice' ], $with( [ 'user_registered' => '2020-05-01:2020-05-01' ] ) );
        $this->assertSame( [ 'amy', 'bob' ], $with( [ 'user_registered' => '2020-05-02:' ] ) );
        $this->assertSame( [ 'bob' ], $with( [ 'city' => 'rome' ] ) );
        $this->assertSame( [ 'amy' ], $with( [ 'crm_score' => '100%' ] ) );
        $this->assertSame( [], $with( [ 'crm_score' => '1%0' ] ) );

        // The admin's rows: the whole text, or a part of it.
        $row = function ( $value, $match = '' ) use ( $with ) {
            return $with( [], [ 'pre_filters' => [ [ 'field' => 'city', 'value' => $value ] + ( $match ? [ 'match' => $match ] : [] ) ] ] );
        };
        $this->assertSame( [], $row( 'rome' ) );
        $this->assertSame( [ 'bob' ], $row( 'new rome' ) );
        $this->assertSame( [ 'bob' ], $row( 'rome', 'contains' ) );

        // The day is the site's: 23:30 in New York is the next day in GMT.
        update_option( 'timezone_string', 'America/New_York' );
        wp_update_user( [ 'ID' => self::$users['alice'], 'user_registered' => '2020-05-02 03:30:00' ] );
        $this->assertSame( [ 'alice' ], $with( [ 'user_registered' => '2020-05-01:2020-05-01' ] ) );
    }

    /**
     * The admin decides which options a visitor sees in a filter, and in which order the filters are.
     */
    public function test_visitors_get_only_the_options_the_admin_allows() {
        $fields   = [ 'age', [ 'field' => 'team', 'choices' => [ 'blue', 'nope' ] ], 'skills' ];
        $settings = $this->settings( [ 'filter_fields' => ( new DirectoryFilters() )->sanitize( [], [ 'filter_fields' => $fields ], [] )['filter_fields'] ] );

        $this->assertSame( [ 'age', [ 'field' => 'team', 'choices' => [ 'blue' ] ], 'skills' ], $settings['filter_fields'] );
        $this->assertSame( [ 'age', 'team', 'skills' ], array_keys( wpuf_ud_visitor_facets( $settings ) ) );
        $this->assertSame( [ 'blue' => 'Blue' ], wpuf_ud_visitor_facets( $settings )['team']['choices'] );

        // An option that is not allowed is refused, wherever it is asked.
        $filters = new DirectoryFilters();
        $this->assertSame( [], $filters->facets( [ 'team' => 'red' ], $settings ) );
        $this->assertSame( [ 'team' => 'blue' ], $filters->facets( [ 'team' => 'blue' ], $settings ) );
        $this->assertSame( [ 'alice', 'amy', 'bob' ], $this->logins( $settings, [ 'facets' => [ 'team' => 'red' ] ] ) );
        $this->assertSame( [ 'team' => [ 'blue' ], 'skills' => [ 'php', 'js' ] ], wpuf_ud_get_facet_available_options( $settings ) );

        // Every option is stored as the key alone, so options added later are offered; none hides the filter.
        $save = function ( $entry ) use ( $filters ) {
            return $filters->sanitize( [], [ 'filter_fields' => [ $entry ] ], [] )['filter_fields'];
        };
        $this->assertSame( [ 'team' ], $save( [ 'field' => 'team', 'choices' => [ 'blue', 'red' ] ] ) );
        $this->assertSame( [], wpuf_ud_visitor_facets( [ 'filter_fields' => $save( [ 'field' => 'team', 'choices' => [] ] ) ] ) );

        // Only the roles the directory lists.
        $roles = wpuf_ud_visitor_facets( [ 'roles' => [ 'subscriber', 'editor' ], 'filter_fields' => [ 'wp_role' ] ] );
        $this->assertEqualsCanonicalizing( [ 'subscriber', 'editor' ], array_keys( $roles['wp_role']['choices'] ) );
    }

    /**
     * A filter walks the users table as a search does, and a text filter tries values: the same limit for both.
     */
    public function test_filtering_counts_for_the_limit_of_searches() {
        // The free module registers the post type on a normal request.
        if ( ! post_type_exists( 'wpuf_user_listing' ) ) {
            register_post_type( 'wpuf_user_listing', [ 'public' => false ] );
        }

        do_action( 'rest_api_init' );
        $asked = [];
        add_filter(
            'wpuf_rate_limit',
            function ( $limit, $key ) use ( &$asked ) {
                $asked[] = $key;

                return $limit;
            },
            10,
            2
        );
        $directory = self::factory()->post->create( [ 'post_type' => 'wpuf_user_listing', 'post_status' => 'publish', 'post_content' => wp_slash( wp_json_encode( $this->settings() ) ) ] );
        $get       = function ( array $params ) use ( $directory, &$asked ) {
            $asked   = [];
            $request = new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members" );
            $request->set_query_params( $params );
            $this->assertSame( 200, rest_do_request( $request )->get_status() );

            return $asked;
        };

        $this->assertSame( [ 'ud_search' ], $get( [ 'search' => 'Ray' ] ) );
        $this->assertSame( [ 'ud_search' ], $get( [ 'facets' => [ 'team' => 'red' ] ] ) );
        $this->assertSame( [], $get( [] ) );
    }

    /**
     * A rule that vanishes on save would list everybody.
     */
    public function test_a_rule_is_never_dropped_because_of_its_value() {
        $save = function ( $field, $value ) {
            return ( new DirectoryFilters() )->sanitize( [], [ 'pre_filters' => [ [ 'field' => $field, 'value' => $value ] ] ], [] )['pre_filters'];
        };
        add_filter(
            'wpuf_ud_facet_catalog',
            function ( $catalog ) {
                $catalog['skills']['choices'] += [ 'Sales, EU' => 'Sales, EU' ];

                return $catalog;
            }
        );
        update_user_meta( self::$users['amy'], 'skills', 'php | Sales, EU' );

        $rows = $save( 'skills', [ 'Sales, EU' ] );
        $this->assertSame( [ [ 'field' => 'skills', 'value' => [ 'Sales, EU' ] ] ], $rows );
        $this->assertSame( [ 'amy' ], $this->logins( $this->settings( [ 'pre_filters' => $rows ] ), [] ) );
        $this->assertSame( 'php,js', $save( 'skills', [ 'php', 'js' ] )[0]['value'] );

        $this->assertSame( '1.5-3', $save( 'age', '1.5-3' )[0]['value'] );
        $this->assertSame( 'gone', $save( 'team', 'gone' )[0]['value'] );
        $this->assertSame( [ [], [], [] ], [ $save( 'team', '' ), $save( 'age', '-' ), $save( 'skills', [] ) ] );
    }

    public function test_custom_keys_are_never_internal_or_secret() {
        foreach ( [ 'session_tokens', 'wp_capabilities', 'wp_2_user_level', '_billing', '_wpuf_pack', 'user_pass', 'my_password', 'pass', 'reset_token', 'api_key', 'user_activation_key', 'wpuf_2fa', 'last_ip', 'ip_address', 'user_analytics_info', 'tfa_priv_key_64', 'totp_key', 'backup_codes', 'auth_key', 'access_key', 'sessions', 'ipaddress', 'md5hash', 'security_answer', 'pin_code', 'verification_code', 'credentials', 'wc_session', 'bank_account', 'ssn', 'user_email', 'a b', "x' OR 1", '' ] as $key ) {
            $this->assertNull( wpuf_ud_text_facet( $key ), $key );
            $this->assertSame( [], ( new DirectoryFilters() )->sanitize( [], [ 'filter_fields' => [ [ 'field' => $key, 'custom' => true ] ], 'pre_filters' => [ [ 'field' => $key, 'value' => 'x' ] ] ], [] )['filter_fields'], $key );
        }

        foreach ( [ 'crm_score', 'billing_city', 'ship', 'compass', 'zip', 'keyword', 'hashtag', 'preferred_session', 'shipping', 'member-level' ] as $key ) {
            $this->assertNotNull( wpuf_ud_text_facet( $key ), $key );
        }

        // Without the mark of the admin a key no form has is no visitor filter.
        $this->assertSame( [], wpuf_ud_visitor_facets( [ 'filter_fields' => [ 'crm_score' ] ] ) );
        $this->assertSame( 'Score', wpuf_ud_visitor_facets( [ 'filter_fields' => [ [ 'field' => 'crm_score', 'custom' => true, 'label' => 'Score' ] ] ] )['crm_score']['label'] );
    }

    /**
     * A block is written by whoever writes the post: free text would let that person read other members' data.
     */
    public function test_text_filters_in_a_block_need_the_right_to_list_users() {
        // Hooked where the file is loaded, which the test library takes back after the first test that loads it.
        add_action( 'wp_after_insert_post', 'wpuf_ud_record_filter_blocks', 10, 4 );
        update_user_meta( self::$users['bob'], 'city', 'Rome' );
        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $author = self::factory()->user->create( [ 'role' => 'author' ] );
        $block  = function ( $city ) {
            return [ 'roles' => 'subscriber', 'pre_filters' => [ [ 'field' => 'city', 'value' => $city, 'match' => 'contains' ] ] ];
        };
        $save   = function ( $by, $owner, $attributes, $id = 0, $type = 'page' ) {
            wp_set_current_user( $by );
            $content = '<!-- wp:group --><div>' . get_comment_delimited_block_content( 'wpuf-ud/directory', $attributes, '' ) . '</div><!-- /wp:group -->';

            return wp_insert_post( wp_slash( [ 'ID' => $id, 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Block', 'post_author' => $owner, 'post_content' => $content ] ) );
        };
        $may    = function ( $attributes ) {
            return wpuf_ud_block_may_match_text( $attributes, true );
        };

        // Wherever the block is shown (a loop, a pattern, a search), only who saved these settings counts.
        $save( $author, $author, $block( 'A' ) );
        $save( $author, $author, $block( 'A' ), 0, 'wp_block' );
        $this->assertFalse( $may( $block( 'A' ) ) );
        $page = $save( $admin, $admin, $block( 'B' ) );
        $this->assertTrue( $may( $block( 'B' ) ) );
        $this->assertFalse( $may( [ 'roles' => 'editor' ] + $block( 'B' ) ), 'other members' );

        // An admin who publishes an author's post does not vouch for the block in it, nor does an author named as admin.
        $save( $admin, $author, $block( 'C' ) );
        $save( $author, $admin, $block( 'D' ) );
        $this->assertSame( [ false, false ], [ $may( $block( 'C' ) ), $may( $block( 'D' ) ) ] );

        // Somebody else changes the admin's page: the old settings stay good, the new ones are not.
        $save( $author, $admin, $block( 'E' ), $page );
        $this->assertSame( [ true, false ], [ $may( $block( 'B' ) ), $may( $block( 'E' ) ) ] );
        $save( $admin, $admin, $block( 'F' ), $page );
        $this->assertSame( [ false, true ], [ $may( $block( 'B' ) ), $may( $block( 'F' ) ) ] );

        // An admin who saves or publishes a page does not vouch for a block somebody else put in under the admin's name.
        $edit = function ( $by, $id, array $data ) {
            wp_set_current_user( $by );
            wp_update_post( wp_slash( [ 'ID' => $id ] + $data ) );
        };
        $theirs = $save( $author, $admin, $block( 'J' ) );
        $edit( $admin, $theirs, [ 'post_title' => 'Only the title' ] );
        $edit( $admin, $theirs, [ 'post_status' => 'draft' ] );
        $edit( $admin, $theirs, [ 'post_status' => 'publish' ] );
        $edit( $admin, $theirs, [ 'post_content' => get_post( $theirs )->post_content . '<!-- wp:paragraph --><p>More</p><!-- /wp:paragraph -->' ] );
        $this->assertFalse( $may( $block( 'J' ) ) );
        // Nor for one that comes back from their revision.
        $save( $author, $admin, $block( 'K' ), $page );
        $revision = current( wp_get_post_revisions( $page ) );
        $edit( $admin, $page, [ 'post_content' => 'Nothing' ] );
        wp_restore_post_revision( $revision->ID );
        $this->assertStringContainsString( '"K"', get_post( $page )->post_content );
        $this->assertFalse( $may( $block( 'K' ) ) );
        // The admin's own change counts, and stays through later saves by anybody.
        $save( $admin, $admin, $block( 'L' ), $page );
        $edit( $author, $page, [ 'post_title' => 'By somebody else' ] );
        $edit( $admin, $page, [ 'post_title' => 'By the admin' ] );
        $this->assertTrue( $may( $block( 'L' ) ) );
        wp_trash_post( $page );
        $this->assertFalse( $may( $block( 'L' ) ) );

        // Choices of a form need no such right; a block widget is the site's.
        $this->assertTrue( $may( [ 'pre_filters' => [ [ 'field' => 'team', 'value' => 'blue' ] ], 'filter_fields' => [ 'skills' ] ] ) );
        update_option( 'widget_block', [ 2 => [ 'content' => get_comment_delimited_block_content( 'wpuf-ud/directory', $block( 'G' ), '' ) ], '_multiwidget' => 1 ] );
        $this->assertTrue( $may( $block( 'G' ) ) );
        add_filter(
            'get_block_templates',
            function ( $templates, $query, $type ) use ( $block ) {
                return [ 'theme//' . $type => (object) [ 'content' => 'wp_template' === $type ? get_comment_delimited_block_content( 'wpuf-ud/directory', $block( 'H' ), '' ) : '' ] ];
            },
            10,
            3
        );
        $this->assertSame( [ true, false ], [ $may( $block( 'H' ) ), $may( $block( 'I' ) ) ] );
        wp_set_current_user( 0 );

        $config = [ 'pre_filters' => [ [ 'field' => 'city', 'value' => 'Rome' ] ], 'filter_fields' => [ 'team', 'city' ] ];
        $list   = function ( $text, array $facets = [] ) use ( $config ) {
            $args = wpuf_ud_apply_facet_filters( [ 'include' => array_values( self::$users ) ], wpuf_ud_filter_config( $config, $text ) + [ 'facets' => $facets ] );

            return wp_list_pluck( ( new WP_User_Query( $args ) )->get_results(), 'user_login' );
        };

        $this->assertSame( [ 'bob' ], $list( true ) );
        $this->assertSame( [], $list( false ) );
        $this->assertSame( [ 'team' ], array_keys( wpuf_ud_visitor_facets( wpuf_ud_filter_config( $config, false ) ) ) );
        $this->assertFalse( wpuf_ud_matches_pre_filters( self::$users['bob'], [ 'facet_text' => false ] + $config ) );
        $this->assertTrue( wpuf_ud_matches_pre_filters( self::$users['bob'], $config ) );
    }

    public function test_letters_and_profiles_follow_the_pre_filters() {
        $filters = [ 'roles' => [ 'subscriber' ], 'az_index_by' => 'display_name' ];
        $blue    = [ [ 'field' => 'team', 'value' => 'blue' ], [ 'field' => 'skills', 'value' => 'php' ] ];

        $this->assertEqualsCanonicalizing( [ 'A', 'B' ], wpuf_ud_get_available_letters( $filters ) );
        $this->assertSame( [ 'B' ], wpuf_ud_get_available_letters( $filters + [ 'pre_filters' => $blue ] ) );
        // The visitor's own filters do not dim letters.
        $this->assertSame( [ 'B' ], wpuf_ud_get_available_letters( $filters + [ 'pre_filters' => $blue, 'filter_fields' => [ 'team' ], 'facets' => [ 'team' => 'red' ] ] ) );

        $this->assertTrue( wpuf_ud_matches_pre_filters( self::$users['bob'], $filters + [ 'pre_filters' => $blue ] ) );
        $this->assertFalse( wpuf_ud_matches_pre_filters( self::$users['amy'], $filters + [ 'pre_filters' => $blue ] ) );
        $this->assertTrue( wpuf_ud_matches_pre_filters( self::$users['amy'], $filters ) );
    }

    public function test_an_excluded_member_stays_out_when_a_date_filter_lists_ids() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_content' => maybe_serialize( [ 'input_type' => 'date', 'template' => 'date_field', 'name' => 'joined', 'label' => 'Joined', 'format' => 'dd/mm/yy', 'is_meta' => 'yes' ] ) ] );

        foreach ( [ 'amy', 'bob' ] as $login ) {
            update_user_meta( self::$users[ $login ], 'joined', '05/03/2026' );
        }

        $args = wpuf_ud_apply_facet_filters( [ 'exclude' => [ self::$users['bob'] ] ], [ 'filter_fields' => [ 'joined' ], 'facets' => [ 'joined' => '2026-03-01:2026-03-31' ] ] );

        $this->assertSame( [ 'amy' ], wp_list_pluck( ( new WP_User_Query( $args ) )->get_results(), 'user_login' ) );
    }

    public function test_show_members_after_a_search_or_filter() {
        $filters = new DirectoryFilters();
        $wait    = $this->settings( [ 'show_members' => 'after_search', 'enable_search' => true ] );
        $all     = [ 'alice', 'amy', 'bob' ];

        $this->assertSame( 'on_load', $filters->defaults()['show_members'] );
        $this->assertSame( 'after_search', $filters->sanitize( [], [ 'show_members' => 'after_search' ], [] )['show_members'] );
        $this->assertSame( 'on_load', $filters->sanitize( [], [ 'show_members' => 'x' ], [] )['show_members'] );

        $this->assertSame( $all, $this->logins( $this->settings(), [] ) );
        $this->assertSame( [], $this->logins( $wait, [] ) );
        $this->assertSame( [], $this->logins( $wait, [ 'search' => ' ', 'facets' => [], 'az_letter' => '', 'orderby' => 'user_login', 'page' => 2 ] ) );
        $this->assertTrue( $filters->page( [], $wait, [] )['waiting'] );

        foreach ( [ [ 'search' => 'a' ], [ 'az_letter' => 'A' ], [ 'facets' => [ 'team' => 'blue' ] ], [ 'wpuf_tag' => 'go' ] ] as $query ) {
            $this->assertNotSame( [], $this->logins( $wait, $query ) );
            $this->assertFalse( $filters->page( [], $wait, $query )['waiting'] );
        }

        // Nothing on the page to search or filter with: the members show at once.
        $this->assertSame( $all, $this->logins( [ 'enable_search' => false, 'az_index' => false, 'filter_fields' => [] ] + $wait, [] ) );
        $this->assertSame( [], $this->logins( [ 'enable_search' => false, 'az_index' => false ] + $wait, [ 'search' => 'a' ] ) );
    }

    public function test_visitor_facets_are_kept_to_the_directory_fields_and_choices() {
        $clean = ( new DirectoryFilters() )->facets(
            [
                'team'   => 'green',
                'skills' => [ 'php', 'cobol', 'php' ],
                'age'    => 'abc',
                'city'   => 'Dhaka',
                'secret' => 'x',
            ],
            $this->settings( [ 'filter_fields' => [ 'team', 'skills', 'age', 'city' ] ] )
        );

        $this->assertSame( [ 'skills' => [ 'php' ], 'city' => 'Dhaka' ], $clean );
    }

    public function test_tag_filter_follows_the_classic_rules() {
        $settings = $this->settings();

        // Bob shows his tags to logged-in members only.
        $this->assertSame( [ 'alice' ], $this->logins( $settings, [ 'wpuf_tag' => 'go' ] ) );
        wp_set_current_user( self::$users['amy'] );
        $this->assertSame( [ 'alice', 'bob' ], $this->logins( $settings, [ 'wpuf_tag' => 'go' ] ) );
        wp_set_current_user( 0 );

        // The directory override: guests get nobody.
        $this->assertSame( [], $this->logins( $this->settings( [ 'tag_visibility_override' => 'logged_in' ] ), [ 'wpuf_tag' => 'go' ] ) );

        // A pending tag or a group never filters.
        $param = ( new MemberTags() )->params( [] )['wpuf_tag']['sanitize_callback'];
        $this->assertSame( 'go', $param( 'go' ) );
        $this->assertSame( '', $param( 'rust' ) );
        $this->assertSame( '', $param( 'languages' ) );
    }

    public function test_profile_tags_respect_pending_visibility_and_settings() {
        $tags = new MemberTags();
        $page = $tags->page( [], [ 'wpuf_tag' => 'go' ] );

        $this->assertSame( 'Go', $page['tag']['name'] );
        $this->assertSame( [ 'go' ], wp_list_pluck( $tags->profile( [], get_userdata( self::$users['alice'] ), [] )['tags'], 'slug' ), 'pending tags never show' );
        $this->assertSame( [], $tags->profile( [], get_userdata( self::$users['bob'] ), [] )['tags'], 'hidden from guests by the member' );
        $this->assertSame( [], $tags->profile( [], get_userdata( self::$users['alice'] ), [ 'show_member_tags' => false ] )['tags'] );
        $this->assertSame( [], $tags->profile( [], get_userdata( self::$users['alice'] ), [ 'tag_visibility_override' => 'logged_in' ] )['tags'] );
    }

    /**
     * Expert Card shows the members' tags by the rules of the profile, read once for the whole page.
     */
    public function test_tags_on_the_expert_card_follow_the_profile_rules() {
        $tags = function ( array $settings ) {
            $items = array_map(
                function ( $id ) {
                    return [ 'id' => $id ];
                },
                array_values( self::$users )
            );
            $page  = ( new MemberTags() )->page( [ 'items' => $items ], [], $settings );

            return array_map(
                function ( $item ) {
                    return isset( $item['tags'] ) ? implode( ',', wp_list_pluck( $item['tags'], 'slug' ) ) : null;
                },
                array_combine( array_keys( self::$users ), $page['items'] )
            );
        };
        $card = [ 'directory_layout' => 'layout-14' ];

        // Alice's second tag is pending, Bob shows his to signed-in visitors only.
        $this->assertSame( [ 'alice' => 'go', 'bob' => '', 'amy' => '' ], $tags( $card ) );
        $this->assertSame( [ null, null, null ], array_values( $tags( [ 'directory_layout' => 'layout-13' ] ) ) );
        $this->assertSame( [ null, null, null ], array_values( $tags( $card + [ 'show_member_tags' => false ] ) ) );
        $this->assertSame( [ null, null, null ], array_values( $tags( $card + [ 'tag_visibility_override' => 'logged_in' ] ) ) );

        wp_set_current_user( self::$users['amy'] );
        $this->assertSame( [ 'alice' => 'go', 'bob' => 'go', 'amy' => '' ], $tags( $card + [ 'tag_visibility_override' => 'logged_in' ] ) );
    }
}
