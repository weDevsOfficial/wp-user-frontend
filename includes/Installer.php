<?php

namespace WeDevs\Wpuf;

/**
 * The installer class
 *
 * @since 2.6.0
 */
class Installer {

    /**
     * The installer class
     *
     * @return void
     */
    public function install() {
        $this->create_tables();
        $this->schedule_events();

        $installed = get_option( 'wpuf_installed' );

        if ( ! $installed ) {
            update_option( 'wpuf_installed', time() );

            // Only a site seeing WPUF for the very first time is offered the guided
            // onboarding. Every later activation, including plugin updates and a
            // deactivate/reactivate on a site already in use, leaves this unset so
            // an existing install is never pulled out of what it was doing.
            set_transient( 'wpuf_onboarding_redirect', true, 30 );

            // A first install starts on the new UI (an updating site gets it too: Ui_Switch::site_ui()).
            $general = (array) get_option( 'wpuf_general', [] );

            if ( empty( $general['admin_ui'] ) ) {
                $general['admin_ui'] = 'new';
                update_option( 'wpuf_general', $general );
            }
        }

        flush_rewrite_rules( false );

        set_transient( 'wpuf_activation_redirect', true, 30 );
        update_option( 'wpuf_version', WPUF_VERSION );
    }

    /**
     * Create the table schema
     *
     * @return void
     */
    public function create_tables() {
        global $wpdb;

        $collate = '';

        if ( $wpdb->has_cap( 'collation' ) ) {
            if ( ! empty( $wpdb->charset ) ) {
                $collate .= "DEFAULT CHARACTER SET $wpdb->charset";
            }

            if ( ! empty( $wpdb->collate ) ) {
                $collate .= " COLLATE $wpdb->collate";
            }
        }

        $table_schema = [
            "CREATE TABLE `{$wpdb->prefix}wpuf_transaction` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` bigint(20) DEFAULT NULL,
                `status` varchar(60) NOT NULL DEFAULT 'pending_payment',
                `subtotal` varchar(255) DEFAULT '',
                `discount` varchar(255) DEFAULT '0',
                `coupon_id` bigint(20) DEFAULT NULL,
                `tax` varchar(255) DEFAULT '',
                `cost` varchar(255) DEFAULT '',
                `post_id` varchar(20) DEFAULT NULL,
                `pack_id` bigint(20) DEFAULT NULL,
                `payer_first_name` varchar(60),
                `payer_last_name` varchar(60),
                `payer_email` varchar(100),
                `payment_type` varchar(20),
                `payer_address` longtext,
                `transaction_id` varchar(60),
                `created` datetime NOT NULL,
                PRIMARY KEY (`id`),
                key `user_id` (`user_id`),
                key `post_id` (`post_id`),
                key `pack_id` (`pack_id`),
                key `payer_email` (`payer_email`)
            ) $collate;",

            "CREATE TABLE `{$wpdb->prefix}wpuf_subscribers` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `name` varchar(191) NOT NULL,
                `subscribtion_id` varchar(191) NOT NULL,
                `subscribtion_status` varchar(191) NOT NULL,
                `gateway` varchar(191) NOT NULL,
                `transaction_id` varchar(191) NOT NULL,
                `starts_from` varchar(191) NOT NULL,
                `expire` varchar(191) NOT NULL,
                PRIMARY KEY (`id`),
                key `user_id` (`user_id`)
            ) $collate;",

            // Webhook deliveries kept 30 days: payment gateways to the site (`in`,
            // Transactions > Webhook events) and the site to Zapier, n8n, SMS (`out`, Tools > Logs).
            "CREATE TABLE `{$wpdb->prefix}wpuf_webhook_log` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `direction` varchar(3) NOT NULL DEFAULT 'in',
                `gateway` varchar(30) NOT NULL DEFAULT '',
                `event` varchar(100) NOT NULL DEFAULT '',
                `status` varchar(20) NOT NULL DEFAULT '',
                `reference` varchar(191) NOT NULL DEFAULT '',
                `message` text,
                `created` datetime NOT NULL,
                PRIMARY KEY (`id`),
                key `created` (`created`),
                key `status` (`status`),
                key `gateway` (`gateway`),
                key `direction` (`direction`)
            ) $collate;",
        ];

        // No IF NOT EXISTS: dbDelta checks the table itself, and with it would never add a missing
        // column to a table left by an older install. Runs on activation and, through
        // Admin\Upgrades::maybe_sync_schema(), once per plugin version on any request.
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        foreach ( $table_schema as $table ) {
            dbDelta( $table );
        }
    }

    /**
     * Schedules the post expiry event
     *
     * @since 2.2.7
     * @since WPUF_SINCE wpuf_cleanup_logs added
     */
    public function schedule_events() {
        wp_schedule_event( time(), 'daily', 'wpuf_remove_expired_post_hook' );

        // check existence before scheduling a new event
        if ( ! wp_next_scheduled( 'wpuf_cleanup_logs' ) ) {
            wp_schedule_event( time() + ( 3 * HOUR_IN_SECONDS ), 'daily', 'wpuf_cleanup_logs' );
        }

        // Expired save-progress entries (wpuf-pro#2057).
        if ( ! wp_next_scheduled( 'wpuf_progress_cleanup' ) ) {
            wp_schedule_event( time() + ( 4 * HOUR_IN_SECONDS ), 'daily', 'wpuf_progress_cleanup' );
        }
    }
}
