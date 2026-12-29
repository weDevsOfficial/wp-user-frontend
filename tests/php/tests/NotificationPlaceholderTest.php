<?php
/**
 * Notification mails fill the placeholders of the admin's text once. Text a visitor typed is
 * never read for placeholders (wpuf-pro#2092): the mail stays as small as what was sent.
 *
 * @package WP_User_Frontend
 */

class NotificationPlaceholderTest extends WP_UnitTestCase {

    /**
     * The four builders of the post mails: new and classic UI, on submit and after a guest verified the e-mail.
     */
    public function builders() {
        return [
            'new UI, submit'            => [ \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler::class, true ],
            'new UI, guest verified'    => [ \WeDevs\Wpuf\Frontend\Frontend_Form::class, false ],
            'classic UI, submit'        => [ \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form_Ajax::class, true ],
            'classic, guest verified'   => [ \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form::class, false ],
        ];
    }

    private function mail( $builder, $template, $post_id ) {
        $form = ( new ReflectionClass( $builder ) )->newInstanceWithoutConstructor();

        return $form->prepare_mail_body( $template, get_post_field( 'post_author', $post_id ), $post_id );
    }

    private function post( array $post = [], array $meta = [] ) {
        $author = self::factory()->user->create( [ 'display_name' => 'Jane Doe', 'user_email' => uniqid() . '@example.com' ] );

        return self::factory()->post->create(
            array_merge( [ 'post_title' => 'Hello', 'post_content' => "Line 1\nLine 2", 'post_excerpt' => 'Short', 'post_author' => $author ], $post, [ 'meta_input' => $meta ] )
        );
    }

    /**
     * @dataProvider builders
     */
    public function test_every_placeholder_of_the_admins_text_is_filled( $builder, $line_breaks ) {
        $post_id = $this->post( [ 'tags_input' => [ 'red' ] ], [ 'website_url' => "https://a.test\nsecond", 'colors' => [ 'blue', 'green' ] ] );
        update_user_meta( get_post_field( 'post_author', $post_id ), 'city', 'Dhaka' );
        add_filter(
            'wpuf_notification_placeholders', function () {
                return [ '{extra}' => 'E1' ];
            }
        );

        $mail = $this->mail( $builder, "{post_title}|{post_content}|{post_excerpt}|{author}|{author_bio}|{sitename}\n{taxonomy_post_tag}|{author_meta_city}|{author_meta_session_tokens}|{extra}|{custom_website_url}|{custom_colors}|{custom_none}|{unknown}|{post_title}", $post_id );
        $nl   = $line_breaks ? '<br />' : "\n";

        $this->assertSame( "Hello|Line 1{$nl}Line 2|Short|Jane Doe|not available|" . get_bloginfo( 'name' ) . "{$nl}red|Dhaka||E1|https://a.test\nsecond|blue; green||{unknown}|Hello", $mail );
    }

    /**
     * @dataProvider builders
     */
    public function test_placeholders_a_visitor_typed_stay_text( $builder ) {
        $post_id = $this->post(
            [
                'post_title'   => '{post_content}{custom_note}{author_email}{taxonomy_category}{extra}',
                'post_content' => '{post_excerpt}{dashboard_link}',
                'post_excerpt' => '{author_meta_city}',
            ],
            [ 'note' => '{custom_secret}', 'secret' => 'hidden' ]
        );
        add_filter(
            'wpuf_notification_placeholders', function () {
                return [ '{extra}' => '{post_title}' ];
            }
        );

        $this->assertSame(
            '{post_content}{custom_note}{author_email}{taxonomy_category}{extra}|{post_excerpt}{dashboard_link}|{author_meta_city}|{custom_secret}|{post_title}',
            $this->mail( $builder, '{post_title}|{post_content}|{post_excerpt}|{custom_note}|{extra}', $post_id )
        );
    }

    /**
     * @dataProvider builders
     */
    public function test_the_mail_does_not_grow_with_typed_placeholders( $builder ) {
        $post_id = $this->post(
            [
                'post_title'   => str_repeat( '{post_content}', 5 ) . str_repeat( '{custom_a}', 200 ),
                'post_content' => str_repeat( '{post_excerpt}', 50 ),
                'post_excerpt' => str_repeat( '}', 500 ),
            ]
        );
        $post    = get_post( $post_id );
        $lookups = 0;
        add_filter(
            'get_post_metadata', function ( $value, $id, $key ) use ( &$lookups ) {
                $lookups += 'a' === $key ? 1 : 0;

                return $value;
            }, 10, 3
        );

        $this->assertSame( $post->post_title . $post->post_content, $this->mail( $builder, '{post_title}{post_content}', $post_id ) );
        $this->assertSame( 0, $lookups );

        $this->mail( $builder, str_repeat( '{custom_a}', 50 ), $post_id );
        $this->assertLessThan( 5, $lookups, 'a repeated placeholder is looked up once' );
    }

