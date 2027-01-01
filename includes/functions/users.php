<?php
/**
 * Users, avatars, login and logout, account sections, addresses and mail
 *
 * Split out of wpuf-functions.php, which still loads every file here; every
 * function keeps its name.
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

/**
 * Get lists of users from database
 *
 * Bounded (the first 500 logins plus the saved default post owner): the
 * settings screen builds this list on every admin page of the new UI, and
 * loading every user exhausted memory on large sites.
 *
 * @return array
 */
function wpuf_list_users() {
    $users = get_users(
        [
            'number'  => 500,
            'orderby' => 'login',
            'fields'  => [ 'ID', 'user_login' ],
        ]
    );

    $owner = absint( wpuf_get_option( 'default_post_owner', 'wpuf_frontend_posting', 0 ) );

    if ( $owner && ! in_array( $owner, array_map( 'intval', wp_list_pluck( $users, 'ID' ) ), true ) ) {
        $user = get_userdata( $owner );

        if ( $user ) {
            $users[] = $user;
        }
    }

    $list = [];

    foreach ( $users as $user ) {
        $list[ $user->ID ] = $user->user_login;
    }

    return $list;
}

/**
 * Get user role names
 *
 * @since 2.0
 *
 * @global WP_Roles $wp_roles
 *
 * @return array
 */
function wpuf_get_user_roles() {
    if ( ! function_exists( 'wp_roles' ) ) {
        require_once ABSPATH . WPINC . '/capabilities.php';
        $wp_roles = wp_roles();
    } else {
        $wp_roles = wp_roles();
    }

    return $wp_roles->get_names();
}

/**
 * Add custom avatar image size
 *
 * @since 3.3.0
 *
 * @return void
 */
function wpuf_avatar_add_image_size() {
    [ $avatar_width, $avatar_height ] = wpuf_avatar_dimensions();

    add_image_size( 'wpuf_avatar_image_size', $avatar_width, $avatar_height, true );
}

/**
 * Custom Avatar uploaded by user
 *
 * @since 3.3.0
 *
 * @param int $user_id
 *
 * @return string
 */
function wpuf_get_custom_avatar( $user_id ) {
    $avatar = get_user_meta( $user_id, 'user_avatar', true );

    if ( absint( $avatar ) > 0 ) {
        wpuf_avatar_add_image_size();

        $avatar_source = wp_get_attachment_image_src( $avatar, 'wpuf_avatar_image_size' );

        if ( $avatar_source ) {
            $avatar = $avatar_source[0];
        }
    }

    return $avatar;
}

/**
 * Conditionally ignore using WPUF avatar
 *
 * @since 3.3.0
 *
 * @return bool
 */
function wpuf_use_default_avatar() {
    if ( has_filter( 'pre_option_show_avatars', '__return_true' ) ) {
        return true;
    }

    return apply_filters( 'wpuf_use_default_avatar', false );
}

/**
 * User avatar wrapper for custom uploaded avatar
 *
 * @since 2.0
 *
 * @param string $avatar
 * @param mixed  $id_or_email
 * @param int    $size
 * @param string $default
 * @param string $alt
 *
 * @return string image tag of the user avatar
 */
function wpuf_get_avatar( $avatar, $id_or_email, $size, $default, $alt, $args ) {
    if ( wpuf_use_default_avatar() ) {
        return $avatar;
    }

    if ( is_numeric( $id_or_email ) ) {
        $user = get_user_by( 'id', $id_or_email );
    } elseif ( is_object( $id_or_email ) ) {
        if ( $id_or_email->user_id !== '0' ) {
            $user = get_user_by( 'id', $id_or_email->user_id );
        } else {
            return $avatar;
        }
    } else {
        $user = get_user_by( 'email', $id_or_email );
    }

    if ( ! $user ) {
        return $avatar;
    }

    $custom_avatar = wpuf_get_custom_avatar( $user->ID );

    if ( empty( $custom_avatar ) ) {
        return $avatar;
    }

    return sprintf( '<img src="%1$s" alt="%2$s" height="%3$s" width="%3$s" class="avatar">', esc_url( $custom_avatar ), esc_attr( $alt ), absint( $size ) );
}

/**
 * Filters custom avatar url
 *
 * @param $args
 * @param $id_or_email
 *
 * @return mixed
 */
function wpuf_custom_avatar_data( $args, $id_or_email ) {
    if ( wpuf_use_default_avatar() ) {
        return $args;
    }

    $user_id = $id_or_email;

    if ( $id_or_email instanceof WP_Comment ) {
        $user_id = $id_or_email->user_id;
    } elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
        $user_id = email_exists( $id_or_email );
    }

    if ( $user_id ) {
        $custom_avatar_url = wpuf_get_custom_avatar( $user_id );

        if ( ! empty( $custom_avatar_url ) ) {
            $args['url'] = $custom_avatar_url;
        }
    }

    return $args;
}

/**
 * Get user avatar data with fallback to initials
 *
 * Checks for custom profile photo first, then Gravatar, and provides
 * initials as fallback. This follows the same logic as user directory.
 *
 * @since 4.2.7
 *
 * @param int|WP_User $user    User ID or WP_User object.
 * @param int         $size    Avatar size in pixels. Default 96.
 *
 * @return array {
 *     Avatar data array.
 *
 *     @type string|false $url       Avatar URL or false if no avatar.
 *     @type string       $initials  User initials for fallback display.
 *     @type int          $font_size Calculated font size for initials.
 * }
 */
