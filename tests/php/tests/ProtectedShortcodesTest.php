<?php
/**
 * Protected shortcodes ([wpuf-registration] and the like) in a post run only
 * when an administrator wrote or last edited it; a post last edited by a user
 * who is not trusted, including a user whose role was taken away, shows them
 * as plain text.
 *
 * @package WP_User_Frontend
 */

class ProtectedShortcodesTest extends WP_UnitTestCase {

    public function tear_down() {
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    /**
     * The post's content as the site shows it.
     *
     * @param int $post_id Post
     *
     * @return string
     */
    private function shown( $post_id ) {
        $GLOBALS['post'] = get_post( $post_id );

        return apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
    }

    public function test_a_post_last_edited_by_a_user_without_a_role_shows_the_shortcode_as_text() {
        $author = self::factory()->user->create( [ 'role' => 'author' ] );
        $post   = self::factory()->post->create( [ 'post_author' => $author, 'post_content' => '[wpuf-registration]' ] );
        update_post_meta( $post, '_edit_last', $author );
        ( new WP_User( $author ) )->set_role( '' );

        $this->assertStringContainsString( '&lbrack;wpuf-registration]', $this->shown( $post ) );
    }

    public function test_a_post_last_edited_by_an_administrator_runs_the_shortcode() {
        $admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $post  = self::factory()->post->create( [ 'post_author' => $admin, 'post_content' => '[wpuf-registration]' ] );
        update_post_meta( $post, '_edit_last', $admin );

        $this->assertStringNotContainsString( 'wpuf-registration]', $this->shown( $post ) );
    }
}
