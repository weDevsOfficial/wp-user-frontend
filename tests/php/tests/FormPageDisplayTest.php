<?php

use WeDevs\Wpuf\Frontend\Directory\Directory_Finder;
use WeDevs\Wpuf\Frontend\Directory\Page_Frame;
use WeDevs\Wpuf\Frontend\Forms\Form_Page;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Platform\UserDirectory\PageDisplay;

/**
 * The page around a post or registration form: its width, and the site header,
 * site footer and page title a form's settings leave out.
 *
 * @covers \WeDevs\Wpuf\Frontend\Forms\Form_Page
 * @covers \WeDevs\Wpuf\Frontend\Directory\Page_Frame
 */
class FormPageDisplayTest extends WP_UnitTestCase {

    public function tear_down() {
        $_GET = [];
        parent::tear_down();
    }

    private function form( $settings = null, $type = 'wpuf_forms' ) {
        $id = self::factory()->post->create( [ 'post_type' => $type, 'post_status' => 'publish' ] );

        if ( null !== $settings ) {
            update_post_meta( $id, 'wpuf_form_settings', $settings );
        }

        return $id;
    }

    /**
     * Open a page and start the service; the parts the new UI draws, all by default.
     */
    private function open( $content, array $get = [], $parts = null ) {
        $renderer = $this->createMock( Renderer::class );
        $renderer->method( 'mounts' )->willReturnCallback(
            function ( $part ) use ( $parts ) {
                return null === $parts || in_array( $part, $parts, true );
            }
        );
        $frame = new Page_Frame( wpuf()->platform()->get( Directory_Finder::class ), $renderer, new Form_Page() );

        $this->go_to( get_permalink( self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => $content ] ) ) );
        $_GET = $get;
        $frame->start();

        return $frame;
    }

    private function css( $frame ) {
        return false === has_action( 'wp_head', [ $frame, 'print_style' ] ) ? null : get_echo( [ $frame, 'print_style' ] );
    }

    public function test_both_builders_show_the_settings() {
        foreach ( [ 'wpuf_form_builder_settings_display', 'wpuf_registration_form_builder_settings_display' ] as $filter ) {
            $display = apply_filters( $filter, [ 'section' => [ 'style' => [ 'label' => 'Style' ] ] ] );

            $this->assertSame( 'Style', $display['section']['style']['label'], 'the other sections stay' );
            $this->assertSame( PageDisplay::WIDTHS, array_keys( $display['section']['page_display']['fields']['page_width']['options'] ) );
        }

        $this->assertSame( 'x', ( new Form_Page() )->add_settings( 'x' ), 'a filter that answers with something else' );

        add_filter( 'wpuf_ui', function () { return 'classic'; } );
        $this->assertSame( [ 'section' => [] ], ( new Form_Page() )->add_settings( [ 'section' => [] ] ), 'no effect there, so not shown' );
    }

    public function test_a_form_saved_before_these_settings_leaves_its_page_alone() {
        foreach ( [ null, '', [ 'form_layout' => 'layout2' ], [ 'page_width' => 'theme', 'hide_site_header' => 'off', 'hide_page_title' => 'false' ] ] as $settings ) {
            $this->assertNull( $this->css( $this->open( '[wpuf_form id="' . $this->form( $settings ) . '"]' ) ) );
        }
    }

    public function test_each_setting_changes_its_part_only() {
        switch_theme( 'default' );
        $css = function ( array $settings ) {
            return $this->css( $this->open( '[wpuf_form id="' . $this->form( $settings ) . '"]' ) );
        };

        // As the React builder (true, stored as "true") and the REST routes store a toggle.
        foreach ( [ 'on', 'true', true ] as $on ) {
            $this->assertStringContainsString( Page_Frame::SELECTORS['page_header'] . '{display:none!important}', $css( [ 'hide_site_header' => $on ] ) );
        }

        $footer = $css( [ 'hide_site_footer' => 'on' ] );
        $this->assertStringContainsString( Page_Frame::SELECTORS['page_footer'] . '{display:none!important}', $footer );
        $this->assertStringNotContainsString( Page_Frame::SELECTORS['page_header'] . '{display:none!important}', $footer );
        $this->assertStringNotContainsString( 'max-width', $footer );

        $this->assertStringContainsString( Form_Page::ROOT . '{width:auto!important;max-width:' . Page_Frame::FULL_WIDTH, $css( [ 'page_width' => 'full' ] ) );
        $this->assertStringContainsString( ':is(' . Page_Frame::SELECTORS['page_title'] . ')' . Page_Frame::OTHER_TITLES . '{max-width:' . Page_Frame::FULL_WIDTH, $css( [ 'page_width' => 'full' ] ), 'the title lines up' );
        $this->assertStringContainsString( 'max-width:min(900px,', $css( [ 'page_width' => 'custom', 'page_max_width' => '900' ] ) );
        $this->assertStringContainsString( 'max-width:min(2400px,', $css( [ 'page_width' => 'custom', 'page_max_width' => '99999' ] ), 'never wider than the limit' );
        $this->assertStringContainsString( 'max-width:min(1200px,', $css( [ 'page_width' => 'custom', 'page_max_width' => '1px;}body{display:none' ] ), 'a number or the default' );
    }

    public function test_the_page_title_is_hidden_or_left_to_the_theme() {
        $hidden = $this->open( '[wpuf_form id="' . $this->form( [ 'hide_page_title' => 'on' ] ) . '"]' );
        $this->assertContains( Page_Frame::NO_TITLE, $hidden->body_class( [] ) );

        // An id in the address (edit links, tracking) is no member profile here.
        $shown = $this->open( '[wpuf_form id="' . $this->form( [ 'page_width' => 'full' ] ) . '"]', [ 'id' => '5' ] );
        $this->assertSame( [ 'wpuf-viewing-profile' ], $shown->body_class( [ 'wpuf-viewing-profile' ] ) );
        $this->assertStringNotContainsString( 'font:', $this->css( $shown ), 'the look of a directory title' );
        $this->assertStringNotContainsString( Page_Frame::NO_TITLE, $this->css( $shown ) );
    }

    public function test_only_a_form_the_new_ui_draws_changes_its_page() {
        $post = $this->form( [ 'page_width' => 'full' ] );
        $reg  = $this->form( [ 'page_width' => 'custom', 'page_max_width' => 700 ], 'wpuf_profile' );

        $this->assertStringContainsString( '700px', $this->css( $this->open( "[wpuf_profile type=\"registration\" id=\"$reg\"]", [], [ 'registration' ] ) ) );
        $this->assertStringContainsString( '700px', $this->css( $this->open( "[wpuf_profile type=\"profile\" id=\"$reg\"]", [], [ 'profile' ] ) ) );
        $this->assertStringContainsString( '700px', $this->css( $this->open( "[wpuf_profile id=\"$reg\"][wpuf_form id=\"$post\"]" ) ), 'the first form decides' );

        foreach ( [ "[wpuf_profile id=\"$post\"]", "[wpuf_form id=\"$reg\"]", '[wpuf_form]', '[wpuf_form id="999999"]', "[[wpuf_form id=\"$post\"]]", '<!-- wp:wpuf/post-form {"formId":"' . $post . '"} /-->', 'text' ] as $content ) {
            $this->assertNull( $this->css( $this->open( $content ) ), $content );
        }

        $this->assertNull( $this->css( $this->open( "[wpuf_form id=\"$post\"]", [], [ 'user_directory' ] ) ), 'a form the classic template draws' );

        add_filter( 'wpuf_ui', function () { return 'classic'; } );
        $this->assertNull( $this->css( $this->open( "[wpuf_form id=\"$post\"]" ) ) );
    }
}