function wpuf_get_user_avatar_data( $user, $size = 96 ) {
    // Get user object if ID is passed
    if ( is_numeric( $user ) ) {
        $user = get_user_by( 'id', $user );
    }

    if ( ! $user ) {
        return [
            'url'       => false,
            'initials'  => '',
            'font_size' => 16,
        ];
    }

    $avatar_url = false;

    // First check for wpuf_profile_photo meta (custom uploaded photo)
    $profile_photo_id = get_user_meta( $user->ID, 'wpuf_profile_photo', true );

    if ( $profile_photo_id ) {
        $photo_url = wp_get_attachment_url( $profile_photo_id );

        if ( $photo_url ) {
            $avatar_url = $photo_url;
        }
    }

    // If no custom photo, check for real Gravatar
    if ( ! $avatar_url ) {
        $email_hash         = md5( strtolower( trim( $user->user_email ) ) );
        $gravatar_check_url = "https://www.gravatar.com/avatar/{$email_hash}?d=404&s={$size}";
        $response           = wp_remote_head( $gravatar_check_url, [ 'timeout' => 2 ] );

        if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
            $avatar_url = "https://www.gravatar.com/avatar/{$email_hash}?s={$size}";
        }
    }

    // Get user initials for fallback
    $first_name = get_user_meta( $user->ID, 'first_name', true );
    $last_name  = get_user_meta( $user->ID, 'last_name', true );

    if ( $first_name && $last_name ) {
        $initials = strtoupper( substr( $first_name, 0, 1 ) . substr( $last_name, 0, 1 ) );
    } else {
        $name       = $user->display_name ? $user->display_name : $user->user_login;
        $name_parts = explode( ' ', $name );

        if ( count( $name_parts ) >= 2 ) {
            $initials = strtoupper( substr( $name_parts[0], 0, 1 ) . substr( $name_parts[1], 0, 1 ) );
        } else {
            $initials = strtoupper( substr( $name, 0, 2 ) );
        }
    }

    // Calculate font size for initials
    $font_size = max( $size / 2.5, 16 );

    return [
        'url'       => $avatar_url,
        'initials'  => $initials,
        'font_size' => $font_size,
    ];
}

/**
 * Unused helper.
 *
 * @deprecated WPUF_SINCE Not used by WP User Frontend any more; kept as public API.
 */
function wpuf_update_avatar( $user_id, $attachment_id ) {
    _deprecated_function( __FUNCTION__, 'WPUF_SINCE' );

    $upload_dir   = wp_upload_dir();
    $relative_url = wp_get_attachment_url( $attachment_id );

    if ( function_exists( 'wp_get_image_editor' ) ) {
        // try to crop the photo if it's big
        $file_path = str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $relative_url );

        // as the image upload process generated a bunch of images
        // try delete the intermediate sizes.
        $ext             = strrchr( $file_path, '.' );
        $file_path_w_ext = str_replace( $ext, '', $file_path );
        $small_url       = $file_path_w_ext . '-avatar' . $ext;
        $relative_url    = str_replace( $upload_dir['basedir'], $upload_dir['baseurl'], $small_url );

        $editor = wp_get_image_editor( $file_path );

        if ( ! is_wp_error( $editor ) ) {
            [ $avatar_width, $avatar_height ] = wpuf_avatar_dimensions();

            $editor->resize( $avatar_width, $avatar_height, true );
            $editor->save( $small_url );

            // if the file creation successfull, delete the original attachment
            if ( file_exists( $small_url ) ) {
                wp_delete_attachment( $attachment_id, true );
            }
        }
    }

    // delete any previous avatar
    $prev_avatar = get_user_meta( $user_id, 'user_avatar', true );

    if ( ! empty( $prev_avatar ) ) {
        $prev_avatar_path = str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $prev_avatar );

        if ( file_exists( $prev_avatar_path ) ) {
            unlink( $prev_avatar_path );
        }
    }

    // now update new user avatar
    update_user_meta( $user_id, 'user_avatar', $relative_url );
}

/**
 * Whether the current request was submitted from a page on this site
 *
 * A cross-site form POST carries the attacking page's Origin, and under the
 * browsers' SameSite=Lax default it carries none of the visitor's cookies. So
 * on such a request a nonce still verifies (a logged-out nonce is public, the
 * registration page prints the same value to every anonymous visitor) and
 * is_user_logged_in() still reads false (no cookies were sent). Only the
 * request's own origin distinguishes a submission from our own page.
 *
 * Use this to decide whether a response may hand the browser an
 * authentication cookie, never to decide whether to accept the submission.
 *
 * @since 4.3.15
 *
 * @return bool True when the Origin, or the Referer for the few clients that
 *              omit Origin, is this site's host. False for another host, and
 *              false when the request carries neither header.
 */
function wpuf_is_same_origin_request() {
    $source = '';

    if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
        $source = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
    } elseif ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
        $source = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
    }

    // A browser sends a serialised origin, so anything without an explicit
    // http or https scheme did not come from one and is not trusted. Checking
    // this before esc_url_raw() matters: that function would prepend a scheme
    // to a bare host and make a malformed value look like one of ours.
    if ( ! preg_match( '#^https?://#i', $source ) ) {
        // Under Referrer-Policy: no-referrer a browser sends Origin: null and no
        // Referer even for a same-origin POST. Sec-Fetch-Site is set by the
        // browser itself and a page cannot change it, so "same-origin" still
        // proves the form was submitted from one of this site's pages.
        $fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : '';

        return 'same-origin' === $fetch_site;
    }

    $source_host = wp_parse_url( esc_url_raw( $source ), PHP_URL_HOST );

    if ( empty( $source_host ) ) {
        return false;
    }

    // Compare against the host the browser actually requested as well as the
    // site's own, so a site reached on a mapped domain, on www when home_url
    // has none, or on a dev port still recognises its own pages. A browser
    // sets Host itself, so this cannot be used to pass the check from
    // somewhere else.
    $hosts = [ wp_parse_url( home_url(), PHP_URL_HOST ) ];

    if ( ! empty( $_SERVER['HTTP_HOST'] ) ) {
        $hosts[] = wp_parse_url(
            'http://' . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ), PHP_URL_HOST
        );
    }

    /**
     * Filter the hosts a login or registration form may be submitted from
     *
     * Add a host here only when a login or registration form for this site is
     * served from another domain or subdomain the site owns, for example a
     * shop subdomain whose form posts to the main site. Every host added can
     * log a visitor's browser into an account, so never add one you do not
     * control.
     *
     * @since 4.3.15
     *
     * @param array $hosts Host names, without scheme or port.
     */
    $hosts       = (array) apply_filters( 'wpuf_same_origin_hosts', $hosts );
    $hosts       = array_filter( array_map( 'strtolower', array_filter( $hosts, 'is_string' ) ) );
    $source_host = strtolower( $source_host );

    return in_array( $source_host, $hosts, true );
}

