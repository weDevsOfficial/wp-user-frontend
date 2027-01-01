<?php
/**
 * The frontend layer's services, shared in the container
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Providers;

use WeDevs\Wpuf\Blocks\Block_Font;
use WeDevs\Wpuf\Frontend\Account\Account_Photos;
use WeDevs\Wpuf\Frontend\Account\Account_Service;
use WeDevs\Wpuf\Frontend\Appearance;
use WeDevs\Wpuf\Frontend\Directory\Mount_Style;
use WeDevs\Wpuf\Frontend\Directory\Directory_Finder;
use WeDevs\Wpuf\Frontend\Directory\Page_Frame;
use WeDevs\Wpuf\Frontend\Forms\Form_Page;
use WeDevs\Wpuf\Frontend\Forms\Form_Schema;
use WeDevs\Wpuf\Frontend\Forms\Submission_Service;
use WeDevs\Wpuf\Frontend\Forms\Upload_Service;
use WeDevs\Wpuf\Frontend\Login\Login_Schema;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Platform\Contracts\App_Renderer;
use WeDevs\Wpuf\Platform\Contracts\Form_Schema_Provider;
use WeDevs\Wpuf\Platform\Contracts\Rate_Limiter;
use WeDevs\Wpuf\Platform\REST\Controllers\AccountController;
use WeDevs\Wpuf\Platform\REST\Controllers\DashboardController;
use WeDevs\Wpuf\Platform\REST\Controllers\AuthController;
use WeDevs\Wpuf\Platform\REST\Controllers\LoginController;
use WeDevs\Wpuf\Platform\REST\Controllers\FormsPublicController;
use WeDevs\Wpuf\Platform\REST\Controllers\UploadsController;
use WeDevs\Wpuf\Platform\REST\Rate_Limit;
use WeDevs\Wpuf\Platform\ServiceProvider;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * Registers the classes `Frontend` and `Ajax` used to build with `new` as shared
 * services: one instance of each per request, so the AJAX layer reuses the
 * frontend's objects instead of building (and hooking) a second copy.
 *
 * SERVICES keys are the `wpuf()->frontend->{key}` names in the order `Frontend`
 * builds them. HANDLERS are the classes `Ajax` (and the payment page) build
 * with no container key.
 *
 * @since WPUF_SINCE
 */
class FrontendServiceProvider extends ServiceProvider {

    /**
     * Frontend container key => class.
     *
     * @since WPUF_SINCE
     */
    const SERVICES = [
        'frontend_form'      => \WeDevs\Wpuf\Frontend\Frontend_Form::class,
        'registration'       => \WeDevs\Wpuf\Frontend\Registration::class,
        'simple_login'       => \WeDevs\Wpuf\Free\Simple_Login::class,
        'frontend_account'   => \WeDevs\Wpuf\Frontend\Frontend_Account::class,
        'frontend_dashboard' => \WeDevs\Wpuf\Frontend\Frontend_Dashboard::class,
        'shortcode'          => \WeDevs\Wpuf\Frontend\Shortcode::class,
        'payment'            => \WeDevs\Wpuf\Frontend\Payment::class,
        'form_preview'       => \WeDevs\Wpuf\Frontend\Form_Preview::class,
        'user_directory'     => \WeDevs\Wpuf\Frontend\Frontend_User_Directory::class,
    ];

    /**
     * Handler classes with no container key.
     *
     * @since WPUF_SINCE
     */
    const HANDLERS = [
        \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler::class,
        \WeDevs\Wpuf\Frontend\Forms\Upload_Handler::class,
        \WeDevs\Wpuf\Frontend\Billing\Billing_Address::class,
        \WeDevs\Wpuf\Integrations\WPUF_ACF_Compatibility::class,
        \WeDevs\Wpuf\Widgets\Login_Widget::class,
    ];

