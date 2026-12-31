<?php
/**
 * Shortcodes and the shortcode maps
 *
 * Split out of wpuf-functions.php, which still loads every file here; every
 * function keeps its name.
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

/**
 * Map display shortcode
 *
 * @param string $meta_key
 * @param int    $post_id
 * @param array  $args
 */
function wpuf_shortcode_map( $location, $post_id = null, $args = [], $meta_key = '' ) {
    if ( ! wpuf()->is_pro() || ! $location ) {
        return;
    }

    global $post;

    // compatibility
    if ( $post_id ) {
        wpuf_shortcode_map_post( $location, $post_id, $args );

        return;
    }

    $default        = [
        'width' => 450,
        'height' => 250,
        'zoom' => 12,
    ];
    $args           = wp_parse_args( $args, $default );

    if ( is_array( $location ) ) {
        $def_address = isset( $location['address'] ) ? $location['address'] : '';
        $def_lat     = isset( $location['lat'] ) ? $location['lat'] : '';
        $def_long    = isset( $location['lng'] ) ? $location['lng'] : '';
        $location    = implode( ' || ', $location );
    } else {
        list( $def_lat, $def_long ) = explode( ',', $location );
        $def_lat                    = $def_lat ? $def_lat : 0;
        $def_long                   = $def_long ? $def_long : 0;
    }

    // The values are printed into a script: anything but a number (stored by a post author
    // or typed into the shortcode) would run as code there.
    $def_lat        = is_numeric( $def_lat ) ? $def_lat : 0;
    $def_long       = is_numeric( $def_long ) ? $def_long : 0;
    $args['zoom']   = absint( $args['zoom'] );
    $args['width']  = absint( $args['width'] );
    $args['height'] = absint( $args['height'] );
    ?>

    <div class="google-map" style="margin: 10px 0; height: <?php echo esc_attr( $args['height'] ); ?>px; width: <?php echo esc_attr( $args['width'] ); ?>px;" id="wpuf-map-<?php echo esc_attr( $meta_key . $post->ID ); ?>"></div>

    <script type="text/javascript">
        jQuery(function($){
            // Check if Google Maps API is loaded (may not be available in Elementor preview)
            if (typeof google === 'undefined' || typeof google.maps === 'undefined') {
                return;
            }

            var curpoint = new google.maps.LatLng(<?php echo esc_html( $def_lat ); ?>, <?php echo esc_html( $def_long ); ?>);

            var gmap = new google.maps.Map( $('#wpuf-map-<?php echo esc_attr( $meta_key . $post->ID ); ?>')[0], {
                center: curpoint,
                zoom: <?php echo esc_attr( $args['zoom'] ); ?>,
                mapTypeId: window.google.maps.MapTypeId.ROADMAP
            });

            var marker = new window.google.maps.Marker({
                position: curpoint,
                map: gmap,
                draggable: true
            });

        });
    </script>
    <?php
}

/**
 * Map shortcode for users
 *
 * @param string $meta_key
 * @param int    $user_id
 * @param array  $args
 *
 * @deprecated WPUF_SINCE Not used by WP User Frontend any more; kept as public API.
 */
function wpuf_shortcode_map_user( $meta_key, $user_id = null, $args = [] ) {
    _deprecated_function( __FUNCTION__, 'WPUF_SINCE' );

    $location = get_user_meta( $user_id, $meta_key, true );
    wpuf_shortcode_map( $location, null, $args, $meta_key );
}

/**
 * Map shortcode post posts
 *
 * @global object $post
 *
 * @param string $meta_key
 * @param int    $post_id
 * @param array  $args
 */
function wpuf_shortcode_map_post( $meta_key, $post_id = null, $args = [] ) {
    global $post;

    if ( ! $post_id ) {
        $post_id = $post->ID;
    }

    $location = get_post_meta( $post_id, $meta_key, true );
    wpuf_shortcode_map( $location, null, $args, $meta_key );
}

