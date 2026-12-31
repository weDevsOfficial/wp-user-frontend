<?php
/**
 * Modules Preview (free plugin only)
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Free;

/**
 * The Modules page of the free plugin (the React route `#/modules`, Admin\Screens\ModulesPreview):
 * its load step, the Pro modules it previews (pro_modules_info()) and the old switch handler.
 *
 * @since WPUF_SINCE Moved out of Free_Loader (same Pro_Prompt base), which keeps the hooks and delegates.
 */
class Modules_Preview extends Pro_Prompt {

    /**
     * The loader: callbacks of other groups are registered on it.
     *
     * @var Free_Loader
     */
    protected $loader;

    /**
     * @since WPUF_SINCE
     *
     * @param Free_Loader $loader The loader.
     */
    public function __construct( Free_Loader $loader ) {
        $this->loader = $loader;
    }

    /**
     * Load step of `page=wpuf-modules`: the registry opens the React route
     * `#/modules` (Admin\Screens\ModulesPreview), whose load step fires
     * `wpuf_load_module_page`.
     *
     * @since 3.6.0
     *
     * @return void
     */
    public function module_menu_action() {
        if ( wpuf()->platform()->has( \WeDevs\Wpuf\Admin\Screens\Registry::class ) ) {
            wpuf()->platform()->get( \WeDevs\Wpuf\Admin\Screens\Registry::class )->load( 'wpuf-modules' );
        }

        /**
         * Fires on the free Modules page (the React route `#/modules` in the admin app).
         *
         * Backdoor for calling the menu hook.
         * This hook won't get translated even the site language is changed
         */
        do_action( 'wpuf_load_module_page' );
    }

