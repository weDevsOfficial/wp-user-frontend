<?php

namespace WeDevs\Wpuf\Integrations\Events_Calendar\Handlers;

use WeDevs\Wpuf\Integrations\Events_Calendar\Compatibility\TEC_Compatibility_Manager;
use WeDevs\Wpuf\Integrations\Events_Calendar\Compatibility\TEC_V6_Compatibility;

/**
 * Event Handler for Events Calendar
 *
 * Handles all event creation and editing operations
 *
 * @since 4.1.9
 */
class Event_Handler {
    /**
     * @var TEC_Compatibility_Manager
     */
    protected $compatibility_manager;

    /**
     * Constructor
     *
     * @param TEC_Compatibility_Manager $compatibility_manager
     */
    public function __construct( $compatibility_manager ) {
        // Before Pro's organizer save (priority 1000), so Pro still has the last word.
        add_action( 'wpuf_add_post_after_insert', [ $this, 'save_multiple_organizers' ], 999 );
        add_action( 'wpuf_edit_post_after_update', [ $this, 'save_multiple_organizers' ], 999 );

        $this->compatibility_manager = $compatibility_manager;

        // Late, after Pro writes the venue / organizer back (priority 999).
        add_action( 'wpuf_add_post_after_insert', [ $this, 'unlink_invalid_linked_posts' ], 1001 );
        add_action( 'wpuf_edit_post_after_update', [ $this, 'unlink_invalid_linked_posts' ], 1001 );

        // Every save path (submit, edit, Save Draft, both UIs) ends here, also the
        // ones that fall back to wp_insert_post() and skip TEC's own date save.
        add_action( 'wpuf_add_post_after_insert', [ $this, 'sync_event_custom_tables' ], 1002 );
        add_action( 'wpuf_edit_post_after_update', [ $this, 'sync_event_custom_tables' ], 1002 );
        add_action( 'wpuf_draft_post_after_insert', [ $this, 'sync_event_custom_tables' ], 1002 );
    }

    /**
     * Write the UTC date meta and the TEC custom tables row of a saved event
     *
     * The Save Draft path and the update fallback store the event with plain
     * wp_insert_post(), without _EventStartDateUTC / _EventEndDateUTC /
     * _EventTimezone / _EventDuration. TEC 6 then has no occurrence row, and
     * its front end queries (Account page, [wpuf_dashboard]) hide the event.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Saved post ID.
     *
     * @return void
     */
    public function sync_event_custom_tables( $post_id ) {
        $updates = 'TEC\\Events\\Custom_Tables\\V1\\Updates\\Events';

        if ( 'tribe_events' !== get_post_type( $post_id ) || ! class_exists( $updates ) || ! function_exists( 'tribe' ) ) {
            return;
        }

        $tec   = new TEC_V6_Compatibility();
        $start = $tec->format_date_for_tec( get_post_meta( $post_id, '_EventStartDate', true ) );
        $end   = $tec->format_date_for_tec( get_post_meta( $post_id, '_EventEndDate', true ) );

        if ( ! $start ) {
            return;
        }

        if ( ! $end || $end < $start ) {
            $end = $start;
        }

        $timezone = get_post_meta( $post_id, '_EventTimezone', true );

        if ( ! $timezone ) {
            $timezone = class_exists( 'Tribe__Timezones' ) ? \Tribe__Timezones::wp_timezone_string() : wp_timezone_string();
        }

        try {
            $zone      = new \DateTimeZone( $timezone );
            $start_utc = ( new \DateTime( $start, $zone ) )->setTimezone( new \DateTimeZone( 'UTC' ) );
            $end_utc   = ( new \DateTime( $end, $zone ) )->setTimezone( new \DateTimeZone( 'UTC' ) );
        } catch ( \Exception $e ) {
            return;
        }

        update_post_meta( $post_id, '_EventStartDate', $start );
        update_post_meta( $post_id, '_EventEndDate', $end );
        update_post_meta( $post_id, '_EventTimezone', $timezone );
        update_post_meta( $post_id, '_EventTimezoneAbbr', ( new \DateTime( $start, $zone ) )->format( 'T' ) );
        update_post_meta( $post_id, '_EventStartDateUTC', $start_utc->format( 'Y-m-d H:i:s' ) );
        update_post_meta( $post_id, '_EventEndDateUTC', $end_utc->format( 'Y-m-d H:i:s' ) );
        update_post_meta( $post_id, '_EventDuration', $end_utc->getTimestamp() - $start_utc->getTimestamp() );

        tribe( $updates )->update( $post_id );
    }

