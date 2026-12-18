<?php
/**
 * The Events Calendar 6: an event saved by Save Draft, or edited from the
 * front end while unpublished, is stored with plain wp_insert_post(). It had
 * no UTC date meta and no custom-tables row, so the Account page and
 * [wpuf_dashboard] did not list it. Every save hook now syncs it.
 *
 * TEC is not loaded in the test suite: a stub stands in for its custom-tables
 * updater and the tribe() locator.
 *
 * @package WP_User_Frontend
 */

namespace TEC\Events\Custom_Tables\V1\Updates {
    if ( ! class_exists( Events::class ) ) {
        class Events {
            public $updated = [];

            public function update( $post_id ) {
                $this->updated[] = $post_id;

                return true;
            }
        }
    }
}

namespace {
    if ( ! function_exists( 'tribe' ) ) {
        function tribe( $slug ) {
            static $instances = [];

            if ( ! isset( $instances[ $slug ] ) ) {
                $instances[ $slug ] = new $slug();
            }

            return $instances[ $slug ];
        }
    }

    class EventCustomTablesSyncTest extends WP_UnitTestCase {

        public function set_up() {
            parent::set_up();
            register_post_type( 'tribe_events' );
            update_option( 'timezone_string', 'Asia/Dhaka' );
        }

        public function test_draft_save_writes_utc_meta_and_the_custom_tables_row() {
            $handler = new \WeDevs\Wpuf\Integrations\Events_Calendar\Handlers\Event_Handler( null );

            $event_id = self::factory()->post->create( [ 'post_type' => 'tribe_events', 'post_status' => 'draft' ] );
            update_post_meta( $event_id, '_EventStartDate', '12/20/2026 10:00' );
            update_post_meta( $event_id, '_EventEndDate', '2026-12-20 12:00:00' );

            do_action( 'wpuf_draft_post_after_insert', $event_id, 1, [], [] );

            $this->assertSame( '2026-12-20 10:00:00', get_post_meta( $event_id, '_EventStartDate', true ) );
            $this->assertSame( 'Asia/Dhaka', get_post_meta( $event_id, '_EventTimezone', true ) );
            $this->assertSame( '2026-12-20 04:00:00', get_post_meta( $event_id, '_EventStartDateUTC', true ) );
            $this->assertSame( '2026-12-20 06:00:00', get_post_meta( $event_id, '_EventEndDateUTC', true ) );
            $this->assertSame( '7200', get_post_meta( $event_id, '_EventDuration', true ) );
            $this->assertContains( $event_id, tribe( \TEC\Events\Custom_Tables\V1\Updates\Events::class )->updated );

            unset( $handler );
        }

        public function test_other_post_types_and_dateless_events_are_left_alone() {
            $handler = new \WeDevs\Wpuf\Integrations\Events_Calendar\Handlers\Event_Handler( null );

            $post_id  = self::factory()->post->create();
            $event_id = self::factory()->post->create( [ 'post_type' => 'tribe_events' ] );

            $handler->sync_event_custom_tables( $post_id );
            $handler->sync_event_custom_tables( $event_id );

            $this->assertSame( '', get_post_meta( $event_id, '_EventStartDateUTC', true ) );
            $this->assertNotContains( $event_id, tribe( \TEC\Events\Custom_Tables\V1\Updates\Events::class )->updated );
        }
    }
}
