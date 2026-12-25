<?php
/**
 * What the editor panel shows about one post: its page's last scan and its images without alt text (SPEC F9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Editor;

use Performant\AccessibilityChecker\Admin\PageStatus;
use Performant\AccessibilityChecker\Admin\Screen;
use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Rules;
use WP_HTML_Tag_Processor;
use WP_Post;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Two queries of ours at most: the page row and its findings. No score, grade or percentage (must-never 2).
 */
final class PostReport {

	public const MAX_IMAGES = 50;

	/**
	 * The answer of GET /editor/<id>.
	 *
	 * @param WP_Post $post The post.
	 * @return array<string,mixed>
	 */
	public static function for_post( WP_Post $post ): array {
		$public = self::is_public( $post );
		$page   = $public ? self::page( $post ) : null;
		return array(
			'post_id'  => (int) $post->ID,
			'public'   => $public,
			'page'     => $page ? $page['page'] : null,
			'findings' => $page ? $page['findings'] : array(),
			'images'   => self::images( $post ),
		);
	}

	/**
	 * Whether visitors can see the post: published, no password, not dated in the future.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function is_public( WP_Post $post ): bool {
		return 'publish' === $post->post_status
			&& '' === $post->post_password
			&& $post->post_date_gmt <= gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * The post's page row and its findings that are not ignored.
	 *
	 * @param WP_Post $post The post.
	 * @return array{page:array<string,mixed>,findings:array<int,array<string,mixed>>}|null
	 */
	private static function page( WP_Post $post ): ?array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$show  = $wpdb->hide_errors();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, url, scan_status, scanned FROM {$table} WHERE object_id = %d AND object_type IN ('post','home') ORDER BY object_type = 'post' DESC LIMIT 1",
				$post->ID
			),
			ARRAY_A
		);
		$wpdb->show_errors( $show );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$labels   = PageStatus::labels();
		$scanned  = empty( $row['scanned'] ) ? null : gmdate( 'c', (int) strtotime( $row['scanned'] . ' UTC' ) );
		$findings = array();
		if ( 'ok' === $row['scan_status'] ) {
			$findings = self::findings( (int) $row['id'] );
		}
		return array(
			'page'     => array(
				'id'          => (int) $row['id'],
				'scan_status' => (string) $row['scan_status'],
				'label'       => $labels[ $row['scan_status'] ] ?? (string) $row['scan_status'],
				'scanned'     => $scanned,
				'changed'     => null !== $scanned && $post->post_modified_gmt > $row['scanned'],
				'view_url'    => add_query_arg(
					array(
						'page' => Screen::SLUG,
						'tab'  => 'pages',
						'view' => 'page',
						'id'   => (int) $row['id'],
					),
					admin_url( 'tools.php' )
				),
			),
			'findings' => $findings,
		);
	}

	/**
	 * The page's findings that are not ignored: issues first, highest impact, most elements, rule id.
	 *
	 * @param int $page_id The page row.
	 * @return array<int,array<string,mixed>>
	 */
	private static function findings( int $page_id ): array {
		$out = array();
		foreach ( Findings::for_page( $page_id ) as $finding ) {
			if ( $finding['ignored'] ) {
				continue;
			}
			$out[] = array(
				'rule'         => $finding['rule'],
				'title'        => Rules::title( $finding['rule'] ),
				'kind'         => $finding['kind'],
				'impact'       => $finding['impact'],
				'impact_label' => Rules::impact_label( $finding['impact'] ),
				'elements'     => $finding['elements'],
			);
		}
		usort(
			$out,
			static fn( array $a, array $b ): int => array( 'review' === $a['kind'], $b['impact'], $b['elements'], $a['rule'] )
				<=> array( 'review' === $b['kind'], $a['impact'], $a['elements'], $b['rule'] )
		);
		return $out;
	}

	/**
	 * Up to 50 images of the stored content with no alt text, in document order.
	 *
	 * @param WP_Post $post The post.
	 * @return array<int,array{src:string,attachment_id:int,alt_tab_url:string}>
	 */
	private static function images( WP_Post $post ): array {
		$out   = array();
		$html  = new WP_HTML_Tag_Processor( $post->post_content );
		$found = 0;
		while ( $found < self::MAX_IMAGES && $html->next_tag( 'IMG' ) ) {
			if ( ! self::lacks_alt( $html ) ) {
				continue;
			}
			++$found;
			$id    = self::attachment_id( (string) $html->get_attribute( 'class' ) );
			$out[] = array(
				'src'           => (string) $html->get_attribute( 'src' ),
				'attachment_id' => $id,
				'alt_tab_url'   => $id > 0 ? add_query_arg(
					array(
						'page' => Screen::SLUG,
						'tab'  => 'alt',
					),
					admin_url( 'tools.php' )
				) : '',
			);
		}
		return $out;
	}

	/**
	 * No alt, or an empty one, and not marked as decoration by role or aria-hidden.
	 *
	 * @param WP_HTML_Tag_Processor $html At an IMG tag.
	 */
	private static function lacks_alt( WP_HTML_Tag_Processor $html ): bool {
		$alt = $html->get_attribute( 'alt' );
		if ( is_string( $alt ) && '' !== trim( $alt ) ) {
			return false;
		}
		$role = $html->get_attribute( 'role' );
		if ( is_string( $role ) && in_array( strtolower( trim( $role ) ), array( 'presentation', 'none' ), true ) ) {
			return false;
		}
		$hidden = $html->get_attribute( 'aria-hidden' );
		return ! ( is_string( $hidden ) && 'true' === strtolower( trim( $hidden ) ) );
	}

	/**
	 * The library image named by the first `wp-image-<id>` class, 0 when none or not an image.
	 *
	 * @param string $classes The class attribute.
	 */
	private static function attachment_id( string $classes ): int {
		if ( ! preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $classes, $m ) ) {
			return 0;
		}
		$id = (int) $m[1];
		return $id > 0 && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ? $id : 0;
	}
}