function wpuf_admin_role() {
    return apply_filters( 'wpuf_admin_role', 'manage_options' );
}

/**
 * Get countries
 *
 * @since 2.4.1
 *
 * @param string $type (optional)
 *
 * @return array|string
 */
function wpuf_get_countries( $type = 'array' ) {
    $countries = include WPUF_ROOT . '/includes/Data/countries-formated.php';

    if ( 'json' === $type ) {
        $countries = wp_json_encode( $countries );
    }

    return $countries;
}

/**
 * Get account dashboard's sections
 *
 * @since 2.4.2
 *
 * @return array
 */
function wpuf_get_account_sections() {
    $sections = [
        'edit-profile'    => __( 'Edit Profile', 'wp-user-frontend' ),
        'change-password' => __( 'Change Password', 'wp-user-frontend' ),
        'subscription'    => __( 'Subscription', 'wp-user-frontend' ),
        'billing-address' => __( 'Billing Address', 'wp-user-frontend' ),
    ];

    $post_types   = wpuf_get_option( 'cp_on_acc_page', 'wpuf_my_account', [ 'post' ] );
    $cpt_sections = [];

    if ( is_array( $post_types ) && $post_types ) {
        foreach ( $post_types as $post_type ) {
            $post_type_object = get_post_type_object( $post_type );

            if ( $post_type_object ) {
                $cpt_sections[ $post_type ] = $post_type_object->label;
            }
        }
    }

    $sections = array_merge(
    // dashboard should be the first item
        [ 'dashboard' => __( 'Dashboard', 'wp-user-frontend' ) ],
        $cpt_sections,
        $sections
    );

    return apply_filters( 'wpuf_account_sections', $sections );
}

/**
 * Get account dashboard's sections in a list array
 *
 * @since 2.4.2
 *
 * @return array
 */
function wpuf_get_account_sections_list( $post_type = 'page' ) {
    $sections = wpuf_get_account_sections();
    $array    = [ '' => __( '&mdash; Select &mdash;', 'wp-user-frontend' ) ];

    if ( $sections ) {
        foreach ( $sections as $section => $label ) {
            $array[ $section ] = esc_attr( $label );
        }
    }

    return $array;
}

/**
 * Send guest verification mail
 *
 * @since WPUF_SINCE params $token and $to added
 *
 * @since 2.5.8
 *
 * @param string $post_id_encoded, $form_id_encoded, $charging_enabled, $flag
 * @param string $token random verification token for the link
 * @param string $to    recipient; defaults to the guest e-mail of the current submission
 *
 * @return void
 */
function wpuf_send_mail_to_guest( $post_id_encoded, $form_id_encoded, $charging_enabled, $flag, $token = '', $to = '' ) {
    if ( ! wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'enable_guest_email_notification', 'wpuf_mails', 'on' ) ) ) {
        return;
    }

    // Skip nonce verification for guest email verification as it's called programmatically
    // $nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
    // if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, 'wpuf_edit' ) ) {
    //     return;
    // }

    if ( $charging_enabled ) {
        $encoded_guest_url = add_query_arg(
            [
                'p_id'     => urlencode( $post_id_encoded ),
                'f_id'     => urlencode( $form_id_encoded ),
                'post_msg' => 'verified',
                'f'        => 2,
                't'        => $token,
            ], get_home_url()
        );
    } else {
        $encoded_guest_url = add_query_arg(
            [
                'p_id'     => urlencode( $post_id_encoded ),
                'f_id'     => urlencode( $form_id_encoded ),
                'post_msg' => 'verified',
                'f'        => 1,
                't'        => $token,
            ], get_home_url()
        );
    }

    $default_body     = 'Hey There, <br> <br> We just received your guest post and now we want you to confirm your email so that we can verify the content and move on to the publishing process. <br> <br> Please click the link below to verify: <br> <br> <a href="' . esc_url( $encoded_guest_url ) . '">Publish Post</a> <br> <br> Regards, <br> <br>' . esc_html( get_bloginfo( 'name' ) );
    // A resend (Guest_Verify_Resend) names the recipient; a submission uses the posted guest e-mail.
    if ( '' === $to ) {
        $to = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the submit handler (Post_Form_Handler) verified the form nonce before calling.
    }

    $guest_email_sub  = wpuf_get_option( 'guest_email_subject', 'wpuf_mails', 'Please Confirm Your Email to Get the Post Published!' );
    $subject          = $guest_email_sub;
    $guest_email_body = wpuf_get_option( 'guest_email_body', 'wpuf_mails', $default_body );

    if ( ! empty( $guest_email_body ) ) {
        $blogname     = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
        $field_search = [ '{activation_link}', '{sitename}' ];

        $field_replace = [
            '<a href="' . esc_url( $encoded_guest_url ) . '">Publish Post</a>',
            $blogname,
        ];

        $body = str_replace( $field_search, $field_replace, $guest_email_body );
    } else {
        $body = $default_body;
    }

    $body = get_formatted_mail_body( $body, $subject );

    wp_mail( $to, $subject, $body );
}

/**
 * Get a WP User
 *
 * @since 2.6.0
 *
 * @param int|WP_User $user_id
 *
 * @return WeDevs\Wpuf\WPUF_User
 */
function wpuf_get_user( $user = null ) {
    if ( ! $user ) {
        $user = wp_get_current_user();
    }

    return new WeDevs\Wpuf\WPUF_User( $user );
}

