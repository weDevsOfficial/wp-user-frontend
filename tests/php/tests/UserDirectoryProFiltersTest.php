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
     * Directory settings with the faceted filter on the test form.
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
                'linked_form_id' => self::$form,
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
                'linked_form_id'   => self::$form,
                'filter_fields'    => [ 'team', 'city', 'nope', [ 'field' => 'age' ], 'team' ],
                'pre_filters'      => [ [ 'field' => 'team', 'value' => 'blue' ], [ 'field' => 'team', 'value' => 'green' ], [ 'field' => 'city', 'value' => 'x' ], [ 'field' => 'age', 'value' => '18-' ] ],
                'show_copy_link'   => '0',
                'filters_expanded' => 'true',
            ],
            []
        );

        $this->assertTrue( $out['az_index'] );
        $this->assertSame( 'display_name', $out['az_index_by'] );
        $this->assertSame( self::$form, $out['linked_form_id'] );
        // Text fields never become facets.
        $this->assertSame( [ 'team', 'age' ], $out['filter_fields'] );
        $this->assertSame( [ [ 'field' => 'team', 'value' => 'blue' ], [ 'field' => 'age', 'value' => '18-' ] ], $out['pre_filters'] );
        $this->assertFalse( $out['show_copy_link'] );
        $this->assertTrue( $out['filters_expanded'] );

        // Only registration / profile forms link; the fields go with the form.
        $post = self::factory()->post->create();
        $out  = ( new DirectoryFilters() )->sanitize( [], [ 'linked_form_id' => $post ], [ 'filter_fields' => [ 'team' ] ] );
        $this->assertSame( 0, $out['linked_form_id'] );
        $this->assertSame( [], $out['filter_fields'] );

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
        $rows = function ( $field, $value, array $more = [] ) {
            return $this->settings( [ 'pre_filters' => [ [ 'field' => $field, 'value' => $value ] ] ] + $more );
        };

        $this->assertSame( [], $this->logins( $rows( 'gone', 'blue' ), [] ) );
        $this->assertSame( [], $this->logins( $rows( 'gone', 'blue' ), [ 'facets' => [ 'team' => 'red' ] ] ) );
        $this->assertSame( [], $this->logins( $rows( 'team', 'blue', [ 'linked_form_id' => PHP_INT_MAX ] ), [] ) );
        // A choice taken out of the form still means the members who hold it.
        update_user_meta( self::$users['amy'], 'team', 'green' );
        $this->assertSame( [ 'amy' ], $this->logins( $rows( 'team', 'green' ), [] ) );
        $this->assertSame( [], $this->logins( $rows( 'team', 'black' ), [] ) );
        // A row without a value is not finished: no filter yet.
        $this->assertCount( 3, $this->logins( $rows( 'team', '' ), [] ) );

        // Saving the directory again does not drop the row, only the admin does.
        $stored = $rows( 'gone', 'blue' );
        $save   = function ( array $input, array $stored ) {
            return ( new DirectoryFilters() )->sanitize( [], $input, $stored );
        };

        $this->assertSame( $stored['pre_filters'], $save( $stored, $stored )['pre_filters'] );
        $this->assertSame( [], $save( [ 'pre_filters' => [] ] + $stored, $stored )['pre_filters'] );
        $this->assertSame( [], $save( $stored, [] )['pre_filters'] );

        $deleted = [ 'linked_form_id' => 99999999 ] + $rows( 'team', 'blue' );
        $out     = $save( $deleted, $deleted );
        $this->assertSame( [ 99999999, $deleted['pre_filters'] ], [ $out['linked_form_id'], $out['pre_filters'] ] );
        $this->assertSame( 0, $save( [ 'linked_form_id' => 0 ] + $deleted, $deleted )['linked_form_id'] );
    }

    public function test_letters_and_profiles_follow_the_pre_filters() {
        $filters = [ 'roles' => [ 'subscriber' ], 'az_index_by' => 'display_name', 'linked_form_id' => self::$form ];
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
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_content' => maybe_serialize( [ 'input_type' => 'date', 'template' => 'date_field', 'name' => 'joined', 'label' => 'Joined', 'format' => 'dd/mm/yy', 'is_meta' => 'yes' ] ) ] );

        foreach ( [ 'amy', 'bob' ] as $login ) {
            update_user_meta( self::$users[ $login ], 'joined', '05/03/2026' );
        }

        $args = wpuf_ud_apply_facet_filters( [ 'exclude' => [ self::$users['bob'] ] ], [ 'linked_form_id' => $form, 'filter_fields' => [ 'joined' ], 'facets' => [ 'joined' => '2026-03-01:2026-03-31' ] ] );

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
            $this->settings( [ 'filter_fields' => [ 'team', 'skills', 'age' ] ] )
        );

        $this->assertSame( [ 'skills' => [ 'php' ] ], $clean );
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
