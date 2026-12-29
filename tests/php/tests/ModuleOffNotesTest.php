<?php
/**
 * What a page shows in place of a part whose module is off: a visitor of a User
 * Directory page reads that it is not available, an administrator which module
 * it needs, and restricted content stays hidden without a word.
 *
 * @package WP_User_Frontend
 */

class ModuleOffNotesTest extends WP_UnitTestCase {

    const VISITOR = 'This user directory is not available right now.';

    public function set_up() {
        parent::set_up();

        foreach ( [ 'wpuf_user_listing', 'wpuf_user_listing_id', 'wpuf_restrict' ] as $tag ) {
            remove_shortcode( $tag );
        }

        remove_all_filters( 'pre_do_shortcode_tag' );
        wpuf_register_module_off_shortcodes();
    }

    public function test_a_directory_shortcode() {
        $this->assertStringContainsString( self::VISITOR, do_shortcode( '[wpuf_user_listing id="5"]' ) );
        $this->assertStringContainsString( self::VISITOR, do_shortcode( '[wpuf_user_listing_id="5"]' ) );
        $this->assertSame( '', do_shortcode( '[wpuf_restrict]secret[/wpuf_restrict]' ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertStringContainsString( 'needs the User Directory module', do_shortcode( '[wpuf_user_listing id="5"]' ) );
    }

    public function test_directory_blocks_say_it_once() {
        $blocks = WP_Block_Type_Registry::get_instance();

        foreach ( [ 'wpuf-ud/directory', 'wpuf-ud/profile' ] as $name ) {
            $blocks->is_registered( $name ) && $blocks->unregister( $name );
        }

        $html = do_blocks( '<!-- wp:wpuf-ud/directory --><div>left over</div><!-- /wp:wpuf-ud/directory --><!-- wp:wpuf-ud/profile --><div>left over</div><!-- /wp:wpuf-ud/profile --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );

        $this->assertSame( 1, substr_count( $html, self::VISITOR ) );
        $this->assertStringNotContainsString( 'left over', $html );
        $this->assertStringContainsString( '>Text</p>', $html );
    }
}
