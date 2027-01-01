<?php
/**
 * Private messages of the new design (Pro module): the conversation list, its search and Word attachments.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProPrivateMessageTest extends WP_UnitTestCase {

    private $service;

    private $me;

    public function set_up() {
        parent::set_up();

        if ( ! defined( 'WPUF_PRO_ROOT' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        global $wpdb;

        require_once WPUF_PRO_ROOT . '/modules/private-message/class-conversation.php';
        require_once WPUF_PRO_ROOT . '/modules/private-message/includes/class-message-service.php';

        $wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}wpuf_message ( `id` int(11) NOT NULL AUTO_INCREMENT, `from` int(11) NOT NULL, `to` int(11) NOT NULL, `message` longtext, `status` BIT NOT NULL DEFAULT 0, `from_del` BIT NOT NULL DEFAULT 0, `to_del` BIT NOT NULL DEFAULT 0, `created` datetime NOT NULL, PRIMARY KEY (`id`) )" ); // phpcs:ignore WordPress.DB

        $this->service = new WPUF_Message_Service( new WPUF_Conversation() );
        $this->me      = self::factory()->user->create();
        wp_set_current_user( $this->me );
    }

    private function message( $from, $to, $text, $created = '2026-12-01 10:00:00', $raw = false ) {
        global $wpdb;

        $wpdb->insert( $wpdb->prefix . 'wpuf_message', [ 'from' => $from, 'to' => $to, 'message' => $raw ? $text : maybe_serialize( [ 'text' => $text, 'files' => [] ] ), 'created' => $created ] ); // phpcs:ignore WordPress.DB

        return $wpdb->insert_id;
    }

    private function partners( array $answer ) {
        return array_map( 'intval', wp_list_pluck( $answer['threads'], 'user_id' ) );
    }

    public function test_every_conversation_can_be_reached_ten_at_a_time() {
        $users = self::factory()->user->create_many( 23 );

        // All in the same minute, as older messages are stored: the last one sent comes first.
        foreach ( $users as $user ) {
            $this->message( $user, $this->me, 'Hello' );
        }

        $newest = array_reverse( $users );
        $first  = $this->service->threads();
        $third  = $this->service->threads( '', 20 );

        $this->assertSame( array_slice( $newest, 0, 10 ), $this->partners( $first ) );
        $this->assertTrue( $first['more'] );
        $this->assertSame( array_slice( $newest, 10, 10 ), $this->partners( $this->service->threads( '', 10 ) ) );
        $this->assertSame( array_slice( $newest, 20 ), $this->partners( $third ) );
        $this->assertFalse( $third['more'] );
        $this->assertCount( 23, $this->service->threads( '', 0, 100 )['threads'] );
        $this->assertSame( [], $this->service->threads( '', 30 )['threads'] );
    }

    public function test_the_last_message_is_the_one_sent_last() {
        $other = self::factory()->user->create();
        $this->message( $this->me, $other, 'First' );
        $this->message( $other, $this->me, 'Second' );
        $this->assertSame( 'Second', $this->service->threads()['threads'][0]['message']['text'] );

        $sent = $this->service->send( $other, 'Now' );
        $this->assertNotWPError( $sent );
        $this->assertSame( 'Now', $this->service->threads()['threads'][0]['message']['text'] );

        global $wpdb;
        $created = $wpdb->get_var( $wpdb->prepare( "SELECT created FROM {$wpdb->prefix}wpuf_message WHERE id = %d", $sent['message_id'] ) ); // phpcs:ignore WordPress.DB
        $this->assertEqualsWithDelta( time(), strtotime( $created . ' UTC' ), 3, 'stored in UTC with its seconds' );
    }

    public function test_the_search_looks_at_the_text_only() {
        $users = self::factory()->user->create_many( 5 );
        $this->message( $users[0], $this->me, 'Hello there' );
        $this->message( $users[1], $this->me, 'Send me the files' );
        $this->message( $users[2], $this->me, '50% off "today"' );
        $this->message( $users[3], $this->me, 'a plain text row of an import', '2026-12-01 10:00:00', true );
        $this->message( $users[4], $users[0], 'files that are not mine' );

        $found = function ( $term ) {
            return $this->partners( $this->service->threads( $term ) );
        };

        $this->assertSame( [ $users[1] ], $found( 'files' ) );
        $this->assertSame( [ $users[3] ], $found( 'text' ) );
        $this->assertSame( [ $users[0] ], $found( 'HELLO' ) );
        $this->assertSame( [ $users[2] ], $found( '50%' ) );
        $this->assertSame( [ $users[2] ], $found( '"today"' ) );
        $this->assertSame( [], $found( 's:4' ) );
        $this->assertSame( [], $found( 'a:2' ) );
    }

    private function upload( array $entries, $name = 'letter.docx' ) {
        $tmp = wp_tempnam( $name );
        $zip = new ZipArchive();
        $zip->open( $tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE );

        foreach ( $entries as $entry => $content ) {
            $zip->addFromString( $entry, $content );
        }

        $zip->close();

        return $this->service->upload_files( [ 'name' => [ $name ], 'tmp_name' => [ $tmp ], 'size' => [ filesize( $tmp ) ], 'type' => [ 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ] ] );
    }

    public function test_a_word_document_can_be_attached_and_other_archives_can_not() {
        $word = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
            '_rels/.rels'         => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>',
            'word/document.xml'   => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>',
        ];

        $ids = $this->upload( $word );
        $this->assertIsArray( $ids, is_wp_error( $ids ) ? $ids->get_error_message() : '' );
        $this->assertSame( 'docx', pathinfo( get_attached_file( $ids[0] ), PATHINFO_EXTENSION ) );
        wp_delete_file( get_attached_file( $ids[0] ) );

        // Files in another order, as other writers make them: some servers only see a zip.
        $ids = $this->upload( array_reverse( $word, true ) );
        $this->assertIsArray( $ids, is_wp_error( $ids ) ? $ids->get_error_message() : '' );
        wp_delete_file( get_attached_file( $ids[0] ) );

        foreach ( [
            'a zip'         => [ 'readme.txt' => 'x' ],
            'no document'   => array_diff_key( $word, [ '[Content_Types].xml' => 1 ] ),
            'macros'        => $word + [ 'word/vbaProject.bin' => 'x' ],
            'renamed macros' => [ '[Content_Types].xml' => str_replace( '</Types>', '<Override PartName="/word/other.bin" ContentType="application/vnd.ms-office.vbaProject"/></Types>', $word['[Content_Types].xml'] ) ] + $word + [ 'word/other.bin' => 'x' ],
            'a macro document' => [ '[Content_Types].xml' => str_replace( 'openxmlformats-officedocument.wordprocessingml.document.main', 'ms-word.document.macroEnabled.main', $word['[Content_Types].xml'] ) ] + $word,
            'a script'      => $word + [ 'word/media/run.php' => 'x' ],
            'a python file' => $word + [ 'word/media/run.py' => 'x' ],
            'an hta file'   => $word + [ 'run.hta' => 'x' ],
            'phtm'          => $word + [ 'word/a.phtm' => 'x' ],
            'phps'          => $word + [ 'word/a.phps' => 'x' ],
            'psm1'          => $word + [ 'word/a.psm1' => 'x' ],
            'written as a code' => [ '[Content_Types].xml' => str_replace( '</Types>', '<Override PartName="/word/o.bin" ContentType="application/vnd.ms-office.vba&#80;roject"/></Types>', $word['[Content_Types].xml'] ) ] + $word,
            'a second list' => $word + [ '[CONTENT_TYPES].xml' => 'x' ],
            'a huge list'   => [ '[Content_Types].xml' => $word['[Content_Types].xml'] . str_repeat( ' ', 2 * 1024 * 1024 ) ] + $word,
            'a list that is big when packed' => [ '[Content_Types].xml' => $word['[Content_Types].xml'] . '<!--' . bin2hex( random_bytes( 100 * 1024 ) ) . '-->' ] + $word,
            'a script, caps' => $word + [ 'word/media/RUN.PHTML' => 'x' ],
        ] as $case => $entries ) {
            $this->assertWPError( $this->upload( $entries ), $case );
        }

        $this->assertWPError( $this->upload( $word, 'letter.zip' ), 'the name must say docx' );

        // Word Online names the document part document2.xml.
        $online = [ '[Content_Types].xml' => str_replace( '/word/document.xml', '/word/document2.xml', $word['[Content_Types].xml'] ), 'word/document2.xml' => $word['word/document.xml'] ];
        $ids    = $this->upload( $online );
        $this->assertIsArray( $ids, is_wp_error( $ids ) ? $ids->get_error_message() : '' );
        wp_delete_file( get_attached_file( $ids[0] ) );
    }

    /**
     * Real files of WordPress's own tests: from Google Docs (PHP 8.0 says its type twice) and Pages.
     */
    public function test_word_files_of_other_writers_can_be_attached() {
        foreach ( [ 'double-mime-type.docx', 'pages-to-word.docx' ] as $name ) {
            $tmp = wp_tempnam( $name );
            copy( DIR_TESTDATA . '/uploads/' . $name, $tmp );
            $ids = $this->service->upload_files( [ 'name' => [ $name ], 'tmp_name' => [ $tmp ], 'size' => [ filesize( $tmp ) ], 'type' => [ 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ] ] );

            $this->assertIsArray( $ids, $name . ' ' . ( is_wp_error( $ids ) ? $ids->get_error_message() : '' ) );
            wp_delete_file( get_attached_file( $ids[0] ) );
        }
    }
}