function wpuf_meta_shortcode( $atts ) {
    global $post;

    $attrs = shortcode_atts(
        [
            'name'   => '',
            'type'   => 'normal',
            'size'   => 'thumbnail',
            'height' => 250,
            'width'  => 450,
            'zoom'   => 12,
        ], $atts
    );

    $name   = $attrs['name'];
    $type   = $attrs['type'];
    $size   = $attrs['size'];
    $width  = $attrs['width'];
    $height = $attrs['height'];
    $zoom   = $attrs['zoom'];

    if ( empty( $name ) ) {
        return;
    }

    if ( 'image' === $type || 'file' === $type ) {
        $images = get_post_meta( $post->ID, $name, true );

        if ( ! is_array( $images ) ) {
            $images = (array) $images;
        }

        if ( $images ) {
            $html = '';

            foreach ( $images as $attachment_id ) {
                if ( 'image' === $type ) {
                    $thumb = wp_get_attachment_image( $attachment_id, $size );
                } else {
                    $thumb = esc_html( get_post_field( 'post_title', $attachment_id ) );
                }

                $full_size = wp_get_attachment_url( $attachment_id );
                $html      .= sprintf( '<a href="%s">%s</a> ', esc_url( $full_size ), $thumb );
            }

            return $html;
        }
    } elseif ( 'map' === $type ) {
        ob_start();
        wpuf_shortcode_map(
            $name, $post->ID, [
                'width' => $width,
                'height' => $height,
                'zoom' => $zoom,
            ]
        );

        return ob_get_clean();
    } elseif ( 'repeat' === $type ) {
        return wp_kses_post( implode( '; ', get_post_meta( $post->ID, $name ) ) );
    } elseif ( 'normal' === $type ) {
        return wp_kses_post( implode( ', ', get_post_meta( $post->ID, $name ) ) );
    } else {
        return wp_kses_post( make_clickable( strip_shortcodes( implode( ', ', get_post_meta( $post->ID, $name ) ) ) ) );
    }
}

/**
 * Check the current post for the existence of a short code
 *
 * @see http://wp.tutsplus.com/articles/quick-tip-improving-shortcodes-with-the-has_shortcode-function/
 *
 * @param string $shortcode
 *
 * @return bool
 */
function wpuf_has_shortcode( $shortcode = '', $post_id = false ) {
    $post_to_check = ( false === $post_id ) ? get_post( get_the_ID() ) : get_post( $post_id );

    if ( ! $post_to_check ) {
        return false;
    }

    // false because we have to search through the post content first
    $found = false;

    // if no short code was provided, return false
    if ( ! $shortcode ) {
        return $found;
    }

    // check the post content for the short code
    if ( stripos( $post_to_check->post_content, '[' . $shortcode ) !== false ) {
        // we have found the short code
        $found = true;
    }

    // page builders that keep the layout outside post_content, e.g. Oxygen
    if ( ! $found && wpuf_builder_layout_has_shortcode( $shortcode, $post_to_check->ID ) ) {
        $found = true;
    }

    return $found;
}

/**
 * Normalize submitted text before checking it for protected shortcodes
 *
 * Runs the value through the same wp_kses() pass used when the post is
 * saved, then removes NUL and other control bytes, so the text that is
 * checked matches the text that ends up stored.
 *
 * @since WPUF_SINCE
 *
 * @param string $value raw (unslashed) submitted value
 *
 * @return string
 */