/**
 * Get formatted email body
 *
 * @since  2.9
 *
 * @param string $message
 *
 * @return string
 */
function get_formatted_mail_body( $message, $subject ) {
    if ( wpuf()->is_pro() && wpuf_pro_is_module_active( 'email-templates/email-templates.php' ) ) {
        $css    = '';
        $header = apply_filters( 'wpuf_email_header', '', $subject );
        $footer = apply_filters( 'wpuf_email_footer', '' );

        if ( empty( $header ) ) {
            ob_start();
            if ( function_exists( 'wpuf_load_pro_template' ) ) {
                wpuf_load_pro_template( 'email/header.php', [ 'subject' => $subject ] );
            }

            $header = ob_get_clean();
        }

        if ( empty( $footer ) ) {
            ob_start();

            if ( function_exists( 'wpuf_load_pro_template' ) ) {
                wpuf_load_pro_template( 'email/footer.php', [] );
            }

            $footer = ob_get_clean();
        }

        ob_start();

        if ( function_exists( 'wpuf_load_pro_template' ) ) {
            wpuf_load_pro_template( 'email/style.php', [] );
        }

        $css = apply_filters( 'wpuf_email_style', ob_get_clean() );

        $content = $header . '<pre>' . $message . '</pre>' . $footer;

        if ( ! class_exists( 'Emogrifier' ) ) {
            require_once WPUF_PRO_ROOT . '/assets/vendor/Emogrifier.php';
        }

        try {
            // apply CSS styles inline for picky email clients
            $emogrifier = new Emogrifier( $content, $css );
            $emogrifier->enableCssToHtmlMapping();

            return $emogrifier->emogrify();
        } catch ( Exception $e ) {
            echo esc_html( $e->getMessage() );
        }
    }

    return $message;
}

/**
 * The state field of a country: a drop-down of its states, or `nostates`
 * when it has none (the country select of the billing address).
 *
 * @since WPUF_SINCE
 *
 * @param string $country    Country code
 * @param string $field_name Name (and id, class) of the state field
 *
 * @return string The `<select>` markup, or `nostates`
 */
function wpuf_get_states_field_html( $country, $field_name ) {
    $cs        = new WeDevs\Wpuf\Data\Country_State();
    $countries = $cs->countries();
    $states    = isset( $countries[ $country ] ) ? $cs->getStates( $countries[ $country ] ) : [];

    if ( empty( $states ) ) {
        return 'nostates';
    }

    return wpuf_select(
        [
            'name'             => $field_name,
            'id'               => $field_name,
            'class'            => $field_name,
            'options'          => $states,
            'show_option_all'  => false,
            'show_option_none' => false,
        ]
    );
}

/**
 * Retrieve a states drop down
 *
 * @deprecated WPUF_SINCE The billing script calls the REST route
 *             `wpuf/v1/account/billing-address/states` (wpuf_get_states_field_html()).
 *
 * @return void
 */
function wpuf_ajax_get_states_field() {
    check_ajax_referer( 'wpuf_ajax_address' );

    $country    = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
    $field_name = isset( $_POST['field_name'] ) ? sanitize_text_field( wp_unslash( $_POST['field_name'] ) ) : '';

    wp_send_json( wpuf_get_states_field_html( $country, $field_name ) ); // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
}

/**
 * Save the billing address of a user and work out the tax of the item on the
 * pay page for it.
 *
 * @since WPUF_SINCE
 *
 * @param int   $user_id User
 * @param array $input   billing_add_line1, billing_add_line2, billing_city, billing_state,
 *                       billing_zip, billing_country, type (pack|post), id (unslashed)
 *
 * @return array|null `tax` and `cost` for the pay page, null when no tax applies (or no Pro)
 */
function wpuf_save_billing_address( $user_id, array $input ) {
    $value = function ( $key ) use ( $input ) {
        return isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
    };

    $address_fields = [
        'add_line_1' => $value( 'billing_add_line1' ),
        'add_line_2' => $value( 'billing_add_line2' ),
        'city'       => $value( 'billing_city' ),
        'state'      => $value( 'billing_state' ),
        'zip_code'   => $value( 'billing_zip' ),
        'country'    => $value( 'billing_country' ),
    ];

    update_user_meta( $user_id, 'wpuf_address_fields', $address_fields );

    $post_data = [
        'type'            => $value( 'type' ),
        'id'              => $value( 'id' ),
        'billing_country' => $address_fields['country'],
        'billing_state'   => $address_fields['state'],
    ];

    /**
     * Filters the tax of the pay page item for a billing address (Pro answers it).
     *
     * @since WPUF_SINCE
     *
     * @param array|null $response  `tax` (rate) and `cost` (total), or null for no change
     * @param array      $post_data type, id, billing_country, billing_state
     */
    $response = apply_filters( 'wpuf_billing_tax_response', null, $post_data );

    return is_array( $response ) ? $response : null;
}

/**
 * Performs tax calculations and updates billing address
 *
 * @deprecated WPUF_SINCE The billing script calls the REST route
 *             `wpuf/v1/account/billing-address` (wpuf_save_billing_address()).
 *
 * @return void
 */
