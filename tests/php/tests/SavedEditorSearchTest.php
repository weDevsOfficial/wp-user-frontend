<?php
/**
 * The site search does not tell which user an older Profile block saved in a page.
 *
 * @package WP_User_Frontend
 */

/**
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\SavedEditorSearch
 */
class SavedEditorSearchTest extends WP_UnitTestCase {

    /**
     * A page, stored as the editor stored it.
     *
     * @param string $content Content
     *
     * @return int
     */
    private function page( $content ) {
        return self::factory()->post->create( [ 'post_type' => 'page', 'post_title' => 'Team', 'post_content' => wp_slash( $content ) ] );
    }

    private function block( $login, $text ) {
        return '<!-- wp:wpuf-ud/profile {"userId":1,"userObject":{"user_login":"' . $login . '","user_email":"' . $login . '@example.test","bio":"a } \\u002d\\u002d\\u003e b"},"canEdit":"1","align":"wide"} -->'
            . '<div><!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph --></div><!-- /wp:wpuf-ud/profile -->';
    }

    /**
     * Pages a search finds.
     *
     * @param string $words Search
     *
     * @return int[]
     */
    private function found( $words ) {
        $ids = ( new WP_Query( [ 'post_type' => 'page', 's' => $words, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ] ) )->posts;

        $this->assertSame( '', $GLOBALS['wpdb']->last_error );

        return $ids;
    }

