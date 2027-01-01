<?php
/**
 * Page titles in the classic form builder (a Vue app) never carry a "{{ }}"
 * template delimiter, written as braces or as HTML entities (#1929, #1852).
 *
 * @package WP_User_Frontend
 */

class TemplateDelimiterSinksTest extends WP_UnitTestCase {

    public function test_brace_entities_are_neutralized() {
        foreach ( [ '{{7*7}}', '&#123;&#123;7*7&#125;&#125;', '&#x7b;&#x7B;7*7&#x7d;&#x7d;', '&lbrace;&lcub;7*7&rbrace;&rcub;', '&#0123&#123;7*7}}' ] as $title ) {
            $this->assertStringNotContainsString( '{{', wpuf_neutralize_template_delimiters( $title ), $title );
        }

        $this->assertSame( 'Plain {title}', wpuf_neutralize_template_delimiters( 'Plain {title}' ) );
    }

    public function test_classic_builder_page_lists_neutralize_titles() {
        $files = [
            WPUF_ROOT . '/includes/Legacy/root/admin/html/form-settings-post-edit.php',
            WPUF_ROOT . '/includes/Legacy/root/admin/html/form-settings-post.php',
        ];

        if ( defined( 'WPUF_PRO_ROOT' ) ) {
            $files[] = WPUF_PRO_ROOT . '/includes/Legacy/Admin/Profile_Form.php';
        }

        foreach ( $files as $file ) {
            $code = (string) file_get_contents( $file );

            // Every page title printed into the builder goes through the neutralizer.
            $this->assertSame( 0, preg_match( '/esc_(attr|html)\\(\\s*\\$page->post_title\\s*\\)/', $code ), basename( $file ) );
            $this->assertStringContainsString( 'wpuf_neutralize_template_delimiters( $page->post_title )', $code, basename( $file ) );
        }
    }
}
