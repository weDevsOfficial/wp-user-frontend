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