function wpuf_update_billing_address() {
    check_ajax_referer( 'wpuf_ajax_address' );

    $fields = [ 'billing_add_line1', 'billing_add_line2', 'billing_city', 'billing_state', 'billing_zip', 'billing_country', 'type', 'id' ];
    $input  = [];

    foreach ( $fields as $field ) {
        $input[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
    }

    $response = wpuf_save_billing_address( get_current_user_id(), $input );

    if ( null !== $response ) {
        wp_send_json( $response );
    }

    $post_data = [
        'type'            => $input['type'],
        'id'              => $input['id'],
        'billing_country' => $input['billing_country'],
        'billing_state'   => $input['billing_state'],
    ];

    // An older Pro answers through this action (it prints the JSON and exits).
    if ( wpuf()->is_pro() ) {
        do_action( 'wpuf_calculate_tax', $post_data );
    }

    die();
}

/**
 * Retrieve user address
 *
 * @return mixed
 */
function wpuf_get_user_address( $user_id = 0 ) {
    $user_id        = $user_id ? $user_id : get_current_user_id();
    $address_fields = [];

    if ( metadata_exists( 'user', $user_id, 'wpuf_address_fields' ) ) {
        $address_fields = get_user_meta( $user_id, 'wpuf_address_fields', true );
    } else {
        $address_fields = array_fill_keys( [ 'add_line_1', 'add_line_2', 'city', 'state', 'zip_code', 'country' ], '' );

        if ( class_exists( 'WooCommerce' ) ) {
            $customer_id = get_current_user_id();
            $woo_address = [];
            $customer    = new WC_Customer( $customer_id );

            $woo_address = $customer->get_billing();
            unset( $woo_address['email'], $woo_address['tel'], $woo_address['phone'], $woo_address['company'] );

            $countries_obj        = new WC_Countries();
            $countries_array      = $countries_obj->get_countries();
            $country_states_array = $countries_obj->get_states();
            $woo_address['state'] = isset( $country_states_array[ $woo_address['country'] ][ $woo_address['state'] ] ) ? $country_states_array[ $woo_address['country'] ][ $woo_address['state'] ] : '';
            $woo_address['state'] = strtolower( str_replace( ' ', '', $woo_address['state'] ) );

            if ( ! empty( $woo_address ) ) {
                $address_fields = [
                    'add_line_1'    => $woo_address['address_1'],
                    'add_line_2'    => $woo_address['address_2'],
                    'city'          => $woo_address['city'],
                    'state'         => $woo_address['state'],
                    'zip_code'      => $woo_address['postcode'],
                    'country'       => $woo_address['country'],
                ];
            }
        }
    }

    return $address_fields;
}

/**
 * Check user has certain roles
 *
 * @since 3.4.0
 *
 * @param  array  $roles   Permitted user roles to submit a post
 * @param  int    $user_id User id will submit post
 *
 * @return bool
 */
function wpuf_user_has_roles( $roles, $user_id = 0 ) {
    if ( empty( $roles ) ) {
        return false;
    }

    $user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();

    if ( ! $user || ! $user->exists() ) {
        return false;
    }

    // A multisite super admin often has no role on a sub-site; they may use every form there.
    if ( is_multisite() && is_super_admin( $user->ID ) ) {
        return true;
    }

    return ! empty( array_intersect( (array) $user->roles, (array) $roles ) );
}

/**
 *  Inconsistency with keys, remap keys, Back compat with keys
 *
 * @param $address_fields
 *
 * @return array
 */
function wpuf_map_address_fields( $address_fields ) {
    if ( array_key_exists( 'billing_country', $address_fields ) ) {
        foreach ( $address_fields as $key => $val ) {
            unset( $address_fields[ $key ] );
            $address_fields[ str_replace( [ 'billing_', 'line1', 'line2', 'zip' ], [ '', 'line_1', 'line_2', 'zip_code' ], $key ) ] = $val;
        }
    }

    return $address_fields;
}

/**
 * Guess a suitable username for registration based on email address
 *
 * Uses strict sanitizing, as validate_username() and wp_insert_user() do, so an
 * address like peggy+test@example.com gives the valid username "peggytest".
 *
 * @since WPUF_SINCE Strict sanitizing, a fallback base and a unique result.
 *
 * @param string $email email address
 *
 * @return string username
 */
function wpuf_guess_username( $email ) {
    $at   = strpos( $email, '@' );
    $base = sanitize_user( false === $at ? $email : substr( $email, 0, $at ), true );
    // wp_insert_user() rejects logins over 60 characters; leave room for the number suffix.
    $base = trim( substr( $base, 0, 50 ) );

    if ( '' === $base ) {
        $base = 'user';
    }

    $username = $base;

    while ( username_exists( $username ) ) {
        $username = $base . wp_rand( 1, 99999 );
    }

    return $username;
}

/**
 * Get the current users roles as an array
 *
 * @since 3.6.6
 *
 * @return array|bool
 */
function wpuf_get_single_user_roles( $user_id ) {
    if ( ! is_numeric( $user_id ) ) {
        return false;
    }

    $user = get_user_by( 'id', $user_id );

    if ( ! $user ) {
        return [];
    }

    return (array) $user->roles;
}

/**
 * Fallback function for profile photo allowed extensions
 * Only used when Pro version is not active
 *
 * @since 4.1.8
 *
 * @return array
 */
if ( ! function_exists( 'wpuf_field_profile_photo_allowed_extensions' ) ) {
    function wpuf_field_profile_photo_allowed_extensions() {
        $allowed_extensions = [
            'jpg'  => __( 'JPG', 'wp-user-frontend' ),
            'jpeg' => __( 'JPEG', 'wp-user-frontend' ),
            'jfif' => __( 'JFIF', 'wp-user-frontend' ),
            'png'  => __( 'PNG', 'wp-user-frontend' ),
            'gif'  => __( 'GIF', 'wp-user-frontend' ),
        ];

        /**
         * Filter allowed profile photo extensions
         *
         * @since WPUF_PRO
         *
         * @param array $allowed_extensions Array of extension => label pairs
         */
        return apply_filters( 'wpuf_field_profile_photo_allowed_extensions', $allowed_extensions );
    }
}

/**
 * Fallback function for profile photo allowed MIME types
 * Only used when Pro version is not active
 *
 * @since 4.1.8
 *
 * @return array
 */
if ( ! function_exists( 'wpuf_field_profile_photo_allowed_mimes' ) ) {
    function wpuf_field_profile_photo_allowed_mimes() {
        // Get WordPress core allowed mime types for consistency
        $wp_mimes = get_allowed_mime_types();

        // Define our basic allowed image types
        $allowed_mimes = [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
        ];

        // Only include mimes that are allowed by WordPress
        $profile_photo_mimes = array_intersect( $allowed_mimes, $wp_mimes );

        /**
         * Filter allowed profile photo MIME types
         *
         * @since 4.1.8
         *
         * @param array $profile_photo_mimes Array of allowed MIME types for profile photos
         */
        return apply_filters( 'wpuf_field_profile_photo_allowed_mimes', $profile_photo_mimes );
    }
}

/**
 * Get login layout options for settings
 *
 * @since 4.1.0
 *
 * @return array Layout options with labels and image URLs
 */
function wpuf_get_login_layout_options() {
    $image_url = WPUF_ASSET_URI . '/images/login-layouts/';

    $layouts = [
        'layout1' => __( 'Layout 1 - Classic', 'wp-user-frontend' ),
        'layout2' => __( 'Layout 2 - Modern Dark', 'wp-user-frontend' ),
        'layout3' => __( 'Layout 3 - Minimal', 'wp-user-frontend' ),
        'layout4' => __( 'Layout 4 - Bordered', 'wp-user-frontend' ),
        'layout5' => __( 'Layout 5 - Rounded', 'wp-user-frontend' ),
        'layout6' => __( 'Layout 6 - Clean', 'wp-user-frontend' ),
        'layout7' => __( 'Layout 7 - Premium', 'wp-user-frontend' ),
    ];

    $options = [];
    foreach ( $layouts as $key => $label ) {
        $options[ $key ] = [
            'label' => $label,
            'image' => $image_url . $key . '.png',
        ];
    }

    /**
     * Filter the available login form layout options.
     *
     * Single source of truth for the layout list — both free settings
     * (preview / disabled radio) and Pro settings (live radio) read from
     * here. Add a new layout via this filter and it appears in both UIs
     * automatically.
     *
     * Each entry must be `[ 'label' => string, 'image' => url ]`.
     *
     * @since WPUF_SINCE
     *
     * @param array $options Layout options keyed by layout id (`layout1`…`layout7`).
     */
    return apply_filters( 'wpuf_login_layouts', $options );
}

/**
 * Get WPUF logout URL
 *
 * Returns the logout URL with proper nonce. If WPUF login override is enabled,
 * it returns the WPUF logout URL, otherwise falls back to WordPress default.
 *
 * @since 4.2.10
 *
 * @param string $redirect_to Optional. URL to redirect after logout.
 *
 * @return string The logout URL
 */
function wpuf_get_logout_url( $redirect_to = '' ) {
    $override = wpuf_get_option( 'register_link_override', 'wpuf_profile', 'off' );

    if ( wpuf_is_checkbox_or_toggle_on( $override ) ) {
        $login_page_id = wpuf_get_option( 'login_page', 'wpuf_profile', false );

        if ( $login_page_id ) {
            $root_url   = get_permalink( $login_page_id );
            $logout_url = wp_nonce_url( add_query_arg( [ 'action' => 'logout' ], $root_url ), 'log-out' );

            if ( ! empty( $redirect_to ) ) {
                $logout_url = add_query_arg( 'redirect_to', urlencode( $redirect_to ), $logout_url );
            }

            return $logout_url;
        }
    }

    return wp_logout_url( $redirect_to );
}

/**
 * Add logout link to WordPress navigation menu
 *
 * @since 4.2.10
 *
 * @param int    $menu_id     The menu ID to add the logout link to.
 * @param string $menu_label  Optional. The label for the logout menu item.
 * @param int    $parent_id   Optional. The parent menu item ID.
 *
 * @return int|WP_Error The menu item ID on success, WP_Error on failure.
 */
function wpuf_add_logout_to_menu( $menu_id, $menu_label = '', $parent_id = 0 ) {
    if ( empty( $menu_label ) ) {
        $menu_label = __( 'Logout', 'wp-user-frontend' );
    }

    $logout_url = wpuf_get_logout_url();

    $menu_item_data = [
        'menu-item-title'   => $menu_label,
        'menu-item-url'     => $logout_url,
        'menu-item-status'  => 'publish',
        'menu-item-type'    => 'custom',
        'menu-item-parent-id' => $parent_id,
    ];

    $menu_item_id = wp_update_nav_menu_item( $menu_id, 0, $menu_item_data );

    // Add CSS class to identify WPUF logout menu items
    if ( ! is_wp_error( $menu_item_id ) ) {
        update_post_meta( $menu_item_id, '_menu_item_classes', [ 'wpuf-logout-link' ] );
    }

    return $menu_item_id;
}

/**
 * Filter navigation menu items to hide logout link when user is not logged in
 *
 * @since 4.2.10
 *
 * @param array $items The menu items.
 *
 * @return array Filtered menu items.
 */
function wpuf_filter_logout_menu_items( $items ) {
    foreach ( $items as $key => $item ) {
        // Check if this is a logout link by URL or CSS class
        $is_logout = strpos( $item->url, 'action=logout' ) !== false
            || ( is_array( $item->classes ) && in_array( 'wpuf-logout-link', $item->classes, true ) );

        if ( ! $is_logout ) {
            continue;
        }

        if ( ! is_user_logged_in() ) {
            // Remove logout items for non-logged-in users
            unset( $items[ $key ] );
            continue;
        }

        // The stored link carries the nonce of whoever added it to the menu;
        // give every member a logout link made for their own session.
        $items[ $key ]->url = wpuf_get_logout_url();
    }

    return $items;
}

/**
 * Give a block navigation logout link a fresh nonce
 *
 * "Add a logout link to the main menu" stores the link with the nonce of the
 * admin who ran it, so every other member got WordPress's "Do you really want
 * to log out?" screen. Logged-in visitors get a link made for their own
 * session; logged-out visitors keep the CSS hiding below.
 *
 * @since WPUF_SINCE
 *
 * @param string $block_content Rendered block.
 * @param array  $block         Parsed block.
 *
 * @return string
 */
function wpuf_refresh_logout_navigation_link( $block_content, $block ) {
    $url = isset( $block['attrs']['url'] ) ? (string) $block['attrs']['url'] : '';

    if ( ! is_user_logged_in() || false === strpos( $url, 'action=logout' ) ) {
        return $block_content;
    }

    $fresh = esc_url( wpuf_get_logout_url() );

    return (string) preg_replace( '/href="[^"]*action=logout[^"]*"/', 'href="' . $fresh . '"', $block_content, 1 );
}

/**
 * Add CSS to hide logout links for non-logged-in users (for FSE themes)
 *
 * This handles cases where the logout link is in a block navigation
 * that doesn't go through wp_nav_menu_objects filter.
 *
 * @since 4.2.10
 *
 * @return void
 */
function wpuf_logout_visibility_css() {
    // Only output CSS if user is NOT logged in
    if ( is_user_logged_in() ) {
        return;
    }

    ?>
    <style type="text/css">
        /* Hide logout links for non-logged-in users */
        .wp-block-navigation a[href*="action=logout"],
        .wp-block-navigation-item a[href*="action=logout"],
        a.wpuf-logout-link,
        .wpuf-logout-link {
            display: none !important;
        }
    </style>
    <?php
}

/**
 * Whether a role may be assigned by frontend registration
 *
 * The role a form offers is configurable (contributors, authors, editors,
 * marketplace roles), so this is not an allow-list of role names. It only
 * refuses roles that could take the site over, whatever they are named.
 * Shared by free registration, Pro registration and the AI form writer.
 *
 * @since WPUF_SINCE
 *
 * @param string $role Role slug.
 *
 * @return bool
 */
function wpuf_is_role_allowed_for_registration( $role ) {
    if ( 'administrator' === $role ) {
        return false;
    }

    $role_object = get_role( $role );

    if ( ! $role_object ) {
        return false;
    }

    // Capabilities that amount to control of the site: running code on it (plugin,
    // theme and core install/update/edit), changing its settings, or promoting
    // yourself. A role holding any of them is never handed out by a public
    // registration form, whatever the form was configured with.
    //
    // Deliberately *not* listed: unfiltered_html, which the stock editor role holds,
    // and edit_users, which some marketplace plugins grant to store-manager roles.
    // Including either would refuse roles sites legitimately register into. Verified
    // against a WooCommerce + Dokan install: no non-administrator role holds any
    // capability in this list.
    $default_site_control_caps = [
        'manage_options',
        'activate_plugins',
        'install_plugins',
        'update_plugins',
        'edit_plugins',
        'edit_themes',
        'update_core',
        'edit_files',
        'promote_users',
        'manage_network',
    ];

    $site_control_caps = apply_filters(
        'wpuf_registration_forbidden_capabilities',
        $default_site_control_caps
    );

    // A third-party filter returning a non-array must not fatal here, and returning
    // empty must not silently turn the check off.
    $site_control_caps = ! empty( $site_control_caps ) && is_array( $site_control_caps )
        ? $site_control_caps
        : $default_site_control_caps;

    foreach ( $site_control_caps as $capability ) {
        if ( ! empty( $role_object->capabilities[ $capability ] ) ) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a user meta key is reserved: a form field may never write it
 *
 * Covers the keys that decide what a user is or may do: the role and level
 * keys of every blog (`wp_capabilities`, `wp_2_user_level`), login sessions and
 * application passwords, the WPUF account state (`_wpuf_*`: activation, pack,
 * gateway ids, 2FA; `wpuf_user_status`, post locks, social login ids) and the
 * marketplace selling and commission flags. Profile and registration forms skip
 * a field with such a name, whoever built the form (AI builder included).
 *
 * @since WPUF_SINCE
 *
 * @param string $key User meta key.
 *
 * @return bool
 */
function wpuf_is_reserved_user_meta_key( $key ) {
    $key = strtolower( trim( (string) $key ) );

    $reserved_keys = [
        'session_tokens',
        '_application_passwords',
        'primary_blog',
        'source_domain',
        'wpuf_user_status',
        'wpuf_sub_validity',
        'wpuf_postlock',
        'wpuf_lock_cause',
        'wpuf_edit_postlock',
        'wpuf_edit_post_lock_cause',
        'wpuf_guest_email_verified',
        'dokan_enable_selling',
        'dokan_publishing',
        'dokan_admin_percentage',
        'dokan_admin_percentage_type',
        'dokan_feature_seller',
    ];

    $reserved = '' === $key
        || (bool) preg_match( '/(capabilities|user_level)$/', $key )
        || 0 === strpos( $key, '_wpuf_' )
        || (bool) preg_match( '/^wpuf_social_[a-z0-9]+_id$/', $key )
        || in_array( $key, $reserved_keys, true );

    /**
     * Filter whether a user meta key is reserved (never written by a form field)
     *
     * @since WPUF_SINCE
     *
     * @param bool   $reserved Whether the key is reserved.
     * @param string $key      User meta key, lower case.
     */
    return (bool) apply_filters( 'wpuf_is_reserved_user_meta_key', $reserved, $key );
}

/**
 * A member's comments a visitor may see: on published posts without a password
 *
 * @since WPUF_SINCE
 *
 * @param array $args get_comments() arguments
 *
 * @return array|int
 */
function wpuf_get_public_comments( $args ) {
    $args['post_status']  = 'publish';
    $args['cache_domain'] = 'wpuf_public'; // Not shared with the same query without the clause below.

    $no_password = function ( $clauses ) {
        global $wpdb;

        $clauses['where'] .= " AND {$wpdb->posts}.post_password = ''";

        return $clauses;
    };

    add_filter( 'comments_clauses', $no_password );
    $comments = get_comments( $args );
    remove_filter( 'comments_clauses', $no_password );

    return $comments;
}

/**
 * The role a `[wpuf-registration role="..."]` shortcode may hand out.
 *
 * Anyone who can publish a post can put the shortcode on it, so the role is
 * honoured only when the post's author may give users roles themselves
 * (`promote_users`); otherwise the site's default role applies. A theme template
 * that runs the shortcode itself is kept; with no post loaded (a 404 page, an
 * empty search) text coming through a content, widget or comment filter is not.
 * Roles with site control are refused anyway at submit
 * (wpuf_is_role_allowed_for_registration()).
 *
 * @since WPUF_SINCE
 *
 * @param string $role Role from the shortcode attribute
 *
 * @return string The role to use, '' for the default role
 */
function wpuf_registration_shortcode_role( $role ) {
    $role = sanitize_key( (string) $role );
    $post = get_post();

    if ( '' !== $role && $post instanceof WP_Post && ! user_can( (int) $post->post_author, 'promote_users' ) ) {
        $role = '';
    }

    // No post to check: a widget may hold a visitor's text (a comment author's name in Latest
    // Comments, the search term in a Search block) and runs its shortcodes too.
    if ( ! $post instanceof WP_Post && array_filter( [ 'the_content', 'the_excerpt', 'widget_text', 'widget_text_content', 'widget_custom_html_content', 'widget_block_content', 'render_block', 'comment_text' ], 'doing_filter' ) ) {
        $role = '';
    }

    // The page's author is trusted only for what they saved: text printed into the page from
    // elsewhere (a comment or post excerpt in a Latest Comments / Latest Posts block) also runs
    // through do_shortcode with this page as the current post (wpuf-pro#2079). The role must be
    // in a [wpuf-registration] shortcode of the page itself (its content, or its Elementor or
    // Beaver Builder data).
    if ( '' !== $role && $post instanceof WP_Post ) {
        $source  = (string) $post->post_content;
        $builder = [ get_post_meta( $post->ID, '_elementor_data', true ), get_post_meta( $post->ID, '_fl_builder_data', true ) ];

        foreach ( $builder as $data ) {
            $source .= ' ' . ( is_string( $data ) ? $data : maybe_serialize( $data ) );
        }

        // [wpuf-registration ... role="editor" ...], the quotes possibly escaped in builder JSON.
        $pattern = '/\[wpuf-registration\b[^\]]*\brole\s*=\s*\\\\{0,2}["\']?' . preg_quote( $role, '/' ) . '(?![\w-])/i';

        if ( ! preg_match( $pattern, $source ) ) {
            $role = '';
        }
    }

    /**
     * Filters the role a registration shortcode may hand out.
     *
     * @since WPUF_SINCE
     *
     * @param string       $role The role ('' for the default role)
     * @param WP_Post|null $post The post holding the shortcode
     */
    return (string) apply_filters( 'wpuf_registration_shortcode_role', $role, $post instanceof WP_Post ? $post : null );
}

// Added in 4.3.16 (moved from wpuf-functions.php).
/**
 * Get all the registered 2FA methods
 *
 * Each method is shaped like a gateway-selector card so the shared card
 * renderer can render them. Email OTP and SMS OTP ship as pro previews
 * for now — only TOTP is functional in the free MVP.
 *
 * @since WPUF_SINCE
 *
 * @return array
 */
function wpuf_get_2fa_methods() {
    $methods = [];

    // Note: avoid `isset( wpuf()->two_factor )` here — `ContainerTrait`
    // implements `__get` but not `__isset`, so `isset()` returns false
    // even when the container key exists. Read the value once and
    // null-check it instead.
    $manager  = function_exists( 'wpuf' ) ? wpuf()->two_factor : null;
    $registry = $manager ? $manager->registry : null;

    if ( $registry instanceof \WeDevs\Wpuf\TwoFactor\Method_Registry ) {
        foreach ( $registry->all() as $id => $method ) {
            $methods[ $id ] = [
                'admin_label'    => $method->get_label(),
                'icon'           => '',
                'is_pro_preview' => false,
            ];
        }
    }

    /**
     * Filter the settings-page list of available 2FA methods.
     *
     * Note: this filter is for the **admin settings UI** and operates on
     * the settings-shaped array. To register new methods, hook
     * `wpuf_2fa_register_methods` instead — that's the registry the
     * framework actually consults at runtime.
     */
    return apply_filters( 'wpuf_2fa_settings_methods', $methods );
}

/**
 * Whether a user must pass the WPUF second factor before getting a session
 *
 * Sign-in paths that set the auth cookie themselves (such as social
 * login) call this first and send enrolled users through the WPUF login
 * form instead. Returns false when the 2FA module is off.
 *
 * @since WPUF_SINCE
 *
 * @param int $user_id User ID.
 *
 * @return bool
 */
function wpuf_2fa_user_requires_challenge( $user_id ) {
    $login = wpuf_2fa_login_controller();

    return $login ? $login->user_requires_challenge( absint( $user_id ) ) : false;
}

/**
 * The 2FA login controller, null when the 2FA module is not loaded
 *
 * @since WPUF_SINCE
 *
 * @return \WeDevs\Wpuf\TwoFactor\Login_Controller|null
 */
function wpuf_2fa_login_controller() {
    $manager = function_exists( 'wpuf' ) ? wpuf()->two_factor : null;
    $login   = $manager ? $manager->login : null;

    return $login instanceof \WeDevs\Wpuf\TwoFactor\Login_Controller ? $login : null;
}

/**
 * Width and height of the custom avatar from the `avatar_size` setting
 * ("100x100"). A value without an "x" ("150") is square; an empty or broken
 * one is 100x100 (it gave "Undefined array key 1" and a null height).
 *
 * @since WPUF_SINCE
 *
 * @return int[] [ width, height ]
 */
function wpuf_avatar_dimensions() {
    $parts  = array_map( 'absint', explode( 'x', strtolower( (string) wpuf_get_option( 'avatar_size', 'wpuf_profile', '100x100' ) ) ) );
    $width  = ! empty( $parts[0] ) ? $parts[0] : 100;
    $height = ! empty( $parts[1] ) ? $parts[1] : $width;

    return [ $width, $height ];
}
