<?php
/**
 * The page around a user directory
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Directory;

use WeDevs\Wpuf\Admin\Ui_Switch;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Platform\Contracts\Hookable;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryStyle;
use WeDevs\Wpuf\Platform\UserDirectory\PageDisplay;
use WP_Post;

/**
 * Gives the page of a directory the width its settings say and leaves out the
 * site header, site footer and page title they switch off (PageDisplay). Only
 * where the new UI draws the directory; other pages are never touched. With
 * several directories on a page the first one decides. The page title gets the
 * look of the directory.
 *
 * A block theme does not build the header and footer. A classic theme prints
 * them in files of its own, so there a style hides them. The title is hidden by
 * a body class in both, because the app opens a profile without loading a page
 * and the list and a profile have a switch each (src/frontend/user-directory/pageTitle.js).
 *
 * @since WPUF_SINCE
 */
class Page_Frame implements Hookable {

    /**
     * Body class that hides the page title.
     */
    const NO_TITLE = 'wpuf-ud-no-title';

    /**
     * What classic themes and page builders call the parts, and the title of the page.
     */
    const SELECTORS = [
        'page_header' => '#masthead,#site-header,#main-header,#top-header,.site-header,.ct-header,.fusion-header-wrapper,[data-elementor-type="header"],body>header,#page>header',
        'page_footer' => '#colophon,#site-footer,#main-footer,.site-footer,.ct-footer,.fusion-footer,[data-elementor-type="footer"],body>footer,#page>footer',
        'page_title'  => '.entry-title,.page-title,.wp-block-post-title,.entry-header:not(:has(img))',
    ];

    /**
     * Titles on the page that are not its own: in the directory, in its content (lists of posts), beside the page.
     */
    const OTHER_TITLES = ':not(.wpuf-frontend *,.entry-content *,.wp-block-post-content *,.wp-block-query *,aside *,.widget *)';

    /**
     * The widest a directory gets: the window, without some room beside it.
     */
    const FULL_WIDTH = 'calc(100vw - 2*clamp(20px,2.6vw,50px))';

    /**
     * The room left above and below the page without its site header or footer.
     */
    const EDGE = '32px';

    /**
     * What stands beside the content and takes no room there: nothing to see, beside the page itself
     * (drawers, popups), a shop's empty box for notices, or Kadence's title banner once its title is hidden.
     */
    const NO_ROOM = 'script,style,link,template,noscript,svg,.skip-link,.screen-reader-text,.woocommerce-notices-wrapper,body>*,.' . self::NO_TITLE . ' .entry-hero';

    /**
     * @var Directory_Finder
     */
    private $finder;

    /**
     * @var Renderer
     */
    private $renderer;

    /**
     * Page display of this page's directory (PageDisplay::of()).
     *
     * @var array
     */
    private $display = PageDisplay::DEFAULTS;

    /**
     * Colour of the page title: the directory's text colour.
     *
     * @var string
     */
    private $title_color = '#111827';

