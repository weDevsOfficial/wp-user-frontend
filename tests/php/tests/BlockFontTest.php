<?php

use WeDevs\Wpuf\Blocks\Block_Font;

/**
 * The block editor's Font control on our blocks.
 *
 * @covers \WeDevs\Wpuf\Blocks\Block_Font
 */
class BlockFontTest extends WP_UnitTestCase {

    /**
     * The rule for a picked font and the one for a font of the Site Editor treat the same parts alike.
     */
    public function test_the_sheet_and_the_site_editor_rule_name_the_same_parts() {
        $css = preg_replace( '/,\s+/', ',', file_get_contents( WPUF_ROOT . '/assets/css/block-font.css' ) );

        $this->assertStringContainsString( ':where(' . Block_Font::PARTS . ')', $css );

        foreach ( Block_Font::BLOCKS as $block ) {
            $this->assertStringContainsString( '.wp-block-' . str_replace( '/', '-', $block ), $css );
        }
    }

    public function test_the_free_blocks_have_the_control_in_the_source_and_in_the_build() {
        foreach ( [ 'post-form', 'subscription-packs' ] as $block ) {
            foreach ( [ 'src/js', 'assets/js' ] as $dir ) {
                $supports = json_decode( file_get_contents( WPUF_ROOT . "/$dir/blocks/$block/block.json" ), true )['supports'];

                $this->assertTrue( $supports['typography']['__experimentalFontFamily'], "$dir $block" );
            }
        }
    }

    public function test_a_block_without_a_font_has_the_font_of_the_site_on_the_new_ui_only() {
        $rule = function () {
            wp_deregister_style( 'wpuf-block-font' );
            ( new Block_Font() )->register_style();
            ( new Block_Font() )->inherit_by_default();

            return implode( '', array_filter( (array) wp_styles()->get_data( 'wpuf-block-font', 'after' ) ) );
        };

        $this->assertStringContainsString( ':where(.wp-block-wpuf-post-form):not(#wpuf-font)', $rule() );
        $this->assertStringContainsString( ':not(.wp-block-heading,.wp-block-heading *)', $rule(), 'the heading font of the theme stays' );
        $this->assertStringContainsString( 'body .wp-block-wpuf-ud-directory{font-family:inherit}', $rule() );

        $font = function ( $theme_json ) {
            return $theme_json->update_with(
                [
                    'version' => 3,
                    'styles'  => [ 'blocks' => [ 'wpuf-ud/directory' => [ 'typography' => [ 'fontFamily' => 'Georgia, serif' ] ] ] ],
                ]
            );
        };
        register_block_type( 'wpuf-ud/directory', [ 'supports' => [ 'typography' => [ '__experimentalFontFamily' => true ] ] ] );
        add_filter( 'wp_theme_json_data_user', $font );
        wp_clean_theme_json_cache();
        $picked = $rule();
        remove_filter( 'wp_theme_json_data_user', $font );
        wp_clean_theme_json_cache();
        unregister_block_type( 'wpuf-ud/directory' );
        $this->assertStringContainsString( 'body .wp-block-wpuf-ud-directory{font-family:Georgia, serif}', $picked, 'the font of Styles > Blocks' );

        add_filter( 'wpuf_ui', function () { return 'classic'; } );
        $this->assertSame( '', $rule() );
    }
}
