<?php
/**
 * User Directory lists run in constant queries (no N+1), free and with Pro's
 * privacy, filters and member tags.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * @coversNothing
 */
class QueryCountUserDirectoryTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    /**
     * Profile form with meta fields.
     *
     * @var int
     */
    private $form;

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/' : '';

        if ( $module && file_exists( $module . 'functions/users.php' ) ) {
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

            if ( ! taxonomy_exists( 'wpuf_user_tag' ) ) {
                register_taxonomy( 'wpuf_user_tag', 'user', [ 'hierarchical' => true ] );
            }

            $this->pro_hooks();
        }

        $this->form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        $fields = [
            [ 'input_type' => 'select', 'template' => 'dropdown_field', 'name' => 'team', 'label' => 'Team', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ] ],
            [ 'input_type' => 'text', 'template' => 'text_field', 'name' => 'city', 'label' => 'City' ],
        ];

        foreach ( $fields as $i => $field ) {
            self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $this->form, 'post_status' => 'publish', 'menu_order' => $i, 'post_content' => maybe_serialize( $field + [ 'is_meta' => 'yes' ] ) ] );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server with every route.
    }

    /**
     * Pro's directory hooks as UserDirectoryProvider adds them while its
     * module runs (the suite does not switch Pro modules on).
     *
     * @return void
     */
    private function pro_hooks() {
        $privacy = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy();
        $filters = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\DirectoryFilters();
        $tags    = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberTags();
        $about   = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\ProfileAbout( wpuf()->platform()->get( \WeDevs\Wpuf\Platform\Stores\MemberContentStore::class ) );

        add_filter( 'wpuf_ud_member_row', [ $privacy, 'row' ], PHP_INT_MAX, 2 );
        add_filter( 'wpuf_ud_member_profile', [ $privacy, 'profile' ], PHP_INT_MAX, 2 );
        add_filter( 'wpuf_ud_free_user_query_args', [ $privacy, 'query' ], PHP_INT_MAX );
        add_filter( 'wpuf_ud_member_profile', function ( $profile, $user, $settings ) use ( $about, $tags ) { return $tags->profile( $about->add( (array) $profile, $user, (array) $settings ), $user, (array) $settings ); }, 10, 3 );
        add_filter( 'wpuf_ud_sanitize_settings', function ( $out, $input, $stored ) use ( $filters, $tags ) { return $tags->sanitize( $filters->sanitize( (array) $out, (array) $input, (array) $stored ), (array) $input ); }, 10, 3 );
        add_filter( 'wpuf_ud_free_user_query_args', function ( $args, $settings, $id = 0, $query = [] ) use ( $filters, $tags ) { return $tags->query( $filters->query( (array) $args, (array) $settings, (array) $query ), (array) $settings, (array) $query ); }, 10, 4 );
        add_filter( 'wpuf_ud_members_page', function ( $page, $settings, $id, $query = [] ) use ( $filters, $tags ) { return $tags->page( $filters->page( (array) $page, (array) $settings, (array) $query ), (array) $query ); }, 10, 4 );
        add_filter( 'wpuf_ud_member_query_params', function ( $params ) use ( $filters, $tags ) { return $tags->params( $filters->params( (array) $params ) ); } );
    }

    /**
     * A published directory listing every role with most features on.
     *
     * @return int
     */
    private function directory() {
        $store = wpuf()->platform()->get( UserDirectoryStore::class );
        $base  = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) $store->create(
            'Members',
            array_merge(
                $base,
                [
                    'roles'          => [ 'all' ],
                    'per_page'       => 50,
                    'social_fields'  => [ 'facebook', 'twitter' ],
                    'about_fields'   => [ 'team', 'city' ],
                    'linked_form_id' => $this->form,
                    'filter_fields'  => [ 'team' ],
                    'az_index'       => true,
                    'show_member_tags' => true,
                ]
            )
        );
    }

    /**
     * Seeds members with meta, photos, tags, posts, comments and files.
     *
     * @param int $author Also give this user content (0: none)
     *
     * @return callable
     */
    private function members( $author = 0 ) {
        return function ( $n ) use ( $author ) {
            $tag = taxonomy_exists( 'wpuf_user_tag' ) ? (int) self::factory()->term->create( [ 'taxonomy' => 'wpuf_user_tag' ] ) : 0;

            for ( $i = 0; $i < $n; $i++ ) {
                $user = self::factory()->user->create( [ 'role' => 'subscriber', 'description' => 'Bio' ] );

                update_user_meta( $user, 'wpuf_social_facebook', 'https://facebook.com/u' . $user );
                update_user_meta( $user, 'wpuf_social_twitter', '@u' . $user );
                update_user_meta( $user, 'team', 'red' );
                update_user_meta( $user, 'city', 'Dhaka' );
                update_user_meta( $user, 'wpuf_profile_photo', self::factory()->attachment->create_object( 'p' . $user . '.jpg', 0, [ 'post_mime_type' => 'image/jpeg' ] ) );
                update_user_meta( $user, 'wpuf_cover_photo', self::factory()->attachment->create_object( 'c' . $user . '.jpg', 0, [ 'post_mime_type' => 'image/jpeg' ] ) );

                if ( $tag ) {
                    wp_set_object_terms( $user, [ $tag ], 'wpuf_user_tag' );
                }

                if ( $author ) {
                    $post = self::factory()->post->create( [ 'post_author' => $author, 'post_status' => 'publish' ] );
                    wp_set_post_categories( $post, [ self::factory()->category->create() ] );
                    set_post_thumbnail( $post, self::factory()->attachment->create_object( 't' . $post . '.jpg', $post, [ 'post_mime_type' => 'image/jpeg' ] ) );
                    self::factory()->comment->create( [ 'comment_post_ID' => self::factory()->post->create( [ 'post_status' => 'publish' ] ), 'user_id' => $author, 'comment_approved' => 1 ] );
                    self::factory()->attachment->create_object( 'f' . $post . '.jpg', self::factory()->post->create( [ 'post_status' => 'publish' ] ), [ 'post_mime_type' => 'image/jpeg', 'post_author' => $author ] );
                }
            }
        };
    }

    /**
     * A GET that must answer 200.
     *
     * @param string $route Route
     *
     * @return callable
     */
    private function ok( $route ) {
        return function () use ( $route ) {
            $response = $this->rest_get( $route, [ 'per_page' => 50 ] );
            $this->assertSame( 200, $response->get_status(), $route . ': ' . wp_json_encode( $response->get_data() ) );
            if ( getenv( 'WPUF_QC_DUMP' ) ) { fwrite( STDERR, $route . ' ' . substr( wp_json_encode( $response->get_data() ), 0, (int) getenv( 'WPUF_QC_DUMP' ) ) . "\n" ); }
        };
    }

    public function test_members_list() {
        $directory = $this->directory();

        $this->assertConstantQueries( $this->members(), $this->ok( "user-directories/{$directory}/members" ) );
    }

    public function test_members_list_filtered() {
        $directory = $this->directory();

        $this->assertConstantQueries(
            $this->members(),
            function () use ( $directory ) {
                $response = $this->rest_get( "user-directories/{$directory}/members", [ 'per_page' => 50, 'az_letter' => 'u', 'facets' => [ 'team' => [ 'red' ] ], 'search' => 'User' ] );
                $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            }
        );
    }

    public function test_members_list_for_a_guest() {
        $directory = $this->directory();

        wp_set_current_user( 0 );

        $this->assertConstantQueries( $this->members(), $this->ok( "user-directories/{$directory}/members" ) );
    }

    public function test_member_profile() {
        $directory = $this->directory();
        $member    = self::factory()->user->create( [ 'role' => 'author' ] );

        $this->assertConstantQueries( $this->members( $member ), $this->ok( "user-directories/{$directory}/members/{$member}" ) );
    }

    /**
     * @dataProvider tabs
     */
    public function test_member_tab( $tab ) {
        $directory = $this->directory();
        $member    = self::factory()->user->create( [ 'role' => 'author' ] );

        $this->assertConstantQueries( $this->members( $member ), $this->ok( "user-directories/{$directory}/members/{$member}/{$tab}" ) );
    }

    public function tabs() {
        return [ [ 'posts' ], [ 'comments' ], [ 'file' ] ];
    }

    public function test_admin_directories_list() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $this->directory();
                }
            },
            $this->ok( 'admin/user-directories' )
        );
    }

    public function test_admin_member_count() {
        $this->assertConstantQueries(
            $this->members(),
            function () {
                $this->assertSame( 200, $this->rest_get( 'admin/user-directories/member-count', [ 'roles' => [ 'subscriber' ] ] )->get_status() );
            }
        );
    }
}
