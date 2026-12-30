<?php
/**
 * Author archive rows: the third kind of archive (SPEC F10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Every user with a published post of type `post` has an author archive; this counts and reads them.
 */
final class AuthorArchives {

	/**
	 * Whether author archives are listed: `post` is listed and the filter allows it.
	 */
	public static function enabled(): bool {
		if ( ! in_array( 'post', Inventory::post_types(), true ) ) {
			return false;
		}
		/**
		 * Filters whether author archives are listed.
		 *
		 * @param bool $list True (default) to list them, false to list none.
		 */
		return (bool) apply_filters( 'perfa11y_author_archives', true );
	}

	/**
	 * One query: how many authors qualify.
	 */
	public static function count(): int {
		global $wpdb;
		if ( ! self::enabled() ) {
			return 0;
		}
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_author) FROM {$wpdb->posts} WHERE " . self::WHERE ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * One query: authors in rank order, with the newest date of their posts. Primes the user objects.
	 *
	 * @param int $offset Authors already read.
	 * @param int $limit  How many to read.
	 * @return array<int,array{0:string,1:string,2:int,3:string}> Kind, subtype, user id, modified.
	 */
	public static function read( int $offset, int $limit ): array {
		global $wpdb;
		$sql   = $wpdb->prepare(
			"SELECT post_author, MAX(post_modified_gmt) AS modified FROM {$wpdb->posts} WHERE " . self::WHERE . ' GROUP BY post_author ORDER BY modified DESC, post_author DESC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$limit,
			$offset
		);
		$found = $wpdb->get_results( $sql );
		$found = is_array( $found ) ? $found : array();
		cache_users( array_map( 'intval', wp_list_pluck( $found, 'post_author' ) ) );
		$items = array();
		foreach ( $found as $r ) {
			$items[] = array( 'author', '', (int) $r->post_author, (string) $r->modified );
		}
		return $items;
	}

	/**
	 * A row for an author archive, or null with no address or when `perfa11y_skip_url` leaves it out.
	 *
	 * @param int    $scan_id  The scan's id.
	 * @param int    $user_id  The user.
	 * @param string $modified Newest `post_modified_gmt` of their posts.
	 * @return array<int,int|string>|null
	 */
	public static function row( int $scan_id, int $user_id, string $modified ): ?array {
		$url = get_author_posts_url( $user_id );
		if ( '' === $url ) {
			return null;
		}
		return Inventory::row( $scan_id, $url, 'author', '', $user_id, 0, $modified );
	}

	private const WHERE = "post_type = 'post' AND post_status = 'publish' AND post_password = ''";
}
