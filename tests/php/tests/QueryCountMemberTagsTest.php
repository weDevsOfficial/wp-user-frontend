<?php
/**
 * Pro Member Tags admin list runs in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

/**
 * @coversNothing
 */
class QueryCountMemberTagsTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    public function set_up() {
        parent::set_up();

        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/' : '';

        if ( $module && ! class_exists( 'WPUF\UserDirectory\Tags' ) && file_exists( $module . 'includes/Tags.php' ) ) {
            require_once $module . 'includes/Tags.php';
        }

        if ( $module && ! function_exists( 'wpuf_ud_tag_is_pending' ) && file_exists( $module . 'functions/tags.php' ) ) {
            require_once $module . 'functions/tags.php';
        }

        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Platform\MemberTags\MemberTagStore' ) || ! class_exists( 'WPUF\UserDirectory\Tags' ) ) {
            $this->markTestSkipped( 'Member Tags is WP User Frontend Pro (User Directory)' );
        }

        if ( ! taxonomy_exists( 'wpuf_user_tag' ) ) {
            ( new ReflectionClass( 'WPUF\UserDirectory\Tags' ) )->newInstanceWithoutConstructor()->register_taxonomy();
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        do_action( 'rest_api_init' );
    }

    /**
     * Seeds groups, each with a pending and an approved tag on a member.
     *
     * @param int $n How many groups
     *
     * @return void
     */
    public function seed( $n ) {
        for ( $i = 0; $i < $n; $i++ ) {
            $group   = (int) wp_insert_term( 'Group ' . uniqid(), 'wpuf_user_tag' )['term_id'];
            $tag     = (int) wp_insert_term( 'Tag ' . uniqid(), 'wpuf_user_tag', [ 'parent' => $group ] )['term_id'];
            $pending = (int) wp_insert_term( 'Pending ' . uniqid(), 'wpuf_user_tag', [ 'parent' => $group ] )['term_id'];

            wpuf_ud_set_tag_status( $pending, 'pending' );
            wp_set_object_terms( self::factory()->user->create(), [ $tag, $pending ], 'wpuf_user_tag' );
        }
    }

    /**
     * @dataProvider orders
     */
    public function test_list( $orderby ) {
        $this->assertConstantQueries(
            [ $this, 'seed' ],
            function () use ( $orderby ) {
                $this->assertSame( 200, $this->rest_get( 'admin/member-tags', [ 'per_page' => 100, 'orderby' => $orderby ] )->get_status() );
            }
        );
    }

    public function orders() {
        return [ [ 'group' ], [ 'name' ], [ 'count' ] ];
    }
}