    public function test_the_shared_function_fills_its_placeholders_once() {
        $post_id = $this->post();
        update_user_meta( get_post_field( 'post_author', $post_id ), 'city', '{taxonomy_category}{extra}' );
        add_filter(
            'wpuf_notification_placeholders', function () {
                return [ '{extra}' => 'E1' ];
            }
        );

        $this->assertSame( '{taxonomy_category}{extra}|E1|{post_title}', wpuf_replace_notification_placeholders( '{author_meta_city}|{extra}|{post_title}', 0, $post_id ) );
    }

    public function registration_builders() {
        return [
            'new UI'  => [ 'WeDevs\Wpuf\Pro\Frontend\Profile_Form' ],
            'classic' => [ 'WeDevs\Wpuf\Pro\Legacy\Frontend\Profile_Form' ],
        ];
    }

    /**
     * @dataProvider registration_builders
     */
    public function test_registration_mails_fill_the_admins_text_once( $builder ) {
        if ( ! class_exists( $builder ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $user_id = self::factory()->user->create( [ 'user_login' => 'jane', 'user_email' => 'jane@example.com', 'display_name' => '{hidden}{user_email}{city}' ] );
        update_user_meta( $user_id, 'hidden', 'secret value' );
        update_user_meta( $user_id, 'city', 'Dhaka & {hidden}' );

        $this->assertSame(
            'jane|jane@example.com|{hidden}{user_email}{city}|approved<br />Dhaka &amp; {hidden}||{ open jane',
            $builder::prepare_mail_body( "{username}|{user_email}|{display_name}|{user_status}\n{city}|{no_such_key}|{ open {username}", 'approved', $user_id )
        );
    }

    public function test_the_post_approved_mail_fills_the_admins_text_once() {
        $builder = 'WeDevs\Wpuf\Pro\Admin\Post_Status_Notification';

        if ( ! class_exists( $builder ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $post_id = $this->post( [ 'post_title' => '{post_link}{post_link}' ] );
        $mail    = ( new ReflectionClass( $builder ) )->newInstanceWithoutConstructor();
        $user    = new ReflectionProperty( $builder, 'user' );
        $user->setAccessible( true );
        $user->setValue( $mail, get_userdata( get_post_field( 'post_author', $post_id ) ) );

        $this->assertSame( 'Jane Doe|{post_link}{post_link}|' . get_post_permalink( $post_id ), $mail->prepare_mail_body( get_post( $post_id ), '{display_name}|{post_title}|{post_link}' ) );
    }

    public function name_builders() {
        return [
            'menu title'            => [
                function ( $text ) {
                    return \WeDevs\Wpuf\Pro\Menu_Restriction::user_titles( $text );
                },
            ],
            'directory name format' => [
                function ( $text, $user ) {
                    if ( ! function_exists( 'wpuf_ud_get_formatted_name' ) ) {
                        require_once WPUF_PRO_ROOT . '/modules/user-directory/functions/users.php';
                    }

                    return wpuf_ud_get_formatted_name( $user, 'custom', $text );
                },
            ],
        ];
    }

    /**
     * A menu title and a directory name are filled in the same way; WordPress sets no limit to these names.
     *
     * @dataProvider name_builders
     */
    public function test_names_a_member_typed_stay_text( $fill ) {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Menu_Restriction' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $user = self::factory()->user->create_and_get( [ 'user_login' => 'jane', 'display_name' => 'Jane Doe', 'first_name' => 'Jane', 'last_name' => 'Doe', 'nickname' => 'jd' ] );
        wp_set_current_user( $user->ID );
        $this->assertSame( 'Hi Jane Doe (Jane Doe, jane, jd) Jane', $fill( 'Hi {first_name} {last_name} ({display_name}, {username}, {nickname}) {first_name}', $user ) );

        $first = str_repeat( '{last_name}', 50 );
        $last  = str_repeat( '{nickname}', 50 );
        update_user_meta( $user->ID, 'first_name', $first );
        update_user_meta( $user->ID, 'last_name', $last );
        clean_user_cache( $user->ID );
        wp_set_current_user( 0 );
        wp_set_current_user( $user->ID );

        $this->assertSame( "Hi $first $last jd", $fill( 'Hi {first_name} {last_name} {nickname}', get_userdata( $user->ID ) ) );
    }

    public function test_a_menu_title_keeps_its_fallbacks() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Menu_Restriction' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $title = 'Hi {first_name||username}{no_such} {} there';
        $this->assertSame( 'Hi  {} there', \WeDevs\Wpuf\Pro\Menu_Restriction::user_titles( $title ), 'a visitor' );

        wp_set_current_user( self::factory()->user->create( [ 'user_login' => 'jane' ] ) );
        $this->assertSame( 'Hi jane {} there', \WeDevs\Wpuf\Pro\Menu_Restriction::user_titles( $title ) );
    }

    /**
     * The titles of a menu with one item per entry: a post ID, or a label for a custom link.
     */
    private function menu( array $entries ) {
        $menu = wp_create_nav_menu( uniqid( 'menu' ) );

        foreach ( $entries as $entry ) {
            wp_update_nav_menu_item(
                $menu, 0, is_int( $entry )
                    ? [ 'menu-item-type' => 'post_type', 'menu-item-object' => 'post', 'menu-item-object-id' => $entry, 'menu-item-status' => 'publish' ]
                    : [ 'menu-item-type' => 'custom', 'menu-item-title' => $entry, 'menu-item-url' => 'https://a.test', 'menu-item-status' => 'publish' ]
            );
        }

        return $menu;
    }

    public function test_a_menu_fills_only_titles_an_admin_wrote() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Menu_Restriction' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $member = self::factory()->user->create( [ 'role' => 'author', 'user_login' => 'jane' ] );
        $menu   = $this->menu(
            [
                'Hi {username}',
                self::factory()->post->create( [ 'post_title' => 'By a member {username}', 'post_author' => $member ] ),
                self::factory()->post->create( [ 'post_title' => 'By a guest {username}', 'post_author' => 0 ] ),
                self::factory()->post->create( [ 'post_title' => 'By an admin {username}', 'post_author' => $admin ] ),
            ]
        );
        wp_set_current_user( $member );

        $this->assertSame( [ 'Hi jane', 'By a member {username}', 'By a guest {username}', 'By an admin jane' ], wp_list_pluck( wp_get_nav_menu_items( $menu ), 'title' ) );

        // A tag's name may come from a guest's form; an item another plugin makes in code is that plugin's text.
        $term = self::factory()->term->create_and_get( [ 'taxonomy' => 'post_tag', 'name' => 'Tag {username}' ] );
        wp_update_nav_menu_item( $menu, 0, [ 'menu-item-type' => 'taxonomy', 'menu-item-object' => 'post_tag', 'menu-item-object-id' => $term->term_id, 'menu-item-status' => 'publish' ] );
        $this->assertSame( 'Tag {username}', wp_list_pluck( wp_get_nav_menu_items( $menu ), 'title' )[4] );
        $this->assertSame( 'Made by jane', \WeDevs\Wpuf\Pro\Menu_Restriction::merge_item_data( (object) [ 'ID' => 0, 'object' => 'custom', 'title' => 'Made by {username}' ] )->title );
    }

    public function test_the_copy_of_a_menu_for_a_block_theme_names_nobody() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Menu_Restriction' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $menu = $this->menu( [ 'Hi {display_name} {email}!' ] );
        wp_set_current_user( self::factory()->user->create( [ 'display_name' => 'Jane Doe', 'user_email' => 'jane@example.com' ] ) );

        // Without a published navigation WordPress stores a copy of the menu on the first page view.
        $copy = WP_Navigation_Fallback::get_fallback();
        $this->assertStringContainsString( 'Hi', $copy->post_content );
        $this->assertStringNotContainsString( 'Jane', $copy->post_content );
        $this->assertStringNotContainsString( 'jane@', $copy->post_content );
        $this->assertStringNotContainsString( '{', wp_list_pluck( parse_blocks( $copy->post_content ), 'attrs' )[0]['label'] );

        // The menu itself still greets the member, now and once the copy exists.
        $this->assertSame( 'Hi Jane Doe jane@example.com!', wp_get_nav_menu_items( $menu )[0]->title );
        WP_Navigation_Fallback::get_fallback();
        $this->assertSame( 'Hi Jane Doe jane@example.com!', wp_get_nav_menu_items( $menu )[0]->title );
    }
}