    /**
     * Register each frontend class as a shared service.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register() {
        foreach ( array_merge( array_values( self::SERVICES ), self::HANDLERS ) as $class ) {
            if ( $this->container->has( $class ) ) {
                continue;
            }

            $this->share_tagged(
                $class,
                function () use ( $class ) {
                    return new $class();
                }
            );
        }

        $this->register_frontend();
    }

    /**
     * The class behind a frontend container key.
     *
     * @since WPUF_SINCE
     *
     * @param string $key Frontend key (`frontend_form`, `payment`, ...)
     *
     * @return string|null
     */
    /**
     * The services behind the React post form, login screens and account page and their
     * REST controllers (tagged RestRoute, registered by REST\Manager).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    private function register_frontend() {
        $this->container->share(
            Renderer::class,
            function () {
                return new Renderer();
            }
        );
        // The User Directory shortcode, and the page around it or around a form (width, site header, footer, title).
        $this->container->share(
            Directory_Finder::class,
            function ( $container ) {
                return new Directory_Finder( $container->get( DirectoryService::class ), $container->get( MemberService::class ) );
            }
        );
        $this->container->share(
            Mount_Style::class,
            function ( $container ) {
                return new Mount_Style( $container->get( Appearance::class ) );
            }
        );
        $this->share_tagged(
            Block_Font::class,
            function () {
                return new Block_Font();
            }
        );
        $this->share_tagged(
            Form_Page::class,
            function () {
                return new Form_Page();
            }
        );
        $this->share_tagged(
            Page_Frame::class,
            function ( $container ) {
                return new Page_Frame( $container->get( Directory_Finder::class ), $container->get( Renderer::class ), $container->get( Form_Page::class ) );
            }
        );
        $this->container->share(
            Appearance::class,
            function () {
                return new Appearance();
            }
        );
        $this->container->share(
            Rate_Limit::class,
            function () {
                return new Rate_Limit();
            }
        );
        $this->container->share(
            Form_Schema::class,
            function () {
                return new Form_Schema();
            }
        );

        // The contracts Pro and add-ons resolve, and the handlers' old "Ajax" class
        // names (the requests are REST now): the same shared objects.
        $aliases = [
            \WeDevs\Wpuf\Ajax\Frontend_Form_Ajax::class => \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler::class,
            \WeDevs\Wpuf\Ajax\Upload_Ajax::class        => \WeDevs\Wpuf\Frontend\Forms\Upload_Handler::class,
            \WeDevs\Wpuf\Ajax\Address_Form_Ajax::class  => \WeDevs\Wpuf\Frontend\Billing\Billing_Address::class,
            App_Renderer::class         => Renderer::class,
            Rate_Limiter::class         => Rate_Limit::class,
            Form_Schema_Provider::class => Form_Schema::class,
        ];

        foreach ( $aliases as $contract => $service ) {
            $this->container->share(
                $contract,
                function ( $container ) use ( $service ) {
                    return $container->get( $service );
                }
            );
        }
        $this->container->share(
            Submission_Service::class,
            function ( $container ) {
                return new Submission_Service( $container->get( \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler::class ) );
            }
        );
        $this->container->share(
            Upload_Service::class,
            function ( $container ) {
                return new Upload_Service( $container->get( \WeDevs\Wpuf\Frontend\Forms\Upload_Handler::class ) );
            }
        );
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema::class,
            function ( $container ) {
                return new \WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema( $container->get( \WeDevs\Wpuf\Frontend\Frontend_Account::class ) );
            }
        );
        $this->container->share(
            Login_Schema::class,
            function ( $container ) {
                return new Login_Schema( $container->get( \WeDevs\Wpuf\Free\Simple_Login::class ) );
            }
        );
        // The frontend apps' scripts and sheets (the legacy Assets registry merges them in).
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Bundles::class,
            function () {
                return new \WeDevs\Wpuf\Frontend\Bundles();
            }
        );
        $this->container->share(
            Account_Service::class,
            function () {
                return new Account_Service();
            }
        );
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Checkout\Checkout_Service::class,
            function ( $container ) {
                return new \WeDevs\Wpuf\Frontend\Checkout\Checkout_Service( $container->get( Renderer::class ) );
            }
        );
        $this->share_tagged(
            FormsPublicController::class,
            function ( $container ) {
                return new FormsPublicController( $container->get( Form_Schema::class ), $container->get( Submission_Service::class ), $container->get( Rate_Limit::class ), $container->get( Renderer::class ) );
            }
        );
        // Save progress of half-filled forms (wpuf-pro#2057): hooks at boot, a public REST route.
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Forms\Progress_Service::class,
            function () {
                return new \WeDevs\Wpuf\Frontend\Forms\Progress_Service();
            }
        );
        $this->container->get( \WeDevs\Wpuf\Frontend\Forms\Progress_Service::class )->register_hooks();
        $this->share_tagged(
            \WeDevs\Wpuf\Platform\REST\Controllers\ProgressController::class,
            function ( $container ) {
                return new \WeDevs\Wpuf\Platform\REST\Controllers\ProgressController( $container->get( \WeDevs\Wpuf\Frontend\Forms\Progress_Service::class ), $container->get( Rate_Limit::class ) );
            }
        );
        $this->share_tagged(
            UploadsController::class,
            function ( $container ) {
                return new UploadsController( $container->get( Upload_Service::class ), $container->get( Rate_Limit::class ) );
            }
        );
        $this->container->share(
            Account_Photos::class,
            function ( $container ) {
                return new Account_Photos( $container->get( Upload_Service::class ) );
            }
        );
        $this->share_tagged(
            AccountController::class,
            function ( $container ) {
                return new AccountController( $container->get( Account_Service::class ), $container->get( Account_Photos::class ), $container->get( \WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema::class ) );
            }
        );
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service::class,
            function ( $container ) {
                return new \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service( $container->get( Account_Service::class ) );
            }
        );
        $this->container->share(
            \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Overview::class,
            function ( $container ) {
                return new \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Overview( $container->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service::class ), $container->get( Account_Service::class ), $container->get( \WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema::class ) );
            }
        );
        $this->share_tagged(
            DashboardController::class,
            function ( $container ) {
                return new DashboardController( $container->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service::class ), $container->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Overview::class ) );
            }
        );
        $this->share_tagged(
            AuthController::class,
            function ( $container ) {
                // The shared widget (HANDLERS), not a second instance registering its hooks again.
                return new AuthController( $container->get( \WeDevs\Wpuf\Widgets\Login_Widget::class ), $container->get( Rate_Limit::class ) );
            }
        );
        $this->share_tagged(
            LoginController::class,
            function ( $container ) {
                return new LoginController( $container->get( \WeDevs\Wpuf\Free\Simple_Login::class ), $container->get( Rate_Limit::class ) );
            }
        );
    }

    public static function class_of( $key ) {
        return isset( self::SERVICES[ $key ] ) ? self::SERVICES[ $key ] : null;
    }
}
