<?php
/**
 * Pro Member Tags on the new admin screen: `wpuf/v1/admin/member-tags`
 * (Pro Platform\MemberTags). Admins manage the library, other users get
 * 403, bad input 400; add, edit, approve, reject, delete and the settings
 * write the same terms, term meta and options as the classic term screen.
 *
 * @package WP_User_Frontend
 */

class MemberTagsRestTest extends WP_UnitTestCase {

    private static $admin;
    private static $member;

    public static function wpSetUpBeforeClass( $factory ) {
        // The suite does not switch Pro modules on; load the module's taxonomy and tag helpers.
        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/' : '';

        if ( $module && ! class_exists( 'WPUF\UserDirectory\Tags' ) && file_exists( $module . 'includes/Tags.php' ) ) {
            require_once $module . 'includes/Tags.php';
        }

        if ( $module && ! function_exists( 'wpuf_ud_tag_is_pending' ) && file_exists( $module . 'functions/tags.php' ) ) {
            require_once $module . 'functions/tags.php';
        }

        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Platform\MemberTags\MemberTagStore' ) || ! class_exists( 'WPUF\UserDirectory\Tags' ) ) {
            return;
        }

        self::$admin  = $factory->user->create( [ 'role' => 'administrator' ] );
        self::$member = $factory->user->create( [ 'role' => 'subscriber' ] );
    }

    public function set_up() {
        parent::set_up();

        if ( ! self::$admin ) {
            $this->markTestSkipped( 'Member Tags is WP User Frontend Pro (User Directory)' );
        }

        if ( ! taxonomy_exists( 'wpuf_user_tag' ) ) {
            ( new ReflectionClass( 'WPUF\UserDirectory\Tags' ) )->newInstanceWithoutConstructor()->register_taxonomy();
        }

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );
    }

    public function tear_down() {
        delete_option( 'wpuf_ud_tags_require_approval' );
        delete_option( 'wpuf_ud_tags_creator_roles' );

        parent::tear_down();
    }

    private function request( $method, $path, array $params = [] ) {
        $request = new WP_REST_Request( $method, '/wpuf/v1/admin/member-tags' . $path );

        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    private function term( $name, $parent = 0 ) {
        return (int) wp_insert_term( $name, 'wpuf_user_tag', [ 'parent' => $parent ] )['term_id'];
    }

    public function test_an_admin_lists_groups_and_tags_with_status_and_counts() {
        $group = $this->term( 'Skills' );
        $php   = $this->term( 'PHP', $group );
        $rust  = $this->term( 'Rust', $group );
        wpuf_ud_set_tag_status( $rust, 'pending' );
        wp_set_current_user( self::$admin );

        $response = $this->request( 'GET', '' );
        $this->assertSame( 200, $response->get_status() );

        $data = $response->get_data();
        // Default order: the group, then its tags.
        $this->assertSame( [ $group, $php, $rust ], array_column( $data['items'], 'id' ) );
        $this->assertSame( [ 'all' => 3, 'groups' => 1, 'tags' => 2, 'pending' => 1 ], $data['counts'] );
        $this->assertSame( 2, $data['items'][0]['tags'] );
        $this->assertSame( 'Skills', $data['items'][1]['group'] );
        $this->assertSame( 'pending', $data['items'][2]['status'] );

        $pending = $this->request( 'GET', '', [ 'tab' => 'pending' ] )->get_data();
        $this->assertSame( [ $rust ], array_column( $pending['items'], 'id' ) );

        $found = $this->request( 'GET', '', [ 'search' => 'ph' ] )->get_data();
        $this->assertSame( [ $php ], array_column( $found['items'], 'id' ) );
    }

    public function test_other_users_are_refused() {
        $group = $this->term( 'Skills' );

        wp_set_current_user( 0 );
        $this->assertSame( 401, $this->request( 'GET', '' )->get_status() );

        wp_set_current_user( self::$member );
        $this->assertSame( 403, $this->request( 'GET', '' )->get_status() );
        $this->assertSame( 403, $this->request( 'POST', '', [ 'name' => 'Hack' ] )->get_status() );
        $this->assertSame( 403, $this->request( 'POST', '/delete', [ 'ids' => [ $group ] ] )->get_status() );
        $this->assertSame( 403, $this->request( 'PUT', '/settings', [ 'require_approval' => true, 'creator_roles' => [] ] )->get_status() );
        $this->assertInstanceOf( 'WP_Term', get_term( $group, 'wpuf_user_tag' ) );
        $this->assertFalse( get_term_by( 'name', 'Hack', 'wpuf_user_tag' ) );
    }

    public function test_bad_input_is_rejected() {
        $group    = $this->term( 'Skills' );
        $tag      = $this->term( 'PHP', $group );
        $category = (int) self::factory()->category->create();
        wp_set_current_user( self::$admin );

        $this->assertSame( 400, $this->request( 'POST', '' )->get_status(), 'name is required' );
        $this->assertSame( 400, $this->request( 'POST', '', [ 'name' => '   ' ] )->get_status(), 'blank name' );
        $this->assertSame( 400, $this->request( 'POST', '', [ 'name' => 'Go', 'slug' => [ 'a' => [ 'b' ] ] ] )->get_status(), 'an array slug is a 400, not a fatal' );
        $this->assertSame( 400, $this->request( 'POST', '', [ 'name' => 'Go', 'parent' => $tag ] )->get_status(), 'a tag is no group' );
        $this->assertSame( 400, $this->request( 'POST', '', [ 'name' => 'Go', 'parent' => $category ] )->get_status(), 'another taxonomy' );
        $this->assertSame( 400, $this->request( 'POST', '', [ 'name' => 'PHP', 'parent' => $group ] )->get_status(), 'duplicate in the group' );
        $this->assertSame( 400, $this->request( 'GET', '', [ 'tab' => 'nope' ] )->get_status() );
        $this->assertSame( 400, $this->request( 'POST', '/delete', [ 'ids' => [ $category ] ] )->get_status() );
        $this->assertSame( 400, $this->request( 'POST', '/delete', [ 'ids' => [] ] )->get_status() );
        $this->assertSame( 404, $this->request( 'PUT', '/' . $category, [ 'name' => 'X' ] )->get_status() );
        $this->assertSame( 400, $this->request( 'PUT', '/' . $group, [ 'parent' => $group ] )->get_status(), 'its own group' );

        $other = $this->term( 'Languages' );
        $this->assertSame( 400, $this->request( 'PUT', '/' . $group, [ 'parent' => $other ] )->get_status(), 'a group with tags stays a group' );
        $this->assertSame( 400, $this->request( 'PUT', '/settings', [ 'require_approval' => true, 'creator_roles' => [ 'no_such_role' ] ] )->get_status() );

        $this->assertInstanceOf( 'WP_Term', get_term( $category, 'category' ) );
        $this->assertSame( 0, (int) get_term( $group, 'wpuf_user_tag' )->parent );
    }

    public function test_add_edit_approve_reject_and_delete_round_trip() {
        wp_set_current_user( self::$admin );

        // The screen always sends the slug; empty means "from the name".
        $created = $this->request( 'POST', '', [ 'name' => 'Skills', 'slug' => '', 'description' => 'What members do' ] );
        $this->assertSame( 201, $created->get_status() );
        $group = $created->get_data()['id'];
        $this->assertTrue( $created->get_data()['is_group'] );
        $this->assertSame( 'skills', $created->get_data()['slug'] );

        $tag = $this->request( 'POST', '', [ 'name' => 'PHP', 'parent' => $group ] )->get_data();
        $this->assertSame( $group, get_term( $tag['id'], 'wpuf_user_tag' )->parent );
        $this->assertSame( 'live', $tag['status'] );

        $updated = $this->request( 'PUT', '/' . $tag['id'], [ 'name' => 'PHP 8', 'slug' => 'php-eight', 'description' => 'Modern PHP' ] );
        $this->assertSame( 200, $updated->get_status() );
        $term = get_term( $tag['id'], 'wpuf_user_tag' );
        $this->assertSame( [ 'PHP 8', 'php-eight', 'Modern PHP', $group ], [ $term->name, $term->slug, $term->description, (int) $term->parent ] );
        $this->assertSame( 'PHP 8', $this->request( 'GET', '/' . $tag['id'] )->get_data()['name'] );

        // A member's proposed tags (approval on): approve keeps one, reject deletes the other.
        $keep = $this->term( 'Rust', $group );
        $drop = $this->term( 'Spam', $group );
        wpuf_ud_set_tag_status( $keep, 'pending' );
        wpuf_ud_set_tag_status( $drop, 'pending' );

        $approved = $this->request( 'POST', '/approve', [ 'ids' => [ $keep, $tag['id'] ] ] )->get_data();
        $this->assertSame( [ 1, 1 ], [ $approved['done'], $approved['skipped'] ], 'a live tag is skipped' );
        $this->assertSame( 'approved', get_term_meta( $keep, 'wpuf_tag_status', true ) );
        $this->assertFalse( wpuf_ud_tag_is_pending( $keep ) );

        $this->assertSame( 1, $this->request( 'POST', '/reject', [ 'ids' => [ $drop ] ] )->get_data()['done'] );
        $this->assertNull( get_term( $drop, 'wpuf_user_tag' ) );

        $deleted = $this->request( 'POST', '/delete', [ 'ids' => [ $tag['id'], $keep ] ] )->get_data();
        $this->assertSame( 2, $deleted['done'] );
        $this->assertSame( [], get_terms( [ 'taxonomy' => 'wpuf_user_tag', 'hide_empty' => false, 'parent' => $group, 'fields' => 'ids' ] ) );
    }

    public function test_settings_save_to_the_classic_options() {
        update_option( 'wpuf_ud_tags_creator_roles', [ 'subscriber' ] );
        wp_set_current_user( self::$admin );

        $before = $this->request( 'GET', '/settings' )->get_data();
        $this->assertFalse( $before['require_approval'] );
        $this->assertSame( [ 'subscriber' ], $before['creator_roles'] );
        $this->assertContains( 'editor', array_column( $before['roles'], 'value' ) );

        $saved = $this->request( 'PUT', '/settings', [ 'require_approval' => true, 'creator_roles' => [ 'editor', 'author' ] ] );
        $this->assertSame( 200, $saved->get_status() );
        $this->assertSame( 'yes', get_option( 'wpuf_ud_tags_require_approval' ) );
        $this->assertSame( [ 'editor', 'author' ], get_option( 'wpuf_ud_tags_creator_roles' ) );
        $this->assertTrue( wpuf_ud_tags_require_approval() );

        $this->request( 'PUT', '/settings', [ 'require_approval' => false, 'creator_roles' => [] ] );
        $this->assertSame( 'no', get_option( 'wpuf_ud_tags_require_approval' ) );
        $this->assertSame( [], get_option( 'wpuf_ud_tags_creator_roles' ) );
    }
}