    /**
     * Get the info of the pro modules as an array
     *
     * @since 3.6.0
     *
     * @return string[][]
     */
    public function pro_modules_info() {
        return [
            'campaign-monitor/campaign-monitor.php' => [
                'name'        => __( 'Campaign Monitor', 'wp-user-frontend' ),
                'description' => __( 'Add new users to a Campaign Monitor list when they register through a form, once the account is active.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/campaign-monitor/',
                'thumbnail'   => 'campaign_monitor.svg',
            ],
            'social-login/wpuf-social-login.php' => [
                'name'        => __( 'Social Login & Registration', 'wp-user-frontend' ),
                'description' => __( 'Let users register and log in with their social accounts.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/social-login-registration/',
                'thumbnail'   => 'Social-Media-Login.svg',
            ],
            'bp-profile/wpuf-bp.php' => [
                'name'        => __( 'BuddyPress Profile', 'wp-user-frontend' ),
                'description' => __( 'Create and update BuddyPress profiles from your registration and profile forms, with the fields kept in sync.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/buddypress-profile-integration/',
                'thumbnail'   => 'wpuf-buddypress.svg',
            ],
            'comments/comments.php' => [
                'name'        => __( 'Comments Manager', 'wp-user-frontend' ),
                'description' => __( 'Let users approve, hold and delete the comments on their own posts from the frontend.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/wp-user-frontend-pro/modules/comments-manager/',
                'thumbnail'   => 'wpuf-comment.svg',
            ],
            'pmpro/wpuf-pmpro.php' => [
                'name'        => __( 'Paid Memberships Pro Integration', 'wp-user-frontend' ),
                'description' => __( 'Limit how many posts members can submit per Paid Memberships Pro membership level.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/install-and-configure-pmpro-add-on-for-wpuf/',
                'thumbnail'   => 'wpuf-pmpro.svg',
            ],
            'sms-notification/wpuf-sms.php' => [
                'name'        => __( 'SMS Notification', 'wp-user-frontend' ),
                'description' => __( 'Send an SMS when a post is submitted through a form.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/sms-notification/',
                'thumbnail'   => 'wpuf-sms.svg',
            ],
            'email-templates/email-templates.php' => [
                'name'        => __( 'HTML Email Templates', 'wp-user-frontend' ),
                'description' => __( 'Send the plugin\'s notification emails in a branded HTML template.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/html-email-templates/',
                'thumbnail'   => 'email-templates.svg',
            ],
            'getresponse/getresponse.php' => [
                'name'        => __( 'GetResponse', 'wp-user-frontend' ),
                'description' => __( 'Add new users to a GetResponse list when they register through a form, once the account is active.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/get-response/',
                'thumbnail'   => 'getresponse.svg',
            ],
            'zapier/zapier.php' => [
                'name'        => __( 'Zapier', 'wp-user-frontend' ),
                'description' => __( 'Send new users to Zapier when they register through a form, to pass them on to other apps.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/zapier/',
                'thumbnail'   => 'zapier.svg',
            ],
            'convertkit/convertkit.php' => [
                'name'        => __( 'Kit (Formerly ConvertKit)', 'wp-user-frontend' ),
                'description' => __( 'Add new users to a Kit (formerly ConvertKit) list when they register through a form, once the account is active.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/convertkit/',
                'thumbnail'   => 'convertkit.svg',
            ],
            'private-message/private-message.php' => [
                'name'        => __( 'Private Message', 'wp-user-frontend' ),
                'description' => __( 'Let users send private messages to each other from the frontend.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/private-messaging/',
                'thumbnail'   => 'message.svg',
            ],
            'user-analytics/wpuf-user-analytics.php' => [
                'name'        => __( 'User Analytics', 'wp-user-frontend' ),
                'description' => __( 'Save the IP address, location and browser of each post and registration submitted from the frontend.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/user-analytics/',
                'thumbnail'   => 'wpuf-ua.svg',
            ],
            'mailchimp/wpuf-mailchimp.php' => [
                'name'        => __( 'Mailchimp', 'wp-user-frontend' ),
                'description' => __( 'Add new users to a Mailchimp list when they register through a form, once the account is active.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/add-users-to-mailchimp-subscribers-list-upon-registration-from-frontend/',
                'thumbnail'   => 'wpuf-mailchimp.svg',
            ],
            'user-activity/user_activity.php' => [
                'name'        => __( 'User Activity', 'wp-user-frontend' ),
                'description' => __( 'Record what users post, edit and comment on, and show it on their directory profile.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/user-activity/',
                'thumbnail'   => 'wpuf-activity.svg',
            ],
            'report/wpuf-report.php' => [
                'name'        => __( 'Reports', 'wp-user-frontend' ),
                'description' => __( 'See reports on users, posts, subscriptions and transactions in the plugin menu.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/reports/',
                'thumbnail'   => 'reports.svg',
            ],
            'qr-code-field/wpuf-qr-code.php' => [
                'name'        => __( 'QR Code', 'wp-user-frontend' ),
                'description' => __( 'Add a QR code field to post forms and show the code on the published post.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/qr-code/',
                'thumbnail'   => 'wpuf-qr.svg',
            ],
            'mailpoet/wpuf-mailpoet.php' => [
                'name'        => __( 'MailPoet', 'wp-user-frontend' ),
                'description' => __( 'Add new users to a MailPoet list when they register through a form, once the account is active.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/mailpoet3/',
                'thumbnail'   => 'mailpoet3.svg',
            ],
            'stripe/wpuf-stripe.php' => [
                'name'        => __( 'Stripe Payment', 'wp-user-frontend' ),
                'description' => __( 'Take payments for subscriptions and paid posts with Stripe.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/stripe/',
                'thumbnail'   => 'wpuf-stripe.svg',
            ],
            'razorpay/wpuf-razorpay.php' => [
                'name'        => __( 'Razorpay Payment', 'wp-user-frontend' ),
                'description' => __( 'Take payments for subscriptions and paid posts with Razorpay.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/',
                'thumbnail'   => 'razorpay.png',
            ],
            'seo/wpuf-seo.php' => [
                'name'        => __( 'SEO Settings', 'wp-user-frontend' ),
                'description' => __( 'Keep the profile pages of your members out of search engines.', 'wp-user-frontend' ),
                'plugin_uri'  => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/',
                'thumbnail'   => 'wpuf-seo.svg',
            ],
        ];
    }
}
