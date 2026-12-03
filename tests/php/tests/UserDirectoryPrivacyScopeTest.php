<?php
/**
 * User Directory scope: public files, login search, search rate limit, tag suggest taxonomies.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\MemberContentStore;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * @covers \WeDevs\Wpuf\Platform\Stores\MemberContentStore
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 */
class UserDirectoryPrivacyScopeTest extends WP_UnitTestCase {

    public function tear_down() {
        remove_all_filters( 'wpuf_ud_member_hidden_file_ids' );
        remove_all_filters( 'wpuf_rate_limit' );
        parent::tear_down();
    }

    private function attachment( $user, $parent ) {
        return self::factory()->attachment->create(
            [
                'post_author'    => $user,
                'post_parent'    => $parent,
                'post_mime_type' => 'image/png',
                'file'           => 'a.png',
            ]
        );
    }

    public function test_files_are_only_the_ones_on_published_posts_and_not_hidden() {
        $user      = self::factory()->user->create();
        $published = self::factory()->post->create( [ 'post_author' => $user ] );
        $draft     = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft' ] );

        $public   = $this->attachment( $user, $published );
        $hidden   = $this->attachment( $user, $published );
        $on_draft = $this->attachment( $user, $draft );
        $loose    = $this->attachment( $user, 0 );

        add_filter(
            'wpuf_ud_member_hidden_file_ids',
            function () use ( $hidden ) {
                return [ $hidden ];
            }
        );

        $ids = wp_list_pluck( ( new MemberContentStore() )->files( $user ), 'ID' );

        $this->assertSame( [ $public ], array_map( 'intval', $ids ) );
        $this->assertNotContains( $on_draft, $ids );
        $this->assertNotContains( $loose, $ids );
    }
}
