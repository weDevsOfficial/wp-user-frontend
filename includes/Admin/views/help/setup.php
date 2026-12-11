<?php
/**
 * Help topic body: setup
 *
 * Shared by the classic Help page (views/support.php) and the admin app's
 * Help route (Admin\Help_Content::body()).
 *
 * @package WP_User_Frontend
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<p><?php esc_html_e( 'Setting up WP User Frontend takes a few steps:', 'wp-user-frontend' ); ?></p>

<ol>
    <li>
        <?php
        printf(
            // translators: %1$s and %2$s are HTML tags
            esc_html__(
                '%1$sInstall the WPUF pages%2$s with one click: look for the notice on your admin dashboard.',
                'wp-user-frontend'
            ),
            '<strong>',
            '</strong>'
        );
        ?>
    </li>
    <li>
        <?php esc_html_e( 'Build frontend post forms with more than 20 field types.', 'wp-user-frontend' ); ?>
    </li>
    <li>
        <?php
        printf(
            // translators: %1$s and %2$s are HTML tags
            esc_html__(
                'Show a form on your site: %1$sadd its shortcode%2$s to a page.',
                'wp-user-frontend'
            ),
            '<strong>',
            '</strong>'
        );
        ?>
    </li>
    <li>
        <?php
        printf(
            // translators: %1$s and %2$s are HTML tags
            esc_html__(
                '%1$sBuild registration &amp; profile forms%2$s so users can sign up and edit their profiles.',
                'wp-user-frontend'
            ),
            '<a href="' . esc_url( admin_url( 'admin.php?page=wpuf-profile-forms' ) ) . '" target="_blank">',
            '</a>'
        );
        ?>
    </li>
    <li>
        <?php
            printf(
                // translators: %1$s: {login_forms}, %2$s: {subscription_forms}, %3$s: {guest_posting}
                esc_html__(
                    'Add your own %1$slogin forms%2$s with a shortcode and replace the default WordPress login and registration.', 'wp-user-frontend'
                ),
                '<strong>',
                '</strong>'
            );
            ?>
    </li>
    <li>
        <?php
        printf(
        // translators: %1$s: {login_forms}, %2$s: {subscription_forms}, %3$s: {guest_posting}
            esc_html__(
                'Create %1$ssubscription packs%2$s to charge users for posting.',
                'wp-user-frontend'
            ),
            '<strong>',
            '</strong>'
        );
        ?>
    </li>
    <li>
        <?php
        printf(
        // translators: %1$s: {login_forms}, %2$s: {subscription_forms}, %3$s: {guest_posting}
            esc_html__(
                'Turn on %1$sguest posting%2$s so visitors can post without an account, and charge per post if you like.',
                'wp-user-frontend'
            ), '<strong>', '</strong>'
        );
        ?>
    </li>
</ol>
