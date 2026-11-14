<?php
/**
 * Post ids out of a query result.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Support;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns what get_posts() and WP_Query return into post ids.
 *
 * A query with 'fields' => 'ids' returns ids, but its type says ids or posts:
 * the posts_results and the_posts filters may hand back either. Reading both
 * here keeps every caller correct for both, rather than casting a post object
 * to 1.
 *
 * @since 0.84.0
 */
final class PostIds {

	/**
	 * The ids of a list of posts or ids.
	 *
	 * @param iterable<int|WP_Post>|mixed $posts Query result.
	 * @return list<int>
	 */
	public static function of( $posts ): array {
		$ids = array();
		foreach ( is_iterable( $posts ) ? $posts : array() as $post ) {
			$ids[] = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
		}
		return $ids;
	}

	/**
	 * The id of the first entry, 0 for none.
	 *
	 * @param iterable<int|WP_Post>|mixed $posts Query result.
	 * @return int
	 */
	public static function first( $posts ): int {
		return self::of( $posts )[0] ?? 0;
	}
}