    /**
     * @since WPUF_SINCE
     *
     * @param Directory_Finder $finder   Finds the directory of a page
     * @param Renderer         $renderer Whether the new UI draws it
     */
    public function __construct( Directory_Finder $finder, Renderer $renderer ) {
        $this->finder   = $finder;
        $this->renderer = $renderer;
    }

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'template_redirect', [ $this, 'start' ] );
    }

    /**
     * Read the settings of this page's directory and hook what they change.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function start() {
        $post = is_singular() ? get_queried_object() : null;

        if ( ! $post instanceof WP_Post || Ui_Switch::is_classic_site() || ! $this->renderer->mounts( 'user_directory' ) ) {
            return;
        }

        $settings = array_filter( $this->finder->settings_in( $post ) );

        if ( ! $settings ) {
            return;
        }

        $style         = DirectoryStyle::of( reset( $settings ) );
        $this->display = PageDisplay::of( reset( $settings ) );

        if ( 'theme' === $style['color_source'] ) {
            $this->title_color = 'inherit';
        } elseif ( 'custom' === $style['color_source'] && $style['text_color'] ) {
            $this->title_color = $style['text_color'];
        }

        // Before the part is built: a block in it can print something in the footer (a shop's cart).
        // Late: WordPress itself answers null at 10, whatever came before.
        if ( wp_is_block_theme() && ( ! $this->display['page_header'] || ! $this->display['page_footer'] ) ) {
            add_filter( 'pre_render_block', [ $this, 'drop_part' ], 20, 2 );
        }

        // The User Directory module leaves the title out around every profile; here the settings decide.
        add_filter( 'wpuf_ud_hide_profile_title', '__return_false' );
        // Its title style is for every post title on the page, a list of posts too.
        add_filter( 'wpuf_ud_style_page_title', '__return_false' );
        add_filter( 'body_class', [ $this, 'body_class' ] );
        add_action( 'wp_head', [ $this, 'print_style' ] );
    }

    /**
     * Leave the header or footer of a block theme out.
     *
     * @since WPUF_SINCE
     *
     * @param string|null $html  HTML in place of the block, null to have it built
     * @param array       $block Block
     *
     * @return string|null
     */
    public function drop_part( $html, $block ) {
        if ( 'core/template-part' !== ( $block['blockName'] ?? '' ) ) {
            return $html;
        }

        $area = $this->area_of( (array) $block['attrs'] );

        return in_array( $area, [ 'header', 'footer' ], true ) && ! $this->display[ "page_$area" ] ? '' : $html;
    }

    /**
     * The area of a template part: written on the block, or the one the theme gives the part.
     *
     * @param array $attrs Block attributes
     *
     * @return string
     */
    private function area_of( array $attrs ) {
        foreach ( [ 'area', 'tagName', 'slug' ] as $name ) {
            if ( in_array( $attrs[ $name ] ?? '', [ 'header', 'footer' ], true ) ) {
                return $attrs[ $name ];
            }
        }

        $part = empty( $attrs['slug'] ) ? null : get_block_template( ( $attrs['theme'] ?? get_stylesheet() ) . '//' . $attrs['slug'], 'wp_template_part' );

        return $part ? (string) $part->area : '';
    }

    /**
     * Mark a page that opens without its title, and only a profile as a profile.
     *
     * @since WPUF_SINCE
     *
     * @param string[] $classes Body classes
     *
     * @return string[]
     */
    public function body_class( $classes ) {
        $is_profile = '' !== $this->finder->profile_key();

        // The module takes any query string on the page (`?dir_page=2`) for a profile.
        if ( ! $is_profile ) {
            $classes = array_diff( $classes, [ 'wpuf-single-user-profile', 'wpuf-viewing-profile' ] );
        }

        if ( ! $this->display[ $is_profile ? 'page_profile_title' : 'page_title' ] ) {
            $classes[] = self::NO_TITLE;
        }

        return $classes;
    }

    /**
     * The width, and what a classic theme or a title needs hidden.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function print_style() {
        /**
         * Filters what the page of a User Directory calls its site header, site
         * footer and page title, for a theme with names of its own.
         *
         * @since WPUF_SINCE
         *
         * @param array $selectors CSS selectors by `page_header`, `page_footer`, `page_title`
         */
        $selectors = array_map( 'wp_strip_all_tags', (array) apply_filters( 'wpuf_ud_page_selectors', self::SELECTORS ) ) + self::SELECTORS;
        $css       = $this->width_css() . $this->title_css( $selectors['page_title'] ) . $this->space_css( $selectors );

        foreach ( [ 'page_header', 'page_footer' ] as $part ) {
            if ( ! $this->display[ $part ] && ! wp_is_block_theme() ) {
                $css .= $selectors[ $part ] . '{display:none!important}';
            }
        }

        if ( ! $this->display['page_title'] || ! $this->display['page_profile_title'] ) {
            $css .= '.' . self::NO_TITLE . ' :is(' . $selectors['page_title'] . ')' . self::OTHER_TITLES . '{display:none!important}';
        }

        if ( '' !== $css ) {
            // Our own rules, a number in px and selectors without tags.
            echo '<style id="wpuf-ud-page">' . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    /**
     * The page title as a heading of the directory: its font, a size that fits.
     * The module makes every title 60px, with !important; blocks and the classic
     * UI keep that, so an id in :not() outranks it here. Centred over the list and a
     * profile alike; a wrapper around the title stays as it is.
     *
     * @param string $selector What the page calls its title
     *
     * @return string
     */
    private function title_css( $selector ) {
        return 'body:not(#wpuf-ud) :is(' . $selector . '):not(header,.entry-header,:has(h1,h2,h3))' . self::OTHER_TITLES . '{'
            . 'font:700 clamp(22px,14px + 2.4vw,30px)/1.25 "Plus Jakarta Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif!important;'
            . 'color:' . $this->title_color . '!important;margin:0 auto!important;padding:0 0 20px!important;text-align:center!important}';
    }

    /**
     * Without the site header the room a theme leaves under it is an empty band,
     * and so is the room above a footer that is not there. What the content of the
     * page stands in loses it, and the page gets one small edge. Where something
     * else stands above the content (a banner, breadcrumbs) the theme's room stays.
     * A block theme can have the title in a group of its own before the content.
     *
     * @param array $selectors What the page calls its parts
     *
     * @return string
     */
    private function space_css( array $selectors ) {
        $holder  = ':is(.entry-content,.wp-block-post-content,.page-content)';
        $content = $holder . ' .wpuf-ud-root';
        $css     = '';

        // A classic theme still prints the part, hidden; a block theme does not build it.
        $no_room = function ( $part ) use ( $selectors ) {
            return self::NO_ROOM . ( wp_is_block_theme() || ! $selectors[ $part ] ? '' : ',' . $selectors[ $part ] );
        };

        if ( ! $this->display['page_header'] ) {
            $alone = ':not(:has(:not(' . $no_room( 'page_header' ) . ')~* ' . $content . '))';
            $group = ' .wp-block-group:has(.wp-block-post-title):has(~' . $content . '):not(.has-background)';
            $body  = 'body' . $alone;
            // Without the title nothing is left to keep apart either (.hero-section: what Blocksy puts it in).
            $bare = 'body.' . self::NO_TITLE . $alone;
            $css .= $body . ' :has(' . $content . '),' . $body . $group . '{margin-top:0!important;padding-top:0!important}'
                . $bare . ' ' . $holder . ':has(.wpuf-ud-root){margin-top:0!important}'
                . $bare . ' .hero-section:not(:has(img)):has(~' . $content . '){margin-bottom:0!important}'
                . $body . $group . '>.wp-block-spacer:first-child,' . $bare . $group . '>.wp-block-spacer{display:none!important}'
                . $body . '>:has(' . $content . '){padding-top:' . self::EDGE . '!important}';
        }

        if ( ! $this->display['page_footer'] ) {
            $last = ':has(' . $content . '):not(:has(~:not(' . $no_room( 'page_footer' ) . ')))';
            $css .= 'body ' . $last . '{margin-bottom:0!important;padding-bottom:0!important}'
                . 'body>' . $last . '{padding-bottom:' . self::EDGE . '!important}';
        }

        return $css;
    }

    /**
     * Room for the directory whatever the theme gives a page: what it stands in
     * loses its limit, the directory gets its own, for the list and a profile alike.
     *
     * @return string
     */
    private function width_css() {
        if ( 'theme' === $this->display['page_width'] ) {
            return '';
        }

        $width = 'custom' === $this->display['page_width'] ? 'min(' . (int) $this->display['page_max_width'] . 'px,' . self::FULL_WIDTH . ')' : self::FULL_WIDTH;

        return 'body :has(.wpuf-ud-root){max-width:none!important}'
            . ':is(.wpuf-frontend.wpuf-ud-root,.wpuf-ud-tag-list.alignwide){width:auto!important;max-width:' . $width . '!important;margin-inline:auto!important;inset-inline:auto!important;transform:none!important}'
            // A profile has a limit of its own (user-directory.css).
            . '.wpuf-ud-root .wpuf-ud-profile{max-width:none!important}';
    }
}
