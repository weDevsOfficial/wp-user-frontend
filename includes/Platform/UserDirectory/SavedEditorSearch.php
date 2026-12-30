<?php

namespace WeDevs\Wpuf\Platform\UserDirectory;

use WeDevs\Wpuf\Platform\Contracts\Hookable;
use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * Before 5.0.0 the Profile block (Pro's User Directory) saved the login name and e-mail
 * address of whoever edited a page in the page content. They do not show on the page, but the
 * site search reads the content: here it skips them for everyone who may not edit the pages of
 * others. The pages are not changed; a page loses the record when it is saved in the editor.
 *
 * @since WPUF_SINCE
 */
class SavedEditorSearch implements Hookable {

    /**
     * The pages with a record. Without one a search stays as WordPress wrote it.
     */
    const PAGES = 'wpuf_saved_editor_pages';

    /**
     * Add the hooks: late, so a search clause another plugin wrote is covered too.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_filter( 'posts_search', [ $this, 'skip_saved_editor' ], 999 );
        add_filter( 'posts_search_orderby', [ $this, 'skip_saved_editor' ], 999 );
        add_action( 'pre_get_posts', [ $this, 'filter_search' ], 999 );
        add_action( 'save_post', [ $this, 'forget_pages' ], 10, 2 );
    }

    /**
     * Look for the pages again after one with the block is saved, restored or imported.
     *
     * @since WPUF_SINCE
     *
     * @param int      $post_id Post id
     * @param \WP_Post $post    Post
     *
     * @return void
     */
    public function forget_pages( $post_id, $post ) {
        if ( false !== strpos( (string) $post->post_content, 'wp:wpuf-ud/profile' ) ) {
            delete_transient( self::PAGES );
        }
    }

    /**
     * Searches that skip the filters (the link dialog of the editor, the Attach dialog of the media
     * library, get_posts()) run them for these viewers.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Query $query Query
     *
     * @return void
     */
    public function filter_search( $query ) {
        if ( $query->get( 'suppress_filters' ) && ! empty( $query->get( 's' ) ) && ! current_user_can( 'edit_others_pages' ) && $this->pages() ) {
            $query->set( 'suppress_filters', false );
        }
    }

    /**
     * Let a search clause read the page content without the saved record.
     *
     * @since WPUF_SINCE
     *
     * @param string $sql Search clause of a WP_Query
     *
     * @return string
     */
    public function skip_saved_editor( $sql ) {
        global $wpdb;

        $column = $wpdb->posts . '.post_content';

        if ( ! is_string( $sql ) || false === strpos( $sql, $column ) || current_user_can( 'edit_others_pages' ) ) {
            return $sql;
        }

        $pages = $this->pages();

        if ( ! $pages ) {
            return $sql;
        }

        $clean = $this->without_record( $column, $pages );

        // The search words are quoted strings of the clause: only the column outside of them is replaced.
        // Possessive (++, *+): a long word must not reach PHP's backtrack limit.
        $clause = preg_replace_callback(
            "/'(?:[^'\\\\]++|\\\\.|'')*+'|" . preg_quote( $column, '/' ) . '\b/s',
            function ( $found ) use ( $column, $clean ) {
                return $column === $found[0] ? $clean : $found[0];
            },
            $sql
        );

        if ( is_string( $clause ) ) {
            return $clause;
        }

        // Never the clause that reads the record: find nothing instead.
        return 'posts_search' === current_filter() ? ' AND 1 = 0 ' : '';
    }

    /**
     * Pages with a saved record, kept for a day.
     *
     * @return int[]
     */
    private function pages() {
        $pages = get_transient( self::PAGES );

        if ( ! is_array( $pages ) ) {
            $pages = Stores::posts()->ids_with_saved_editor();
            set_transient( self::PAGES, $pages, DAY_IN_SECONDS );
        }

        return $pages;
    }

    /**
     * SQL of the content, of these pages without the record: from its start to the end of the block's comment.
     * With several of them on a page, from the first to the last. No quotes in it, so it cannot
     * end a string of the clause.
     *
     * @param string $column Column
     * @param int[]  $pages  Pages with a record
     *
     * @return string
     */
    private function without_record( $column, array $pages ) {
        global $wpdb;

        $text   = function ( $value ) {
            return '_utf8mb4 0x' . bin2hex( $value );
        };
        $record = $text( '"userObject":' );
        $after  = "SUBSTRING_INDEX( {$column}, {$record}, -1 )";
        $ids    = implode( ', ', array_map( 'intval', $pages ) );

        return "IF( {$wpdb->posts}.ID IN ( {$ids} ), "
            . "CONCAT( SUBSTRING_INDEX( {$column}, {$record}, 1 ), SUBSTRING( {$after}, LOCATE( {$text( ' -->' )}, {$after} ) ) ), {$column} )";
    }
}
