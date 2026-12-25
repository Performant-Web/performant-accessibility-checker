<?php
/**
 * One batch of the inventory of public pages (SPEC F1, steps 1 to 3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

/**
 * Reads qualifying posts in rank order, one bounded batch at a time, and writes their rows.
 * The scan's state stays with the caller: it passes `$done` in and keeps what comes back.
 */
final class Inventory {

	public const BATCH_POSTS   = 500;
	public const BATCH_SECONDS = 20;
	private const CHUNK        = 250;
	private const EPOCH        = '1970-01-01 00:00:00';

	/**
	 * Run one batch.
	 *
	 * @param int           $scan_id The scan's id (stored as `seen`).
	 * @param string        $scope   `all` or `changed`.
	 * @param int           $done    Posts the inventory has read so far.
	 * @param int           $width   The scan's frame width: `changed` queues rows scanned at another.
	 * @param callable|null $now     Returns the time in seconds as a float; a test can replace it.
	 * @return array{done:int,finished:bool,public_total:?int,queued:?int}
	 */
	public static function batch( int $scan_id, string $scope, int $done, int $width = 1280, ?callable $now = null ): array {
		$now   = $now ?? static fn(): float => microtime( true );
		$start = (float) $now();
		$rows  = array();
		$total = null;

		if ( 0 === $done ) {
			$stats = self::first_stats();
			$total = 1 + $stats['qualifying'];
			$home  = self::home_row( $scan_id, $stats['newest'] );
			if ( null !== $home ) {
				$rows[] = $home;
			}
		}

		$remaining = Pages::cap() - 1 - $done;
		$limit     = min( self::BATCH_POSTS, $remaining );
		$posts     = $limit > 0 ? self::read( $done, $limit + 1 ) : array();
		$processed = 0;

		foreach ( array_slice( $posts, 0, max( 0, $limit ) ) as $post ) {
			$row = self::post_row( $scan_id, $post );
			if ( null !== $row ) {
				$rows[] = $row;
			}
			++$processed;
			if ( (float) $now() - $start >= self::BATCH_SECONDS ) {
				break;
			}
		}

		self::write( $rows );

		$done    += $processed;
		$finished = $done >= Pages::cap() - 1 || count( $posts ) <= $processed;

		return array(
			'done'         => $done,
			'finished'     => $finished,
			'public_total' => $total,
			'queued'       => $finished ? self::finish( $scan_id, $scope, $width ) : null,
		);
	}

