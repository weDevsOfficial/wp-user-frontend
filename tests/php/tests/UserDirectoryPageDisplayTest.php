<?php
/**
 * The page around a User Directory: what the setup screen saves, and the width,
 * site header, site footer, page title and search box of the page.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Directory\Directory_Finder;
use WeDevs\Wpuf\Frontend\Directory\Page_Frame;
use WeDevs\Wpuf\Frontend\Forms\Form_Page;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;
use WeDevs\Wpuf\Platform\UserDirectory\PageDisplay;

/**
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\PageDisplay
 * @covers \WeDevs\Wpuf\Frontend\Directory\Page_Frame
 * @covers \WeDevs\Wpuf\Frontend\Directory\Directory_Finder
 */
class UserDirectoryPageDisplayTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }
    }

    public function tear_down() {
        $_GET = [];
        parent::tear_down();
    }

    private function service() {
        return wpuf()->platform()->get( DirectoryService::class );
    }

    private function directory( array $settings = [] ) {
        return (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', array_merge( $this->service()->defaults(), [ 'roles' => [ 'all' ] ], $settings ) );
    }

    /**
     * Open a page and start the service, with the React directory built or not.
     */
    private function open( $content, array $get = [], $mounts = true ) {
        $renderer = $this->createMock( Renderer::class );
        $renderer->method( 'mounts' )->willReturn( $mounts );
        $frame = new Page_Frame( wpuf()->platform()->get( Directory_Finder::class ), $renderer, new Form_Page() );

        $this->go_to( get_permalink( self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => $content ] ) ) );
        $_GET = $get;
        $frame->start();

        return $frame;
    }

    private function style( $frame ) {
        return false === has_action( 'wp_head', [ $frame, 'print_style' ] ) ? null : get_echo( [ $frame, 'print_style' ] );
    }

    private function hides_title( $frame ) {
        return in_array( Page_Frame::NO_TITLE, $frame->body_class( [] ), true );
    }

    public function test_the_setup_screen_saves_valid_values_only() {
        $id    = $this->directory();
        $saved = $this->service()->save(
            $id, '', [
                'page_width'         => 'custom',
                'page_max_width'     => '99999',
                'page_header'        => '0',
                'page_footer'        => false,
                'page_title'         => [ 'x' ],
                'enable_search'      => false,
                'search_placeholder' => '<b>Find</b> a "member"',
                'page_script'        => 'x',
            ]
        );
        $this->assertSame( $id, (int) $saved );

        $settings = $this->service()->get( $id )['settings'];
        $this->assertSame( [ 'custom', PageDisplay::MAX_WIDTH, false, false, true, false ], array_values( PageDisplay::of( $settings ) ) );
        $this->assertFalse( $settings['enable_search'] );
        $this->assertSame( 'Find a "member"', $settings['search_placeholder'] );
        $this->assertArrayNotHasKey( 'page_script', $settings );

        $this->service()->save( $id, '', [ 'page_width' => '100%;}' ] );
        $this->assertSame( 'custom', $this->service()->get( $id )['settings']['page_width'] );
    }

    public function test_a_directory_saved_before_these_settings_leaves_its_page_alone() {
        $id    = (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Old', [ 'roles' => [ 'all' ] ] );
        $frame = $this->open( "[wpuf_user_listing id=\"$id\"]" );

        $this->assertStringNotContainsString( 'max-width', $this->style( $frame ) );
        $this->assertStringNotContainsString( '#masthead', $this->style( $frame ) );
        $this->assertFalse( $this->hides_title( $frame ) );
        $this->assertTrue( $this->hides_title( $this->open( "[wpuf_user_listing id=\"$id\"]", [ 'user_id' => '1' ] ) ), 'no title above a profile, as before' );
        $this->assertFalse( has_filter( 'pre_render_block', [ $frame, 'drop_part' ] ) );
    }

    public function test_only_the_page_of_a_directory_the_new_ui_draws_is_changed() {
        $id = $this->directory( [ 'page_width' => 'full' ] );

        $this->assertNull( $this->style( $this->open( 'No directory here.' ) ) );
        $this->assertNull( $this->style( $this->open( '[wpuf_user_listing id="999999"]' ) ) );
        $this->assertNull( $this->style( $this->open( "[wpuf_user_listing id=\"$id\"]", [], false ) ) );
        $this->assertStringContainsString( '.wpuf-ud-root', $this->style( $this->open( "Text [wpuf_user_listing id=\"$id\"]" ) ) );

        add_filter( 'wpuf_ui', function () { return 'classic'; } );
        $this->assertNull( $this->style( $this->open( "[wpuf_user_listing id=\"$id\"]" ) ), 'the classic UI' );
    }

    public function test_the_width() {
        $full   = $this->directory( [ 'page_width' => 'full' ] );
        $custom = $this->directory( [ 'page_width' => 'custom', 'page_max_width' => 1400 ] );

        $this->assertStringContainsString( 'max-width:' . Page_Frame::FULL_WIDTH . '!important', $this->style( $this->open( "[wpuf_user_listing id=\"$full\"]" ) ) );
        $this->assertStringContainsString( '.wpuf-ud-profile{max-width:none!important}', $this->style( $this->open( "[wpuf_user_listing id=\"$full\"]", [ 'user_id' => '1' ] ) ), 'a profile too' );
        // The first directory on a page decides.
        $this->assertStringContainsString( 'max-width:min(1400px,', $this->style( $this->open( "[wpuf_user_listing id=\"$custom\"][wpuf_user_listing id=\"$full\"]" ) ) );
    }

    /**
     * A tag list has the colours of its directory everywhere, its width on the directory's page only.
     */
    public function test_a_tag_list_looks_like_its_directory() {
        if ( ! wpuf()->platform()->get( Renderer::class )->mounts( 'user_directory' ) ) {
            $this->markTestSkipped( 'The user directory app is not built.' );
        }

        $id   = $this->directory( [ 'color_source' => 'custom', 'primary_color' => '#5b21b6' ] );
        $none = [ 'class' => '', 'style' => '' ];
        $look = function ( $directory ) use ( $none ) {
            return apply_filters( 'wpuf_ud_tag_list_look', $none, $directory );
        };

        $this->open( '[wpuf_user_listing id="' . $id . '"]' );
        $this->assertSame( 'wpuf-ud-tag-list--directory alignwide', $look( $id )['class'] );
        $this->assertStringContainsString( '--wpuf-fe-primary:#5b21b6', $look( $id )['style'] );

        $this->open( 'Another page' );
        $this->assertSame( 'wpuf-ud-tag-list--directory', $look( $id )['class'] );
        $this->assertSame( $none, $look( 0 ), 'no directory named' );
        $this->assertSame( $none, $look( PHP_INT_MAX ), 'no such directory' );
    }

    public function test_the_title_has_a_switch_for_the_list_and_one_for_a_profile() {
        foreach ( [ [ true, false ], [ false, true ] ] as list( $list, $profile ) ) {
            $id      = $this->directory( [ 'page_title' => $list, 'page_profile_title' => $profile ] );
            $content = "[wpuf_user_listing id=\"$id\"]";

            $this->assertSame( ! $list, $this->hides_title( $this->open( $content ) ) );
            $this->assertSame( ! $profile, $this->hides_title( $this->open( $content, [ 'user_id' => '1' ] ) ) );
            // The style is there for both: a profile opens without loading a page.
            $this->assertStringContainsString( '.' . Page_Frame::NO_TITLE . ' :is(', $this->style( $this->open( $content ) ) );
        }
    }

    public function test_only_the_settings_decide_about_the_title_where_the_new_ui_draws_the_directory() {
        // Pro's module takes the place of free's and has a copy of its own.
        $pro     = defined( 'WPUF_PRO_ROOT' );
        require_once $pro ? WPUF_PRO_ROOT . '/modules/user-directory/includes/DirectoryStyles.php' : WPUF_ROOT . '/modules/user-directory/DirectoryStyles.php';
        $class   = $pro ? '\WPUF\UserDirectory\DirectoryStyles' : '\WeDevs\Wpuf\Modules\User_Directory\DirectoryStyles';
        $module  = new $class();
        $content = '[wpuf_user_listing id="' . $this->directory( [ 'page_profile_title' => true ] ) . '"]';
        $title   = function ( $uri ) use ( $module ) {
            $_SERVER['REQUEST_URI'] = $uri;

            return $module->filter_single_post_title( 'Members' );
        };

        // The module alone: no title around a profile.
        $this->open( $content, [], false );
        $slug = get_queried_object()->post_name;
        $this->assertSame( '', $title( "/$slug/jane/" ) );

        $frame = $this->open( $content );
        $slug  = get_queried_object()->post_name;
        $this->assertSame( 'Members', $title( "/$slug/jane/" ) );
        $this->assertSame( [ 'page' ], array_values( $frame->body_class( [ 'page', 'wpuf-viewing-profile' ] ) ), 'a query string is not a profile' );
    }

    public function test_a_block_theme_does_not_build_the_header_and_footer() {
        switch_theme( 'twentytwentyfive' );
        $frame = $this->open( '[wpuf_user_listing id="' . $this->directory( [ 'page_header' => false ] ) . '"]' );
        $part  = function ( $attrs, $name = 'core/template-part' ) use ( $frame ) {
            return $frame->drop_part( null, [ 'blockName' => $name, 'attrs' => $attrs ] );
        };

        $this->assertSame( '', $part( [ 'slug' => 'header' ] ) );
        $this->assertSame( '', $part( [ 'slug' => 'top', 'tagName' => 'header' ] ) );
        $this->assertSame( '', $part( [ 'slug' => 'vertical-header' ] ), 'the area the theme gives the part' );
        $this->assertNull( $part( [ 'slug' => 'footer' ] ), 'still switched on' );
        $this->assertNull( $part( [ 'slug' => 'sidebar' ] ) );
        $this->assertNull( $part( [], 'core/paragraph' ) );
        $this->assertStringNotContainsString( '#masthead', $this->style( $frame ) );
    }

    public function test_a_classic_theme_hides_them_and_a_site_can_name_its_own() {
        switch_theme( 'default' );
        $id = $this->directory( [ 'page_header' => false, 'page_footer' => false ] );
        $this->assertFalse( wp_is_block_theme() );

        $css = $this->style( $this->open( "[wpuf_user_listing id=\"$id\"]" ) );
        $this->assertStringContainsString( Page_Frame::SELECTORS['page_header'] . '{display:none!important}', $css );
        $this->assertStringContainsString( Page_Frame::SELECTORS['page_footer'] . '{display:none!important}', $css );

        add_filter(
            'wpuf_ud_page_selectors', function ( $selectors ) {
                return [ 'page_header' => '.my-top>nav</style><script>' ] + $selectors;
            }
        );
        $css = $this->style( $this->open( "[wpuf_user_listing id=\"$id\"]" ) );
        $this->assertStringContainsString( '.my-top>nav{display:none!important}', $css );
        $this->assertStringNotContainsString( '<script', $css );
    }

    public function test_the_room_for_a_header_or_footer_that_is_off_goes_too() {
        $css = function ( array $settings ) {
            return $this->style( $this->open( '[wpuf_user_listing id="' . $this->directory( $settings ) . '"]' ) );
        };

        foreach ( [ 'twentytwentyfive', 'default' ] as $theme ) {
            switch_theme( $theme );

            $none = $css( [] );
            $this->assertStringNotContainsString( 'margin-top:0', $none, 'a page with its header keeps the room of the theme' );
            $this->assertStringNotContainsString( 'padding-bottom:', $none );

            $no_header = $css( [ 'page_header' => false ] );
            $this->assertStringContainsString( '{margin-top:0!important;padding-top:0!important}', $no_header );
            $this->assertStringContainsString( '{padding-top:' . Page_Frame::EDGE . '!important}', $no_header );
            $this->assertStringNotContainsString( 'padding-bottom:', $no_header, 'the footer is still there' );

            $no_footer = $css( [ 'page_footer' => false ] );
            $this->assertStringContainsString( '{padding-bottom:' . Page_Frame::EDGE . '!important}', $no_footer );
            $this->assertStringNotContainsString( 'margin-top:0', $no_footer );
        }
    }

    public function test_without_the_search_box_a_search_in_the_request_is_not_used() {
        self::factory()->user->create( [ 'display_name' => 'Zoe Unique' ] );
        self::factory()->user->create( [ 'display_name' => 'Adam Other' ] );
        $members = wpuf()->platform()->get( MemberService::class );
        $total   = function ( $on ) use ( $members ) {
            $id = $this->directory( [ 'enable_search' => $on ] );

            return $members->members( $id, $members->settings( $id ), [ 'search' => 'Zoe Unique' ] )['total'];
        };

        $this->assertSame( 1, $total( true ) );
        $this->assertGreaterThan( 1, $total( false ) );
    }

    private function mount_style( array $settings ) {
        return wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Directory\Mount_Style::class )->of( $settings );
    }

    public function test_the_colours_are_the_plugins_own_until_picked() {
        $this->assertSame( '', $this->mount_style( [] ), 'never saved' );
        $this->assertSame( '', $this->mount_style( [ 'color_source' => 'default', 'primary_color' => '#ff0000' ] ) );

        $css = $this->mount_style( [ 'color_source' => 'custom', 'primary_color' => '#2563eb', 'border_color' => '' ] );
        $this->assertStringContainsString( '--wpuf-fe-primary:#2563eb;', $css );
        $this->assertStringContainsString( '--wpuf-fe-primary-hover:', $css );
        $this->assertStringNotContainsString( 'border', $css, 'an empty colour keeps the default' );
        $this->assertStringNotContainsString( 'soft', $css );

        // Settings > Appearance is not a directory's.
        update_option( 'wpuf_appearance', [ 'color_source' => 'custom', 'primary_color' => '#ff0000' ] );
        $this->assertSame( '', $this->mount_style( [] ) );
    }

    public function test_the_directorys_own_variables_follow_the_picked_colours() {
        $css = $this->mount_style( [ 'color_source' => 'custom', 'text_color' => '#eeeeee', 'background_color' => '#101010' ] );

        $this->assertStringContainsString( '--wpuf-ud-own-text:#eeeeee;', $css );
        $this->assertStringContainsString( '--wpuf-ud-own-surface:#101010;', $css );
        $this->assertStringContainsString( '--wpuf-ud-own-soft:color-mix(in srgb, #eeeeee 3%, #101010);', $css );
    }

    public function test_only_colours_are_saved_and_printed() {
        $id = $this->directory();
        $this->service()->save( $id, '', [ 'color_source' => 'custom', 'primary_color' => 'red;}body{x', 'text_color' => '#123456', 'muted_color' => [ '#fff' ] ] );
        $settings = $this->service()->get( $id )['settings'];

        $style    = \WeDevs\Wpuf\Platform\UserDirectory\DirectoryStyle::of( $settings );

        $this->assertSame( [ 'custom', '', '#123456', '' ], [ $style['color_source'], $style['primary_color'], $style['text_color'], $style['muted_color'] ] );
        $this->assertStringNotContainsString( 'body', $this->mount_style( [ 'color_source' => 'custom', 'primary_color' => 'red;}body{x' ] ) );

        $html = wpuf()->platform()->get( Renderer::class )->markup( 'user_directory', [], '', 'x', '--a:"b";' );
        $this->assertStringContainsString( 'style="--a:&quot;b&quot;;"', $html );
        $this->assertStringNotContainsString( 'style=', wpuf()->platform()->get( Renderer::class )->markup( 'user_directory', [] ) );
    }

    public function test_the_corners() {
        $this->assertSame( '', $this->mount_style( [ 'corner_style' => 'soft' ] ) );
        $this->assertSame( '', $this->mount_style( [ 'corner_style' => '9px;}' ] ) );
        $this->assertStringContainsString( '--wpuf-fe-radius:0px;', $this->mount_style( [ 'corner_style' => 'square' ] ) );
        $this->assertStringContainsString( '--wpuf-fe-radius:20px;', $this->mount_style( [ 'corner_style' => 'round' ] ) );
        $this->assertStringContainsString( '--wpuf-ud-own-photo:0px;--wpuf-ud-own-pill:0px;', $this->mount_style( [ 'corner_style' => 'square' ] ) );
    }

    public function test_the_default_cover() {
        $image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
        $page  = self::factory()->post->create();

        $this->assertSame( '', $this->mount_style( [ 'cover_style' => 'plain', 'cover_image' => $image ] ) );
        $this->assertStringContainsString( '--wpuf-ud-own-cover:linear-gradient(', $this->mount_style( [ 'cover_style' => 'color' ] ) );
        $this->assertMatchesRegularExpression( '#^--wpuf-ud-own-cover:url\("https?://[^"]+canola[^"]*\.jpg"\) center / cover no-repeat;$#', $this->mount_style( [ 'cover_style' => 'image', 'cover_image' => $image ] ) );

        // No image, one that is gone, and a post that is none: the plain cover.
        foreach ( [ 0, 999999, $page, 'x' ] as $id ) {
            $this->assertSame( '', $this->mount_style( [ 'cover_style' => 'image', 'cover_image' => $id ] ) );
        }

        // Nothing in the URL ends the string or the attribute.
        add_filter( 'wp_get_attachment_image_src', function () { return [ 'https://example.org/a".jpg\\");}</style><b x=\'', 1, 1, false ]; } );
        $css = $this->mount_style( [ 'cover_style' => 'image', 'cover_image' => $image ] );
        $this->assertSame( 2, substr_count( $css, '"' ) );
        $this->assertStringNotContainsString( '\\', $css );
        $this->assertStringNotContainsString( '<', $css );
    }

    public function test_corners_and_cover_are_saved_valid_only() {
        $id = $this->directory();
        $this->service()->save( $id, '', [ 'corner_style' => 'round', 'cover_style' => 'video', 'cover_image' => '12' ] );
        $settings = $this->service()->get( $id )['settings'];

        $this->assertSame( [ 'round', 'plain', 12 ], [ $settings['corner_style'], $settings['cover_style'], $settings['cover_image'] ] );
    }

    public function test_the_page_title_has_the_look_of_the_directory() {
        $title = function ( array $settings ) {
            $id = $this->directory( $settings );
            preg_match( '/:not\(header,\.entry-header,[^{]*\{([^}]*)\}/', $this->style( $this->open( "[wpuf_user_listing id=\"$id\"]" ) ), $found );

            return $found[1] ?? '';
        };

        $this->assertStringContainsString( 'Plus Jakarta Sans', $title( [] ) );
        $this->assertStringContainsString( 'color:#111827!important', $title( [] ) );
        $this->assertStringContainsString( 'color:#0d47a1!important', $title( [ 'color_source' => 'custom', 'text_color' => '#0d47a1' ] ) );
        $this->assertStringContainsString( 'color:#111827!important', $title( [ 'color_source' => 'custom', 'primary_color' => '#ff0000' ] ) );
        $this->assertStringContainsString( 'color:inherit!important', $title( [ 'color_source' => 'theme' ] ) );
    }

    public function test_the_modules_title_style_stays_off_the_page_of_the_new_ui() {
        $pro = defined( 'WPUF_PRO_ROOT' );
        require_once $pro ? WPUF_PRO_ROOT . '/modules/user-directory/includes/DirectoryStyles.php' : WPUF_ROOT . '/modules/user-directory/DirectoryStyles.php';
        $class   = $pro ? '\WPUF\UserDirectory\DirectoryStyles' : '\WeDevs\Wpuf\Modules\User_Directory\DirectoryStyles';
        $module  = new $class();
        $content = '[wpuf_user_listing id="' . $this->directory() . '"]';
        $printed = function () use ( $module ) {
            $GLOBALS['post'] = get_queried_object();

            return get_echo( [ $module, 'add_styles' ] );
        };

        // Not drawn by the new UI (a block, the classic UI): as before.
        $this->open( $content, [], false );
        $this->assertStringContainsString( 'font-size: 60px', $printed() );

        $this->open( $content );
        $this->assertStringNotContainsString( '60px', $printed() );
    }

    /** A post list of another plugin in the page's content has titles with the same class names. */
    public function test_titles_in_the_content_of_the_page_are_left_alone() {
        $css = $this->style( $this->open( '[wpuf_user_listing id="' . $this->directory( [ 'page_title' => false ] ) . '"]' ) );

        preg_match_all( '/:is\(\.entry-title[^{]*/', $css, $rules );
        $this->assertCount( 2, $rules[0], 'the look of the title, and hiding it' );

        foreach ( $rules[0] as $rule ) {
            $this->assertStringContainsString( '.entry-content *,.wp-block-post-content *', $rule );
        }
    }
}
