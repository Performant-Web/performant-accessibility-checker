<?php
/**
 * One batch of archive rows: term archives, then post type archives, then author archives (SPEC F10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

/**
 * Reads the archives after the posts phase, in rank order, one bounded batch at a time.
 * The scan's state stays with the caller, as with Inventory.
 */
final class Archives {

	private const EPOCH = '1970-01-01 00:00:00';

	/**
	 * Run one batch.
	 *
	 * @param int           $scan_id        The scan's id (stored as `seen`).
	 * @param int           $done           Archives read so far.
	 * @param int           $inventory_done Places the home row's cap used by posts so far.
	 * @param callable|null $now            Returns the time in seconds as a float; a test can replace it.
	 * @return array{done:int,finished:bool,total:?int} `total` is set on the first call: every qualifying archive.
	 */
	public static function batch( int $scan_id, int $done, int $inventory_done, ?callable $now = null ): array {
		$now      = $now ?? static fn(): float => microtime( true );
		$start    = (float) $now();
		$terms    = self::term_count();
		$types    = self::type_dates();
		$authors  = AuthorArchives::count();
		$total    = $terms + count( $types ) + $authors;
		$room     = max( 0, Pages::cap() - 1 - $inventory_done );
		$limit    = min( Inventory::BATCH_POSTS, $room - $done, $total - $done );
		$items    = $limit > 0 ? self::read( $done, $limit, $terms, $types ) : array();
		$rows     = array();
		$consumed = 0;

		foreach ( $items as $item ) {
			$row = self::row( $scan_id, $item );
			if ( null !== $row ) {
				$rows[] = $row;
			}
			++$consumed;
			if ( (float) $now() - $start >= Inventory::BATCH_SECONDS ) {
				break;
			}
		}
		Inventory::write( $rows );

		$done += $consumed;
		return array(
			'done'     => $done,
			'finished' => $done >= min( $room, $total ),
			'total'    => 0 === $done - $consumed ? $total : null,
		);
	}

	/**
	 * The taxonomies whose terms get archive rows.
	 *
	 * @return string[]
	 */
	public static function taxonomies(): array {
		$names = array_filter( get_taxonomies(), 'is_taxonomy_viewable' );
		/**
		 * Filters the taxonomies whose term archives the inventory lists.
		 *
		 * @param string[] $taxonomies Taxonomy names.
		 */
		$names = (array) apply_filters( 'perfa11y_taxonomies', array_values( $names ) );
		return array_values( array_unique( array_filter( $names, 'is_string' ) ) );
	}

	/**
	 * The `WHERE` and arguments for the posts F1 would list.
	 *
	 * @return array{0:string,1:array<int,string|int>}
	 */
	private static function post_filter(): array {
		$types = Inventory::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		return array(
			"p.post_status = 'publish' AND p.post_password = '' AND p.ID <> %d AND p.post_type IN ({$in})",
			array_merge( array( Inventory::front_page() ), $types ),
		);
	}

