<?php
/**
 * The font of our blocks
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Blocks;

use WeDevs\Wpuf\Admin\Ui_Switch;
use WeDevs\Wpuf\Platform\Contracts\Hookable;

/**
 * Lets the block editor's own Font control work on the form, plan and directory
 * blocks, on the page and in the editor: assets/css/block-font.css hands the font of
 * the block down to its text and fields.
 *
 * @since WPUF_SINCE
 */
class Block_Font implements Hookable {

    /**
     * Blocks with a Font control. The registration form and the directory are Pro's.
     */
    const BLOCKS = [ 'wpuf/post-form', 'wpuf/registration-form', 'wpuf/subscription-packs', 'wpuf-ud/directory', 'wpuf-ud/profile' ];

    /**
     * What takes the font of the block: all but icons, code and the classic editor (as in block-font.css).
     */
    const PARTS = ':not(i,code,pre,kbd,samp,svg *,[class*="dashicons"],.mce-ico,.mce-container *)';

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'init', [ $this, 'register_style' ] );
        // Page and editor. Printed only where the sheet itself is.
        add_action( 'enqueue_block_assets', [ $this, 'inherit_by_default' ] );
    }

    /**
     * Load the sheet with the blocks only.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_style() {
        wp_register_style( 'wpuf-block-font', WPUF_ASSET_URI . '/css/block-font.css', [], WPUF_VERSION );

        foreach ( self::BLOCKS as $block ) {
            wp_enqueue_block_style( $block, [ 'handle' => 'wpuf-block-font' ] );
        }
    }

    /**
     * New UI: without a picked font a block has the font of the site, which is what the
     * Font control shows then; so it does with a font set in the Site Editor (Styles > Blocks).
     * On a classic site a block without a font keeps the look it had.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function inherit_by_default() {
        if ( Ui_Switch::is_classic_site() ) {
            return;
        }

        foreach ( self::BLOCKS as $block ) {
            $class = '.wp-block-' . str_replace( '/', '-', $block );
            // A heading block in ours keeps the font the theme gives headings; a picked font takes it along.
            $css = ":where($class):not(#wpuf-font) :where(" . self::PARTS . '):where(:not(.wp-block-heading,.wp-block-heading *)){font-family:inherit}';

            // The sheet of these two names a font on the block itself, as strong as the Site Editor's rule.
            if ( 0 === strpos( $block, 'wpuf-ud/' ) ) {
                $font = wp_get_global_styles( [ 'typography', 'fontFamily' ], [ 'block_name' => $block ] );
                $css .= "body $class{font-family:" . ( is_string( $font ) && $font ? wp_strip_all_tags( $font ) : 'inherit' ) . '}';
            }

            wp_add_inline_style( 'wpuf-block-font', $css );
        }
    }
}