    public function test_only_editors_find_a_page_by_the_user_saved_in_it() {
        $page = $this->page( '<p>before</p>' . $this->block( 'bossman', 'Unser Büro' ) . '<p>behind</p>' );
        $two  = $this->page( $this->block( 'firstboss', 'one' ) . $this->block( 'otherboss', 'two' ) . '<p>tail</p>' );
        $text = $this->page( '<p>bossman writes about "userObject": here</p>' );

        foreach ( [ 0, 'subscriber', 'contributor', 'author' ] as $role ) {
            wp_set_current_user( $role ? self::factory()->user->create( [ 'role' => $role ] ) : 0 );

            $this->assertSame( [ $text ], $this->found( 'bossman' ), (string) $role );
            $this->assertSame( [], $this->found( 'bossman@example.test' ) );
            $this->assertSame( [], $this->found( 'firstboss' ) );
            $this->assertSame( [], $this->found( 'otherboss' ) );
            // Leaving a word out must not tell it either.
            $this->assertSame( [ $page, $two ], $this->found( 'Team -bossman' ) );
            // What shows is found as before.
            $this->assertSame( [ $page ], $this->found( 'before büro behind' ) );
            $this->assertSame( [ $two ], $this->found( 'tail' ) );
            $this->assertSame( [ $text ], $this->found( 'userObject here' ) );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $this->assertSame( [ $page, $text ], $this->found( 'bossman' ) );
        $this->assertSame( [ $two ], $this->found( 'otherboss' ) );
    }

    public function test_a_page_saved_later_is_covered_and_other_sites_keep_their_search() {
        $page = $this->page( '<p>Team</p>' );

        wp_set_current_user( 0 );
        $this->found( 'Team' );
        $this->assertStringNotContainsString( 'SUBSTRING_INDEX', $GLOBALS['wpdb']->last_query );

        // An old version of the page comes back.
        wp_update_post( [ 'ID' => $page, 'post_content' => wp_slash( $this->block( 'bossman', 'Office' ) ) ] );

        $this->assertSame( [], $this->found( 'bossman' ) );
        $this->assertSame( [ $page ], $this->found( 'Office' ) );
    }

    public function test_the_rest_search_does_not_tell_it() {
        $this->page( $this->block( 'bossman', 'Office' ) );
        wp_set_current_user( 0 );

        foreach ( [ '/wp/v2/search', '/wp/v2/pages' ] as $route ) {
            foreach ( [ 'bossman' => 0, 'Office' => 1 ] as $words => $count ) {
                $request = new WP_REST_Request( 'GET', $route );
                $request->set_query_params( [ 'search' => $words ] );
                $this->assertCount( $count, rest_do_request( $request )->get_data(), $route . ' ' . $words );
            }
        }
    }

    public function test_a_very_long_search_does_not_tell_it() {
        $page = $this->page( $this->block( 'bossman', 'Office' ) );
        wp_set_current_user( 0 );

        // The longest search WordPress takes is 1600 characters; it makes 66 of each percent sign.
        $long = ' -' . str_repeat( '%', 1590 );

        $this->assertSame( [], $this->found( 'bossman' . $long ) );
        $this->assertSame( [ $page ], $this->found( 'Office' . $long ) );

        // Should PHP give up on a clause after all, the search finds nothing.
        $clause = " AND ({$GLOBALS['wpdb']->posts}.post_content LIKE 'bossman')";
        $found  = [];
        // Only around our own filter, with the pages known: WordPress' queries need the usual limit.
        add_filter(
            'pre_transient_wpuf_saved_editor_pages',
            function () use ( $page ) {
                return [ $page ];
            }
        );
        $limit = function ( $value ) {
            return function ( $sql ) use ( $value ) {
                ini_set( 'pcre.backtrack_limit', $value );
                return $sql;
            };
        };

        foreach ( [ 'posts_search', 'posts_search_orderby' ] as $hook ) {
            $this->assertStringContainsString( 'SUBSTRING_INDEX', apply_filters( $hook, $clause ) );
            $usual = ini_get( 'pcre.backtrack_limit' );
            add_filter( $hook, $limit( '1' ), 998 );
            add_filter( $hook, $limit( $usual ), 1000 );
            $found[] = apply_filters( $hook, $clause );
        }

        $this->assertSame( [ ' AND 1 = 0 ', '' ], $found );
    }

    public function test_the_link_dialog_of_the_editor_does_not_tell_it() {
        require_once ABSPATH . WPINC . '/class-wp-editor.php';

        $page = $this->page( $this->block( 'bossman', 'Office' ) );

        foreach ( [ 'subscriber' => 0, 'author' => 0, 'editor' => 1 ] as $role => $count ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

            $this->assertCount( $count, (array) ( _WP_Editors::wp_link_query( [ 's' => 'bossman@exam' ] ) ?: [] ), $role );
            $this->assertSame( [ $page ], wp_list_pluck( _WP_Editors::wp_link_query( [ 's' => 'Office' ] ), 'ID' ), $role );
        }
    }

    public function test_a_search_without_filters_does_not_tell_it() {
        $page = $this->page( $this->block( 'bossman', 'Office' ) );
        // As the Attach dialog of the media library searches (wp_ajax_find_posts()).
        $find = function ( $words ) {
            return get_posts( [ 'post_type' => [ 'page' ], 'post_status' => 'any', 'posts_per_page' => 50, 's' => $words, 'fields' => 'ids' ] );
        };

        foreach ( [ 'author' => [], 'editor' => [ $page ] ] as $role => $pages ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

            $this->assertSame( $pages, $find( 'bossman@exam' ), $role );
            $this->assertSame( [ $page ], $find( 'Office' ), $role );
        }

        // A query without a search stays without the filters.
        wp_set_current_user( 0 );
        $query = new WP_Query( [ 'post_type' => 'page', 'suppress_filters' => true ] );
        $this->assertTrue( $query->get( 'suppress_filters' ) );
    }

    public function test_the_words_of_a_search_stay_words() {
        global $wpdb;

        $odd  = "it's ({$wpdb->posts}.post_content LIKE 'x\\') -- \"";
        $page = $this->page( '<p>' . $odd . '</p>' );

        wp_set_current_user( 0 );

        foreach ( [ $wpdb->posts . '.post_content', "it's", "'", '\\', '%', "' OR 1=1 -- ", $odd ] as $words ) {
            $query = new WP_Query( [ 'post_type' => 'page', 's' => wp_slash( $words ), 'fields' => 'ids', 'sentence' => true ] );

            $this->assertSame( '', $wpdb->last_error, $words );
            $this->assertLessThanOrEqual( 1, count( $query->posts ), $words );
        }

        $this->assertSame( [ $page ], $this->found( $wpdb->posts . '.post_content' ) );
    }
}
