<?php
/**
 * The network walk of `wp performant-a11y cleanup --network` (SPEC §14).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Cli;

use Performant\AccessibilityChecker\Lifecycle;

/**
 * Removes the plugin's data from every site of a network, 100 sites at a time.
 */
final class Cleanup {

	private const BATCH = 100;

	/**
	 * The exit-2 error for `cleanup` without --network or off a network, else null.
	 *
	 * @param array<string,mixed> $assoc The flags.
	 */
	public static function error( array $assoc ): ?string {
		return empty( $assoc['network'] ) || ! is_multisite() ? 'cleanup needs --network and a multisite network.' : null;
	}

	/**
	 * The walk: sets the network option only when every site succeeded.
	 *
	 * @return array{cleaned:array<int,int>,failed:array<int,string>} Cleaned ids, and failed ids with their error.
	 */
	public static function network(): array {
		$out    = array(
			'cleaned' => array(),
			'failed'  => array(),
		);
		$offset = 0;
		$more   = true;
		while ( $more ) {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::BATCH,
					'offset'  => $offset,
					'orderby' => 'blog_id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				self::site( (int) $id, $out );
			}
			$offset += self::BATCH;
			$more    = self::BATCH === count( $ids );
		}
		if ( ! $out['failed'] ) {
			update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		}
		return $out;
	}

	/**
	 * Cleans one site and records the outcome in $out.
	 *
	 * @param int                                                    $id  The blog id.
	 * @param array{cleaned:array<int,int>,failed:array<int,string>} $out The running result, by reference.
	 */
	private static function site( int $id, array &$out ): void {
		switch_to_blog( $id );
		$error = Lifecycle::cleanup_site();
		restore_current_blog();
		if ( '' === $error ) {
			$out['cleaned'][] = $id;
		} else {
			$out['failed'][ $id ] = $error;
		}
	}
}