function wpuf_normalize_for_shortcode_check( $value ) {
    if ( ! is_string( $value ) || '' === $value ) {
        return '';
    }

    $value = wp_kses( $value, wp_kses_allowed_html( 'post' ) );
    $value = wp_kses_no_null( $value );

    return (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
}

/**
 * Escape the protected shortcodes in text a visitor wrote (comments, comment excerpts, author names)
 *
 * Core prints comment text, excerpts and author names into pages (the Latest Comments block)
 * before the page's shortcodes run, so a `[wpuf-registration]` written in a
 * comment ran with the page's author trusted (wpuf-pro#2079).
 *
 * @since WPUF_SINCE
 *
 * @param string $text Comment text or excerpt
 *
 * @return string
 */
function wpuf_escape_protected_shortcodes_in_comment( $text ) {
    if ( ! is_string( $text ) || false === strpos( $text, '[' ) ) {
        return $text;
    }

    foreach ( wpuf_get_protected_shortcodes() as $shortcode ) {
        $text = preg_replace( '/\[(' . preg_quote( $shortcode, '/' ) . ')(?![\w-])/i', '&lbrack;$1', $text );
    }

    return $text;
}

function wpuf_get_protected_shortcodes() {
    return [
        'wpuf-registration',
    ];
}

/**
 * Find the first protected shortcode present in the given values
 *
 * Normalizes each value the same way the submitted value is normalized before
 * it is stored, so the text that is checked matches the text that ends up in
 * the database.
 *
 * @since 4.3.15
 *
 * @param array|string $values one or more values to check
 *
 * @return string the protected shortcode that was found, or an empty string
 */
function wpuf_find_protected_shortcode( $values ) {
    $protected_shortcodes = wpuf_get_protected_shortcodes();

    foreach ( (array) $values as $value ) {
        if ( ! is_string( $value ) || '' === $value ) {
            continue;
        }

        // wp_insert_post() and update_post_meta() unslash once more before saving,
        // so check the value both as submitted and as it would be stored.
        $candidates = [
            wpuf_normalize_for_shortcode_check( $value ),
            wpuf_normalize_for_shortcode_check( wp_unslash( $value ) ),
        ];

        foreach ( $candidates as $text ) {
            // strip_shortcodes() can join a tag that was split by another shortcode,
            // so check the text after every pass too: the last pass would remove the
            // joined tag itself. Nesting deeper than the cap is refused outright.
            $passes = 0;

            do {
                foreach ( $protected_shortcodes as $shortcode ) {
                    if ( false !== stripos( $text, '[' . $shortcode ) ) {
                        return $shortcode;
                    }
                }

                $previous = $text;
                $text     = strip_shortcodes( $text );
                ++$passes;
            } while ( $text !== $previous && $passes <= WPUF_STRIP_SHORTCODE_PASSES );

            if ( $text !== $previous && ! empty( $protected_shortcodes ) ) {
                return reset( $protected_shortcodes );
            }
        }
    }

    return '';
}

/**
 * Find a protected shortcode in the values a post form submission will store
 *
 * Walks every field of the form, including fields nested in columns and array
 * values such as checkboxes, plus post_title, post_content and post_excerpt,
 * which are stored whatever fields the form defines. The submit and the draft
 * endpoints both use it, so they accept and reject the same payloads.
 *
 * @since 4.3.15
 *
 * @param array $form_fields the fields of the submitted form
 *
 * @return string the protected shortcode that was found, or an empty string
 */
function wpuf_find_protected_shortcode_in_submission( $form_fields ) {
    $names = [ 'post_title', 'post_content', 'post_excerpt', 'wpuf_files_data' ];

    foreach ( (array) $form_fields as $field ) {
        $names[] = isset( $field['name'] ) ? $field['name'] : '';

        $columns = isset( $field['inner_fields'] ) && is_array( $field['inner_fields'] ) ? $field['inner_fields'] : [];

        foreach ( $columns as $column ) {
            foreach ( (array) $column as $inner ) {
                $names[] = isset( $inner['name'] ) ? $inner['name'] : '';
            }
        }
    }

    $values = [];

    foreach ( array_unique( array_filter( $names, 'is_string' ) ) as $name ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- callers verify the nonce; values are normalized by the helper and only compared, never stored.
        if ( '' === $name || ! isset( $_POST[ $name ] ) ) {
            continue;
        }

        $posted = wp_unslash( $_POST[ $name ] );
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if ( is_array( $posted ) ) {
            array_walk_recursive(
                $posted, function ( $value ) use ( &$values ) {
                    $values[] = $value;
                }
            );
        } else {
            $values[] = $posted;
        }
    }

    return wpuf_find_protected_shortcode( $values );
}

/**
 * Check and modify the post content not to render shortcode values
 * in the frontend for any user except admin.
 *
 * @since 3.6.6
 *
 * @return string
 */
function wpuf_modify_shortcodes( $content ) {
    global $pagenow;

    $post = get_post();

    if ( ! ( $post instanceof WP_Post ) ) {
        return $content;
    }

    if ( 'post.php' === $pagenow ) {
        return $content;
    }

    // get the id of the user who last edited the post
    $user_id = (int) get_post_meta( $post->ID, '_edit_last', true );

    if ( $user_id ) {
        $last_editor = get_userdata( $user_id );

        // last modified by an admin (or by a user that no longer exists), returns
        // the content as it is, as before. A user who exists but has no role (a
        // demoted author) is not trusted: an empty role list used to count as "gone".
        if ( ! $last_editor || in_array( 'administrator', (array) $last_editor->roles, true ) ) {
            return $content;
        }
    } else {
        // Posts inserted straight through wp_insert_post(), as the draft endpoint
        // and the REST API do, carry no _edit_last. Judge them by their author:
        // no user behind the content (created by code, WP-CLI or an import), an
        // administrator, or a user trusted with unfiltered HTML (editor) keeps it
        // as it is. Authors, contributors and subscribers get the protected
        // shortcodes escaped. The administrator check stays because administrators
        // lack unfiltered_html on multisite.
        $author = get_userdata( (int) $post->post_author );

        // A guest submission is stored under the default post owner, usually an
        // administrator, so its author says nothing about who wrote it.
        $form_id       = (int) get_post_meta( $post->ID, '_wpuf_form_id', true );
        $form_settings = $form_id ? wpuf_get_form_settings( $form_id ) : [];
        $is_guest_form = isset( $form_settings['post_permission'] ) && 'guest_post' === $form_settings['post_permission'];

        if ( ! $is_guest_form && ( ! $author || in_array( 'administrator', (array) $author->roles, true ) || user_can( $author, 'unfiltered_html' ) ) ) {
            return $content;
        }
    }

    $protected_shortcodes = wpuf_get_protected_shortcodes();

    foreach ( $protected_shortcodes as $shortcode ) {
        $search_for = '[' . $shortcode;

        if ( strpos( $content, $search_for ) !== false ) {
            // Break every opening "[tag" that WordPress would read as this shortcode,
            // whatever follows it: attributes may span lines, so matching up to the
            // closing bracket missed "[tag" followed by a newline.
            $pattern = '/\[(' . preg_quote( $shortcode, '/' ) . ')(?![\w-])/';

            $content = preg_replace( $pattern, '&lbrack;$1', $content );
        }
    }

    return $content;
}

// Added in 4.3.16 (moved from wpuf-functions.php).
if ( ! defined( 'WPUF_STRIP_SHORTCODE_PASSES' ) ) {
    // Enough for any real nesting; deeper input is escaped instead of stripped.
    define( 'WPUF_STRIP_SHORTCODE_PASSES', 5 );
}

/**
 * Check whether a page builder layout contains a shortcode
 *
 * Builders like Oxygen keep the layout in their own post meta and leave
 * post_content empty, so wpuf_has_shortcode() cannot see a shortcode placed in
 * a builder element. Without this the frontend assets never get enqueued on
 * such pages and every script driven WPUF form stops working.
 *
 * @since WPUF_SINCE
 *
 * @param string $shortcode shortcode tag, without brackets
 * @param int    $post_id   post to inspect
 *
 * @return bool
 */
function wpuf_builder_layout_has_shortcode( $shortcode, $post_id ) {
    if ( empty( $shortcode ) || empty( $post_id ) ) {
        return false;
    }

    $needle = '[' . $shortcode;

    $meta_keys = apply_filters(
        'wpuf_builder_layout_meta_keys', [
            '_ct_builder_shortcodes', // Oxygen
            '_ct_builder_json',       // Oxygen
            '_elementor_data',        // Elementor
        ]
    );

    foreach ( $meta_keys as $meta_key ) {
        $layout = get_post_meta( $post_id, $meta_key, true );

        if ( is_string( $layout ) && stripos( $layout, $needle ) !== false ) {
            return true;
        }
    }

    // Oxygen can also serve the shortcode from the template applied to this request
    if (
        defined( 'CT_VERSION' )
        && absint( $post_id ) === absint( get_the_ID() )
        && function_exists( 'ct_template_output' )
    ) {
        static $oxygen_template = null;

        if ( null === $oxygen_template ) {
            $template        = ct_template_output( true );
            $oxygen_template = is_string( $template ) ? $template : '';
        }

        if ( '' !== $oxygen_template && stripos( $oxygen_template, $needle ) !== false ) {
            return true;
        }
    }

    return false;
}

/**
 * Escape square brackets as HTML entities so do_shortcode() can not find a tag
 *
 * The browser shows the same text. The hex form matters: do_shortcode() ends by
 * turning `&#91;` and `&#93;` back into brackets, so a second pass over the same
 * text (a page builder, a Query Loop in a page) would run the shortcode.
 *
 * @since WPUF_SINCE
 *
 * @param string $text
 *
 * @return string
 */
function wpuf_escape_shortcode_brackets( $text ) {
    return str_replace( [ '[', ']', '&#91;', '&#93;' ], [ '&#x5B;', '&#x5D;', '&#x5B;', '&#x5D;' ], (string) $text );
}

/**
 * Keep the shortcodes in finished WPUF markup from running
 *
 * Markup printed by a block, a page builder widget or an early `the_content`
 * filter goes through the page's do_shortcode() afterwards, so a shortcode in a
 * member's bio, a post title or a search term in it would run. Only a bracket
 * that opens a registered shortcode changes, and the browser shows the same text.
 *
 * @since WPUF_SINCE
 *
 * @param string $html Finished markup
 *
 * @return string
 */
function wpuf_escape_output_shortcodes( $html ) {
    global $shortcode_tags;

    if ( ! is_string( $html ) || empty( $shortcode_tags ) || ( false === strpos( $html, '[' ) && false === strpos( $html, '&#91;' ) ) ) {
        return $html;
    }

    $tags = [];

    foreach ( array_keys( $shortcode_tags ) as $tag ) {
        $tags[] = preg_quote( (string) $tag, '/' );
    }

    $pattern = '/(?:\[|&#91;)(?=(?:' . implode( '|', $tags ) . ')(?![\w-]))/';

    // Entities mean nothing inside a JSON boot script: the bracket gets its JSON escape there.
    $parts = preg_split( '/(<script\b[^>]*application\/json[^>]*>[^<]*<\/script>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );

    if ( ! is_array( $parts ) ) {
        return wpuf_escape_shortcode_brackets( $html );
    }

    foreach ( $parts as $index => $part ) {
        // Odd parts are the JSON scripts.
        $parts[ $index ] = preg_replace( $pattern, $index % 2 ? '\\\\u005b' : '&#x5B;', $part );
    }

    return implode( '', $parts );
}

/**
 * Keep the output of a WPUF shortcode from running shortcodes in a second pass
 *
 * @since WPUF_SINCE
 *
 * @param string $output Shortcode output
 * @param string $tag    Shortcode tag
 *
 * @return string
 */
function wpuf_escape_own_shortcode_output( $output, $tag ) {
    // The restriction shortcodes wrap the page author's own text, whose shortcodes may still have to run.
    if ( 0 !== strpos( (string) $tag, 'wpuf' ) || in_array( $tag, [ 'wpuf_restrict', 'wpuf_partial_restriction' ], true ) ) {
        return $output;
    }

    return wpuf_escape_output_shortcodes( $output );
}

/**
 * Add the WPUF shortcodes used in the content to the tags strip_shortcodes() removes
 *
 * WPUF registers its shortcodes on frontend requests only, so during an
 * admin-ajax submission strip_shortcodes() did not know them and kept them.
 *
 * @since WPUF_SINCE
 *
 * @param array  $tags    Shortcode tags to remove
 * @param string $content Content the shortcodes are removed from
 *
 * @return array
 */
function wpuf_add_own_shortcode_tagnames( $tags, $content ) {
    preg_match_all( '/\[(wpuf[-_][\w-]+)/', $content, $matches );

    return array_unique( array_merge( (array) $tags, $matches[1] ) );
}

/**
 * Escape square brackets in the keys and text values of block attributes
 *
 * @since WPUF_SINCE
 *
 * @param mixed $value Attribute value
 *
 * @return mixed
 */
function wpuf_escape_block_attribute_brackets( $value ) {
    if ( is_string( $value ) ) {
        return wpuf_escape_shortcode_brackets( $value );
    }

    if ( ! is_array( $value ) ) {
        return $value;
    }

    $escaped = [];

    foreach ( $value as $key => $item ) {
        $key             = is_string( $key ) ? wpuf_escape_shortcode_brackets( $key ) : $key;
        $escaped[ $key ] = wpuf_escape_block_attribute_brackets( $item );
    }

    return $escaped;
}

/**
 * Escape the shortcodes that block rendering would bring to life
 *
 * The core do_blocks() runs before do_shortcode(): it prints block attributes (the
 * Search block label) into the page, and it removes the block comments, which
 * joins a tag split by one ("[gall<!-- wp:x /-->ery]") (wpuf-pro#2080).
 *
 * @since WPUF_SINCE
 *
 * @param string $content
 *
 * @return string
 */
function wpuf_escape_shortcodes_in_blocks( $content ) {
    $escape_attributes = function ( $block ) use ( &$escape_attributes ) {
        $block['attrs']       = wpuf_escape_block_attribute_brackets( $block['attrs'] );
        $block['innerBlocks'] = array_map( $escape_attributes, $block['innerBlocks'] );

        return $block;
    };

    $content = serialize_blocks( array_map( $escape_attributes, parse_blocks( $content ) ) );
    $parts   = preg_split( '/(<!--.*?-->)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );

    // Even parts are text, odd parts are comments. A "[" still open where a comment starts is escaped.
    for ( $i = 0, $last = count( $parts ) - 1; $i < $last; $i += 2 ) {
        $closed      = strrpos( $parts[ $i ], ']' );
        $open_from   = false === $closed ? 0 : $closed + 1;
        $parts[ $i ] = substr( $parts[ $i ], 0, $open_from ) . wpuf_escape_shortcode_brackets( substr( $parts[ $i ], $open_from ) );
    }

    return implode( '', $parts );
}

/**
 * Turn the directory blocks in user input into plain comments, so they print nothing
 *
 * They list members, as the directory shortcodes that wpuf_strip_shortcodes_fully() removes. Whoever may edit
 * the posts of others keeps them: an editor may place these blocks in WordPress itself. WordPress removes a
 * level of backslashes when it saves, so a name with backslashes in it counts as well.
 *
 * @since WPUF_SINCE
 *
 * @param string $content Content
 *
 * @return string
 */
function wpuf_disable_directory_blocks( $content ) {
    if ( current_user_can( 'edit_others_posts' ) ) {
        return $content;
    }

    $name = implode( '\\\\*', array_map( 'preg_quote', str_split( 'wp:wpuf-ud' ) ) );

    return (string) preg_replace( '#(<!--[\s\\\\/]*)' . $name . '#', '$1wpuf-ud', $content );
}

/**
 * Remove every registered shortcode from user input, until none is left
 *
 * The core strip_shortcodes() makes a single pass, so a shortcode split by another one
 * ("[gall[caption]ery]") comes back whole once the inner one is removed. The
 * passes are capped so crafted nesting can not burn CPU; whatever still
 * changes after the cap gets its brackets escaped instead. Brackets inside HTML
 * tags are escaped too, because strip_shortcodes() skips attributes while
 * do_shortcode() still runs shortcodes found there. Block markup is handled by
 * wpuf_escape_shortcodes_in_blocks(); other HTML comments are left as they are,
 * do_shortcode() never runs inside them.
 *
 * @since WPUF_SINCE
 *
 * @param string $content
 *
 * @return string
 */
function wpuf_strip_shortcodes_fully( $content ) {
    if ( ! is_string( $content ) || '' === $content ) {
        return $content;
    }

    $passes = 0;

    // do_shortcode() turns these entities into brackets, for a second pass to run.
    $content = str_replace( [ '&#91;', '&#93;' ], [ '&#x5B;', '&#x5D;' ], $content );

    add_filter( 'strip_shortcodes_tagnames', 'wpuf_add_own_shortcode_tagnames', 10, 2 );

    do {
        $previous = $content;
        $content  = strip_shortcodes( $content );
        ++$passes;
    } while ( $content !== $previous && $passes < WPUF_STRIP_SHORTCODE_PASSES );

    remove_filter( 'strip_shortcodes_tagnames', 'wpuf_add_own_shortcode_tagnames', 10 );

    if ( $content !== $previous ) {
        $content = wpuf_escape_shortcode_brackets( $content );
    }

    if ( false !== strpos( $content, '<!--' ) ) {
        $content = wpuf_escape_shortcodes_in_blocks( wpuf_disable_directory_blocks( $content ) );
    }

    if ( false !== strpos( $content, '<' ) ) {
        $content = preg_replace_callback(
            '/<!--.*?-->|<[^<>]*>/s',
            function ( $tag ) {
                // Block attributes are escaped above; WordPress escapes shortcodes in other comments at render.
                if ( 0 === strpos( $tag[0], '<!--' ) ) {
                    return $tag[0];
                }

                return wpuf_escape_shortcode_brackets( $tag[0] );
            },
            $content
        );
    }

    return $content;
}

/**
 * What stands in for a part whose module is off: a hint for administrators, and
 * for visitors the given sentence or nothing.
 *
 * @since WPUF_SINCE
 *
 * @param string $module  Module name
 * @param string $visitor What a visitor reads
 *
 * @return string
 */
function wpuf_module_off_note( $module, $visitor = '' ) {
    if ( current_user_can( 'manage_options' ) ) {
        $visitor = sprintf(
            /* translators: %s: module name */
            __( 'This part needs the %s module of WP User Frontend Pro. Only administrators see this note.', 'wp-user-frontend' ),
            $module
        );
    }

    return '' === $visitor ? '' : '<p class="wpuf-module-off-note">' . esc_html( $visitor ) . '</p>';
}

/**
 * A page made of User Directory blocks while Pro's module is off: say that the
 * directory is not available, in place of an empty page. A profile block beside
 * a directory block in the same post adds nothing.
 *
 * @since WPUF_SINCE
 *
 * @param string|null $output Block output, null to render it
 * @param array       $block  Parsed block
 *
 * @return string|null
 */
function wpuf_user_directory_block_off( $output, $block ) {
    $name = isset( $block['blockName'] ) ? $block['blockName'] : '';

    if ( null !== $output || ! in_array( $name, [ 'wpuf-ud/directory', 'wpuf-ud/profile' ], true ) || WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
        return $output;
    }

    if ( 'wpuf-ud/profile' === $name && has_block( 'wpuf-ud/directory' ) ) {
        return '';
    }

    return wpuf_module_off_note( __( 'User Directory', 'wp-user-frontend' ), __( 'This user directory is not available right now.', 'wp-user-frontend' ) );
}

add_filter( 'pre_render_block', 'wpuf_user_directory_block_off', 10, 2 );

/**
 * Shortcodes of Pro modules that nothing registered (the module or Pro is
 * off): instead of their raw text, nothing for visitors and a one-line hint
 * for administrators. A User Directory is often the whole page, so a visitor
 * reads that it is not available. Restricted content stays hidden.
 *
 * @since WPUF_SINCE
 *
 * @return void
 */
function wpuf_register_module_off_shortcodes() {
    $modules = [
        'wpuf_comments'            => __( 'Comments Manager', 'wp-user-frontend' ),
        'wpuf_qr'                  => __( 'QR Code', 'wp-user-frontend' ),
        'wpuf_user_tags'           => __( 'User Directory', 'wp-user-frontend' ),
        'wpuf_user_listing'        => __( 'User Directory', 'wp-user-frontend' ),
        'wpuf_user_listing_id'     => __( 'User Directory', 'wp-user-frontend' ),
        'wpuf_restrict'            => __( 'Content Restriction', 'wp-user-frontend' ),
        'wpuf_partial_restriction' => __( 'Content Restriction', 'wp-user-frontend' ),
    ];

    foreach ( $modules as $tag => $module ) {
        if ( shortcode_exists( $tag ) ) {
            continue;
        }

        add_shortcode(
            $tag,
            function () use ( $module, $tag ) {
                $directory = in_array( $tag, [ 'wpuf_user_listing', 'wpuf_user_listing_id' ], true );

                return wpuf_module_off_note( $module, $directory ? __( 'This user directory is not available right now.', 'wp-user-frontend' ) : '' );
            }
        );
    }
}

add_action( 'init', 'wpuf_register_module_off_shortcodes', 999 );