    /**
     * Remove venue / organizer links that do not point to a venue / organizer
     *
     * The form saves the raw dropdown value into _EventVenueID / _EventOrganizerID.
     * "- Select -" is -1, which TEC's meta sanitizing stores as post 1, so the
     * event was linked to an unrelated post.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Saved post ID.
     *
     * @return void
     */
    public function unlink_invalid_linked_posts( $post_id ) {
        if ( 'tribe_events' !== get_post_type( $post_id ) ) {
            return;
        }

        $linked = [
            '_EventVenueID'     => 'tribe_venue',
            '_EventOrganizerID' => 'tribe_organizer',
        ];

        foreach ( $linked as $meta_key => $post_type ) {
            foreach ( get_post_meta( $post_id, $meta_key, false ) as $linked_id ) {
                if ( ! is_numeric( $linked_id ) || $post_type !== get_post_type( (int) $linked_id ) ) {
                    delete_post_meta( $post_id, $meta_key, $linked_id );
                }
            }
        }
    }

    /**
     * Save the organizers of a Multi Select _EventOrganizerID field, one meta row each
     *
     * The form saves the picks as one "12 | 15" value, which The Events Calendar
     * can not read, so the event ended up with no organizer. TEC keeps one
     * _EventOrganizerID row per organizer; write it that way.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Saved post ID.
     *
     * @return void
     */
    public function save_multiple_organizers( $post_id ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- runs inside the WPUF submit handler, after its nonce check.
        if ( 'tribe_events' !== get_post_type( $post_id ) || ! isset( $_POST['_EventOrganizerID'] ) || ! is_array( $_POST['_EventOrganizerID'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
        $organizer_ids = array_unique( array_map( 'absint', wp_unslash( $_POST['_EventOrganizerID'] ) ) );

        delete_post_meta( $post_id, '_EventOrganizerID' );

        foreach ( $organizer_ids as $organizer_id ) {
            if ( 'tribe_organizer' === get_post_type( $organizer_id ) && 'publish' === get_post_status( $organizer_id ) ) {
                add_post_meta( $post_id, '_EventOrganizerID', $organizer_id );
            }
        }
    }

    /**
     * Handle event submission with automatic compatibility routing
     *
     * This is a thin delegation layer that routes to the appropriate TEC version handler.
     * All the actual logic is handled by the compatibility classes.
     *
     * @since 4.1.9
     *
     * @param array $postarr       WordPress post array (title, content, status, etc.)
     * @param array $meta_vars     Form meta fields (event dates, cost, URL, etc.)
     * @param int   $form_id       WPUF form ID
     * @param array $form_settings WPUF form settings
     * @return int|false Event post ID on success, false on failure
     */
    public function handle_event_submission( $postarr, $meta_vars, $form_id, $form_settings ) {
        // Get the appropriate compatibility handler (V5 or V6)
        $compatibility_handler = $this->compatibility_manager->get_compatibility_handler();

        if ( ! $compatibility_handler || ! $compatibility_handler->is_active() ) {
            // Fallback to standard WordPress post creation if TEC is not available
            return wp_insert_post( wp_slash( $postarr ) );
        }

        // Delegate to the appropriate compatibility handler
        // All the complex logic is handled by TEC_V5_Compatibility or TEC_V6_Compatibility
        return $compatibility_handler->save_event( $postarr, $meta_vars, $form_id, $form_settings );
    }
}