	/**
	 * The post types that are listed.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array_diff( array_filter( get_post_types(), 'is_post_type_viewable' ), array( 'attachment' ) );
		/**
		 * Filters the post types the inventory lists.
		 *
		 * @param string[] $types Post type names.
		 */
		$types = (array) apply_filters( 'perfa11y_post_types', array_values( $types ) );
		$types = array_values( array_unique( array_filter( $types, 'is_string' ) ) );
		return $types ? $types : array( '__none__' );
	}

	/**
	 * The static front page's id, or 0 when the home page shows posts.
	 */
	private static function front_page(): int {
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	/**
	 * One query: how many posts qualify, and the newest modified date of published posts of type `post`.
	 *
	 * @return array{qualifying:int,newest:?string}
	 */
	private static function first_stats(): array {
		global $wpdb;
		$types = self::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql   = "SELECT SUM( post_type IN ({$in}) AND post_password = '' AND ID <> %d ) AS qualifying,
			MAX( CASE WHEN post_type = 'post' THEN post_modified_gmt END ) AS newest
			FROM {$wpdb->posts}
			WHERE post_status = 'publish' AND ( post_type IN ({$in}) OR post_type = 'post' )";
		$args  = array_merge( $types, array( self::front_page() ), $types );
		$row   = $wpdb->get_row( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'qualifying' => (int) ( $row['qualifying'] ?? 0 ),
			'newest'     => isset( $row['newest'] ) ? (string) $row['newest'] : null,
		);
	}

	/**
	 * Qualifying posts in rank order.
	 *
	 * @param int $offset Posts already read.
	 * @param int $limit  How many to read.
	 * @return array<int,\stdClass>
	 */
	private static function read( int $offset, int $limit ): array {
		global $wpdb;
		$types = self::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql   = "SELECT ID, post_type, post_modified_gmt FROM {$wpdb->posts}
			WHERE post_type IN ({$in}) AND post_status = 'publish' AND post_password = '' AND ID <> %d
			ORDER BY post_modified_gmt DESC, ID DESC LIMIT %d OFFSET %d";
		$args  = array_merge( $types, array( self::front_page(), $limit, $offset ) );
		$found = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $found ) ? $found : array();
	}

	/**
	 * The home row, or null when `perfa11y_skip_url` leaves it out.
	 *
	 * @param int         $scan_id The scan's id.
	 * @param string|null $newest  The newest modified date of published posts, if any.
	 * @return array<int,int|string>|null
	 */
	private static function home_row( int $scan_id, ?string $newest ): ?array {
		$front    = self::front_page();
		$modified = $newest ?? self::EPOCH;
		if ( $front > 0 ) {
			$page     = get_post( $front );
			$modified = $page ? $page->post_modified_gmt : self::EPOCH;
		}
		return self::row( $scan_id, home_url( '/' ), 'home', '', $front, 1, $modified );
	}

	/**
	 * A post's row, or null when it has no address or `perfa11y_skip_url` leaves it out.
	 *
	 * @param int       $scan_id The scan's id.
	 * @param \stdClass $post    Row with ID, post_type and post_modified_gmt.
	 * @return array<int,int|string>|null
	 */
	private static function post_row( int $scan_id, \stdClass $post ): ?array {
		$url = get_permalink( (int) $post->ID );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		return self::row( $scan_id, $url, 'post', (string) $post->post_type, (int) $post->ID, 0, (string) $post->post_modified_gmt );
	}

	/**
	 * Build a row, applying `perfa11y_skip_url`.
	 *
	 * @param int    $scan_id  The scan's id.
	 * @param string $url      The address.
	 * @param string $type     `home` or `post`.
	 * @param string $subtype  The post type.
	 * @param int    $object_id The post's id.
	 * @param int    $is_home  1 for the home row.
	 * @param string $modified UTC date.
	 * @return array<int,int|string>|null
	 */
	private static function row( int $scan_id, string $url, string $type, string $subtype, int $object_id, int $is_home, string $modified ): ?array {
		/**
		 * Filters whether an address is left out of the page list.
		 *
		 * @param bool   $skip True to leave the address out.
		 * @param string $url  The address.
		 */
		if ( apply_filters( 'perfa11y_skip_url', false, $url ) ) {
			return null;
		}
		return array(
			Pages::hash( $url ),
			$url,
			$type,
			$subtype,
			$object_id,
			$is_home,
			$modified,
			$scan_id,
		);
	}

	/**
	 * Insert or update rows, 250 to a statement: keeps a 500-post batch within SPEC §10's 8 queries.
	 *
	 * @param array<int,array<int,int|string>> $rows Rows as built by row().
	 */
	private static function write( array $rows ): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		foreach ( array_chunk( $rows, self::CHUNK ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $row ) {
				$values[] = '(%s,%s,%s,%s,%d,%d,%s,%d)';
				$args     = array_merge( $args, $row );
			}
			$sql = "INSERT INTO {$table} (url_hash,url,object_type,object_subtype,object_id,is_home,modified,seen) VALUES "
				. implode( ',', $values )
				. ' ON DUPLICATE KEY UPDATE url = VALUES(url), object_type = VALUES(object_type), object_subtype = VALUES(object_subtype),'
				. ' object_id = VALUES(object_id), is_home = VALUES(is_home), modified = VALUES(modified), seen = VALUES(seen)';
			$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * The last batch: drop rows this scan did not see, then queue the rows the scan will visit.
	 *
	 * @param int    $scan_id The scan's id.
	 * @param string $scope   `all` or `changed`.
	 * @param int    $width   The scan's frame width.
	 * @return int How many rows are queued.
	 */
	private static function finish( int $scan_id, string $scope, int $width ): int {
		global $wpdb;
		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );

		$wpdb->query(
			$wpdb->prepare( "DELETE p, f FROM {$pages} p LEFT JOIN {$finds} f ON f.page_id = p.id WHERE p.seen <> %d", $scan_id )
		);

		$queue = 'changed' === $scope
			? $wpdb->prepare( "( scan_status <> 'ok' OR scanned IS NULL OR modified > scanned OR scan_width <> %d )", $width )
			: '1';
		$wpdb->query( "UPDATE {$pages} SET queued = IF( {$queue}, 1, 0 )" );

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages} WHERE queued = 1" );
	}
}