	/**
	 * One query: how many terms have a listed post.
	 */
	private static function term_count(): int {
		global $wpdb;
		$names = self::taxonomies();
		if ( ! $names ) {
			return 0;
		}
		list( $where, $args ) = self::post_filter();
		$in                   = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$sql                  = "SELECT COUNT(DISTINCT tt.term_taxonomy_id) FROM {$wpdb->term_taxonomy} tt
			JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			JOIN {$wpdb->posts} p ON p.ID = tr.object_id
			WHERE tt.taxonomy IN ({$in}) AND {$where}";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( $names, $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * One query: the post types that have an archive, newest first, with the newest date of their posts.
	 *
	 * @return array<string,string> Post type => modified date.
	 */
	private static function type_dates(): array {
		global $wpdb;
		$names = array();
		foreach ( Inventory::post_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && $object->has_archive ) {
				$names[] = $type;
			}
		}
		if ( ! $names ) {
			return array();
		}
		$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$sql   = "SELECT post_type, MAX(post_modified_gmt) AS modified FROM {$wpdb->posts}
			WHERE post_status = 'publish' AND post_password = '' AND ID <> %d AND post_type IN ({$in}) GROUP BY post_type";
		$found = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( Inventory::front_page() ), $names ) ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$dates = array();
		foreach ( $names as $type ) {
			$dates[ $type ] = isset( $found[ $type ] ) ? (string) $found[ $type ]->modified : self::EPOCH;
		}
		uksort(
			$dates,
			static fn( $a, $b ) => array( $dates[ $b ], $b ) <=> array( $dates[ $a ], $a )
		);
		return $dates;
	}

	/**
	 * The archives from `$offset`, terms first.
	 *
	 * @param int                  $offset Archives already read.
	 * @param int                  $limit  How many to read.
	 * @param int                  $terms  How many term archives there are.
	 * @param array<string,string> $types  Post type archives with their dates.
	 * @return array<int,array{0:string,1:string,2:int,3:string}> Kind, subtype, term id, modified.
	 */
	private static function read( int $offset, int $limit, int $terms, array $types ): array {
		$items = array();
		if ( $offset < $terms ) {
			$items = self::terms( $offset, min( $limit, $terms - $offset ) );
		}
		$need = $limit - count( $items );
		if ( $need > 0 && $offset + count( $items ) >= $terms ) {
			$from = max( 0, $offset - $terms );
			foreach ( array_slice( $types, $from, $need, true ) as $type => $modified ) {
				$items[] = array( 'archive', (string) $type, 0, $modified );
			}
		}
		$need  = $limit - count( $items );
		$after = $terms + count( $types );
		if ( $need > 0 && $offset + count( $items ) >= $after ) {
			$items = array_merge( $items, AuthorArchives::read( max( 0, $offset - $after ), $need ) );
		}
		return $items;
	}

	/**
	 * One query: term archives in rank order.
	 *
	 * @param int $offset Terms already read.
	 * @param int $limit  How many to read.
	 * @return array<int,array{0:string,1:string,2:int,3:string}>
	 */
	private static function terms( int $offset, int $limit ): array {
		global $wpdb;
		$names                = self::taxonomies();
		list( $where, $args ) = self::post_filter();
		$in                   = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$sql                  = "SELECT tt.term_id, tt.taxonomy, MAX(p.post_modified_gmt) AS modified FROM {$wpdb->term_taxonomy} tt
			JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			JOIN {$wpdb->posts} p ON p.ID = tr.object_id
			WHERE tt.taxonomy IN ({$in}) AND {$where}
			GROUP BY tt.term_taxonomy_id ORDER BY modified DESC, tt.term_id DESC LIMIT %d OFFSET %d";
		$found                = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $names, $args, array( $limit, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found                = is_array( $found ) ? $found : array();
		_prime_term_caches( array_map( 'intval', wp_list_pluck( $found, 'term_id' ) ) );
		$items = array();
		foreach ( $found as $r ) {
			$items[] = array( 'term', (string) $r->taxonomy, (int) $r->term_id, (string) $r->modified );
		}
		return $items;
	}

	/**
	 * A row for an archive, or null with no address or when `perfa11y_skip_url` leaves it out.
	 *
	 * @param int                                     $scan_id The scan's id.
	 * @param array{0:string,1:string,2:int,3:string} $item    Kind, subtype, term id, modified.
	 * @return array<int,int|string>|null
	 */
	private static function row( int $scan_id, array $item ): ?array {
		list( $kind, $subtype, $term_id, $modified ) = $item;
		if ( 'author' === $kind ) {
			return AuthorArchives::row( $scan_id, $term_id, $modified );
		}
		if ( 'term' === $kind ) {
			$term = get_term( $term_id, $subtype );
			$url  = $term instanceof \WP_Term ? get_term_link( $term ) : false;
		} else {
			$url = get_post_type_archive_link( $subtype );
		}
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		return Inventory::row( $scan_id, $url, $kind, $subtype, $term_id, 0, $modified );
	}
}
