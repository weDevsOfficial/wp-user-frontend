<?php
/**
 * Single React admin app (task 5d): app page, routes, redirects, menu links,
 * notice isolation.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\App\AppPage;
use WeDevs\Wpuf\Admin\Screens\Registry;
use WeDevs\Wpuf\Admin\Screens\Screen;

/**
 * Admin app tests.
 */
class AdminAppTest extends WP_UnitTestCase {

    /**
     * Script and style queues before the test (the app page load enqueues the
     * screens' bundles).
     *
     * @var array
     */
    private $queues = [];

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->queues = [ wp_scripts()->queue, wp_styles()->queue ];
    }

    public function tear_down() {
        remove_all_filters( 'wpuf_admin_app_enabled' );
        remove_all_filters( 'wpuf_admin_app_routes' );
        wp_scripts()->queue = $this->queues[0];
        wp_styles()->queue  = $this->queues[1];
        parent::tear_down();
    }

    private function app() {
        return wpuf()->platform()->get( AppPage::class );
    }

    public function test_app_url_points_at_the_top_level_page_with_a_hash_route() {
        $this->assertSame( admin_url( 'admin.php?page=wp-user-frontend' ) . '#/post-forms/12/edit', wpuf_admin_app_url( 'post-forms/12/edit' ) );
        $this->assertSame( admin_url( 'admin.php?page=wp-user-frontend' ) . '#/settings?tab=general', wpuf_admin_app_url( '/settings', [ 'tab' => 'general' ] ) );
    }

    public function test_redirect_url_carries_the_route_in_the_query() {
        $url = Registry::app_redirect_url( '/settings?tab=payments' );

        $this->assertStringStartsWith( admin_url( 'admin.php?page=wp-user-frontend' ), $url );
        $this->assertStringContainsString( 'wpuf_route=' . rawurlencode( '/settings?tab=payments' ), $url );
        $this->assertStringNotContainsString( '#', $url );
    }

    public function test_routes_list_every_screen_with_its_mode() {
        $routes = wp_list_pluck( $this->app()->routes(), 'mode', 'id' );

        foreach ( [ 'post-forms', 'post-form-new', 'post-form-edit', 'post-forms-ai', 'subscriptions', 'settings' ] as $id ) {
            $this->assertArrayHasKey( $id, $routes, $id );
        }

        // Settings, subscriptions and the form lists run in the app.
        foreach ( [ 'settings', 'subscriptions', 'post-forms', 'post-form-edit', 'post-forms-ai' ] as $id ) {
            $this->assertSame( 'app', $routes[ $id ], $id );
        }

        foreach ( $this->app()->routes() as $route ) {
            $this->assertSame( ! empty( $route['in_app'] ) ? 'app' : 'page', $route['mode'] );
            $this->assertStringStartsWith( admin_url(), $route['page'] );
            $this->assertArrayHasKey( 'app', $route, $route['id'] );

            // A page route only links to its page (Pro's old integration links): no bundle.
            if ( 'app' === $route['mode'] ) {
                $this->assertNotEmpty( $route['app'], $route['id'] );
            }
        }
    }

    public function test_old_builder_requests_map_to_builder_routes() {
        $forms = wpuf()->platform()->get( Registry::class )->get( 'wpuf-post-forms' );

        $this->assertInstanceOf( Screen::class, $forms );
        $this->assertSame( '/post-forms', $forms->app_route_for_request() );

        $_GET['action'] = 'edit';
        $_GET['id']     = '12';
        $this->assertSame( '/post-forms/12/edit', $forms->app_route_for_request() );

        // add-new: the load step creates the form and redirects to its builder.
        $_GET['action'] = 'add-new';
        unset( $_GET['id'] );
        $this->assertSame( '', $forms->app_route_for_request() );
        unset( $_GET['action'] );
    }

    public function test_ai_route_loads_the_ai_form_builder_for_its_form_type() {
        $fired   = did_action( 'wpuf_load_ai_form_builder_page' );
        $globals = wpuf()->platform()->get( \WeDevs\Wpuf\Admin\Screens\AiFormBuilder::class )->load_in_app_for( 'post' );

        $this->assertSame( $fired + 1, did_action( 'wpuf_load_ai_form_builder_page' ), 'the AI page load hook fires' );
        $this->assertSame( 'post', $globals['wpufAIFormBuilder']['formType'] );
        $this->assertSame( 'input', $globals['wpufAIFormBuilder']['stage'] );
        $this->assertSame( 'wpuf-post-forms-ai', wp_list_pluck( $this->app()->routes(), 'group', 'id' )['post-forms-ai'] );
    }

    public function test_builder_routes_have_their_own_load_group() {
        $groups = wp_list_pluck( $this->app()->routes(), 'group', 'id' );

        $this->assertSame( 'wpuf-post-forms', $groups['post-forms'] );
        $this->assertSame( 'wpuf-post-forms-builder', $groups['post-form-edit'] );
        $this->assertSame( 'wpuf-post-forms-builder', $groups['post-form-new'] );
        $this->assertArrayHasKey( 'wpuf-post-forms-builder', wpuf()->platform()->get( Registry::class )->get( 'wpuf-post-forms' )->app_groups() );
    }

    public function test_menu_rows_point_at_app_routes_only_when_in_app() {
        global $submenu;

        $submenu['wp-user-frontend'] = [ [ 'Post Forms', 'manage_options', 'wpuf-post-forms' ], [ 'Other', 'manage_options', 'wpuf-no-route' ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $this->app()->point_menu_rows_at_app();
        $this->assertSame( 'admin.php?page=wp-user-frontend#/post-forms', $submenu['wp-user-frontend'][0][2] );
        // A page no screen routes (Modules has a route with Pro, so not that one).
        $this->assertSame( 'wpuf-no-route', $submenu['wp-user-frontend'][1][2], 'rows without a route stay' );

        $submenu['wp-user-frontend'][0][2] = 'wpuf-post-forms'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        add_filter(
            'wpuf_admin_app_routes',
            function ( $routes ) {
                foreach ( $routes as $i => $route ) {
                    if ( 'post-forms' === $route['id'] ) {
                        $routes[ $i ]['mode'] = 'page';
                    }
                }

                return $routes;
            }
        );

        $this->app()->point_menu_rows_at_app();
        $this->assertSame( 'wpuf-post-forms', $submenu['wp-user-frontend'][0][2], 'page mode keeps the row' );
    }

    public function test_a_screen_load_cannot_remove_notices_for_the_other_routes() {
        $notice = function () {};
        add_action( 'admin_notices', $notice );

        $screen = new class() extends Screen {
            public function slug() {
                return 'test-app-screen';
            }

            public function render() {}

            public function load() {
                wpuf_remove_admin_notices();
                add_action( 'in_admin_header', 'wpuf_remove_admin_notices' );
            }

            public function app_routes() {
                return [ [ 'id' => 'test', 'path' => '/test', 'app' => 'test', 'in_app' => true ] ];
            }
        };
        wpuf()->platform()->get( Registry::class )->add( $screen );

        $this->app()->load();

        $this->assertNotFalse( has_action( 'admin_notices', $notice ), 'removed notice callback is back' );
        $this->assertFalse( has_action( 'in_admin_header', 'wpuf_remove_admin_notices' ), 'page-only header callback dropped' );
        $this->assertTrue( wp_script_is( AppPage::HANDLE, 'enqueued' ) );
        $this->assertStringContainsString( 'wpuf-admin-app', $this->app()->body_class( '' ) );
    }

    public function test_core_admin_sheets_are_never_held_for_one_route() {
        wp_register_style( 'wpuf-test-screen-sheet', 'https://example.org/a.css', [ 'buttons' ] );

        $screen = new class() extends Screen {
            public function slug() {
                return 'test-sheet-screen';
            }

            public function render() {}

            public function load() {
                wp_enqueue_style( 'wpuf-test-screen-sheet' );
            }

            public function app_routes() {
                return [ [ 'id' => 'sheet', 'path' => '/sheet', 'app' => 'sheet', 'in_app' => true ] ];
            }
        };
        wpuf()->platform()->get( Registry::class )->add( $screen );

        $this->app()->load();

        // WordPress prints `buttons` on every admin page (`colors` depends on it),
        // so a screen that also depends on it must not hold it for its own routes.
        $tag = "<link rel='stylesheet' id='buttons-css' href='https://example.org/buttons.css' />";
        $this->assertSame( $tag, $this->app()->route_style_tag( $tag, 'buttons' ) );
        $this->assertStringContainsString( '<template', $this->app()->route_style_tag( 'x', 'wpuf-test-screen-sheet' ) );
    }

    /**
     * A screen's bundle waits, with its inline scripts, until one of its routes opens. Not on the
     * page that opens with it, and not when an add-on's script needs it right away.
     */
    public function test_a_screen_bundle_waits_for_its_route() {
        $screen = new class() extends Screen {
            public function slug() {
                return 'zz-lazy';
            }

            public function render() {}

            public function load() {
                wp_register_script( 'zz-lazy-lib', WPUF_ASSET_URI . '/js/zz-lib.js', [ 'jquery' ], '1', true );
                wp_enqueue_script( 'zz-lazy', WPUF_ASSET_URI . '/js/zz.js', [ 'zz-lazy-lib', 'wpuf-admin-runtime' ], '1', true );
                wp_add_inline_script( 'zz-lazy', 'window.zzLazy = 1;', 'before' );
                wp_enqueue_script( 'zz-foreign', 'https://example.com/foreign.js', [], '1', true );
            }

            public function app_routes() {
                return [
                    [ 'id' => 'zz-lazy', 'path' => '/zz-lazy', 'title' => 'Lazy', 'app' => 'zz', 'in_app' => true ],
                ];
            }
        };
        $print  = function ( $route = '' ) use ( $screen ) {
            $_GET['wpuf_route']  = $route;
            wp_scripts()->queue = [];
            wp_scripts()->done  = [];
            $registry            = new Registry();
            $registry->add( $screen );
            $app = new AppPage( $registry, wpuf()->platform()->get( \WeDevs\Wpuf\Admin\BootPayload::class ) );
            $app->load();

            return function () use ( $app ) {
                ob_start();
                wp_scripts()->do_items();
                remove_filter( 'script_loader_tag', [ $app, 'route_script_tag' ], PHP_INT_MAX );
                unset( $_GET['wpuf_route'] );

                return ob_get_clean();
            };
        };

        $html = $print()();
        $this->assertMatchesRegularExpression( '#<template data-wpuf-route-script data-id="zz-lazy" data-screens="zz-lazy">.*zzLazy = 1.*/js/zz\.js.*</template>#s', $html );
        $this->assertStringContainsString( '<template data-wpuf-route-script data-id="zz-lazy-lib"', $html );
        $this->assertStringNotContainsString( 'data-id="zz-foreign"', $html, 'only our own files' );
        $this->assertStringNotContainsString( 'data-id="jquery', $html );
        $this->assertStringNotContainsString( 'data-id="wpuf-admin-runtime"', $html, 'the shared layer is on every route' );
        $this->assertLessThan( strpos( $html, 'data-id="zz-lazy"' ), strpos( $html, 'data-id="zz-lazy-lib"' ) );

        $this->assertStringNotContainsString( 'data-id="zz-lazy', $print( '/zz-lazy' )(), 'the page opens with this route' );

        $run = $print();
        wp_enqueue_script( 'zz-addon', 'https://example.com/addon.js', [ 'zz-lazy' ], '1', true );
        $this->assertStringNotContainsString( 'data-id="zz-lazy', $run(), 'an add-on needs it' );
    }

    /** A page another plugin adds opens as its own page unless it says that it runs in the app. */
    public function test_an_added_route_without_a_mode_opens_its_own_page() {
        add_filter(
            'wpuf_admin_app_routes',
            function ( $routes ) {
                $routes[] = [ 'id' => 'zz-own', 'path' => '/zz-own', 'title' => 'Own', 'screen' => 'zz-own' ];
                $routes[] = [ 'id' => 'zz-in', 'path' => '/zz-in', 'title' => 'In', 'screen' => 'zz-in', 'mode' => 'app', 'app' => 'zz' ];

                return $routes;
            }
        );

        $routes = array_column( $this->app()->routes(), null, 'id' );
        $this->assertSame( [ 'page', admin_url( 'admin.php?page=zz-own' ) ], [ $routes['zz-own']['mode'], $routes['zz-own']['page'] ] );
        $this->assertSame( 'app', $routes['zz-in']['mode'] );
        $this->assertSame( 'app', $routes['post-forms']['mode'] );
    }

    /**
     * The builder's load step runs once a request, and every screen that calls it gets its scripts.
     */
    public function test_a_second_builder_gets_the_scripts_too() {
        foreach ( [ 'first', 'second' ] as $time ) {
            wp_scripts()->queue = [];
            \WeDevs\Wpuf\Admin\Forms\Admin_Form_Builder::enqueue_app_assets();
            $this->assertContains( 'wpuf-form-builder-screen', wp_scripts()->queue, $time );
        }
    }

    public function test_the_media_window_has_its_styles_on_every_route() {
        $this->app()->load();

        // wp_enqueue_media() works once a request: the first screen that asks must not own the sheets.
        $this->assertTrue( wp_style_is( 'media-views', 'enqueued' ) );

        foreach ( [ 'media-views', 'imgareaselect' ] as $handle ) {
            $this->assertSame( 'tag', $this->app()->route_style_tag( 'tag', $handle ) );
        }
    }

    public function test_old_settings_and_subscriptions_requests_map_to_their_routes() {
        $registry = wpuf()->platform()->get( Registry::class );

        $_GET['tab'] = 'payments';
        $_GET['sub'] = 'wpuf_payment';
        $this->assertSame( '/settings?tab=payments&sub=wpuf_payment', $registry->get( 'wpuf-settings' )->app_route_for_request() );
        unset( $_GET['tab'], $_GET['sub'] );

        $_GET['action'] = 'edit';
        $_GET['id']     = '42';
        $this->assertSame( '/subscriptions?action=edit&id=42', $registry->get( 'wpuf_subscription' )->app_route_for_request() );
        unset( $_GET['action'], $_GET['id'] );
    }
}
