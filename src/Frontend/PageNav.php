<?php
/**
 * The page before and the page after a handbook page.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Frontend;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\PostIds;
use LivingHandbook\Training\PathView;
use LivingHandbook\Training\Training;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the neighbours of a page in the reading order of its handbook and
 * renders the links to them.
 *
 * The reading order is the order of the navigation, read from top to bottom
 * with every branch open: a page is followed by its first child, then by its
 * next sibling, then by the next sibling of the nearest ancestor that has one.
 * Within one parent the pages are ordered by menu order and then by title, as
 * in PageTree::children_map().
 *
 * The neighbours are not read off that map. The map is the whole handbook, and
 * the navigation block on the same page has just built it; building it a
 * second time would double the cost of the navigation for two links. Instead
 * this asks for what it needs: the first child, the siblings of the page and,
 * only where a branch ends, the siblings of an ancestor. Each of those is a
 * query for ids below one parent, small whatever the size of the handbook.
 *
 * Every query goes through WP_Query, so the access layer applies to it as to
 * every other read of handbook pages, and each neighbour is checked once more
 * with AccessController::can_view_post() before it is linked.
 *
 * @since 0.83.0
 */
final class PageNav {

	/**
	 * How many levels the search for the next page climbs at most. A guard
	 * against a loop in the parents, which WordPress prevents but a database
	 * edited by hand can contain.
	 */
	private const MAX_DEPTH = 20;

	/**
	 * Renders the links to the previous and the next page.
	 *
	 * Returns an empty string on anything that is not a single handbook page in
	 * a handbook, when the page has no neighbour, and while the page is read as
	 * a lesson: there the learning path decides what comes next, and two
	 * different "Next" links on one page would send the reader two ways.
	 *
	 * @return string
	 */
	public static function render(): string {
		$post = get_post();
		if ( ! $post instanceof WP_Post || Handbook::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return '';
		}
		if ( Training::is_enabled() && '' !== PathView::render_path_nav() ) {
			return '';
		}

		$term_id = Handbooks::for_post( $post->ID );
		if ( $term_id <= 0 ) {
			return '';
		}

		$neighbours = self::neighbours( $post, $term_id );
		$user_id    = get_current_user_id();
		$links      = '';
		foreach ( array( 'prev', 'next' ) as $direction ) {
			$id = $neighbours[ $direction ];
			if ( $id <= 0 || ! AccessController::can_view_post( $id, $user_id ) ) {
				continue;
			}
			$permalink = get_permalink( $id );
			if ( ! is_string( $permalink ) ) {
				continue;
			}
			$links .= sprintf(
				'<a class="living-handbook-pagenav__step living-handbook-pagenav__step--%1$s" href="%2$s" rel="%1$s">'
				// The space between the two parts is for the accessible name: the
				// link is a column on screen, and without it a screen reader that
				// reads the text as written says "PreviousContent".
				. '<span class="living-handbook-pagenav__direction">%3$s</span> '
				. '<span class="living-handbook-pagenav__title">%4$s</span></a>',
				esc_attr( $direction ),
				esc_url( $permalink ),
				esc_html( 'prev' === $direction ? __( 'Previous', 'living-handbook' ) : __( 'Next', 'living-handbook' ) ),
				esc_html( get_the_title( $id ) )
			);
		}

		if ( '' === $links ) {
			return '';
		}

		return sprintf(
			'<nav class="living-handbook-pagenav" aria-label="%1$s">%2$s</nav>',
			esc_attr__( 'Previous and next page', 'living-handbook' ),
			$links
		);
	}

	/**
	 * Finds the page before and the page after a page in its handbook.
	 *
	 * @param WP_Post $post    The page.
	 * @param int     $term_id Its handbook.
	 * @return array{prev:int, next:int} Post ids, 0 where there is none.
	 */
	public static function neighbours( WP_Post $post, int $term_id ): array {
		$found    = array(
			'prev' => 0,
			'next' => 0,
		);
		$siblings = self::children( (int) $post->post_parent, $term_id );
		$index    = array_search( (int) $post->ID, $siblings, true );
		if ( false === $index ) {
			// Not among the published pages of its handbook under this parent: a
			// page the query hides from this reader, or one whose parent lies in
			// another handbook. It has no place in the order.
			return $found;
		}
		$index = (int) $index;

		// Before: the last page of the branch that hangs on the previous
		// sibling, or, for a first child, the parent itself.
		if ( $index > 0 ) {
			$candidate = $siblings[ $index - 1 ];
			for ( $depth = 0; $depth < self::MAX_DEPTH; $depth++ ) {
				$last = self::children( $candidate, $term_id, 'DESC', 1 );
				if ( array() === $last ) {
					break;
				}
				$candidate = $last[0];
			}
			$found['prev'] = $candidate;
		} elseif ( (int) $post->post_parent > 0 && Handbooks::for_post( (int) $post->post_parent ) === $term_id ) {
			$found['prev'] = (int) $post->post_parent;
		}

		// After: the first child, or the next sibling, or the next sibling of the
		// nearest ancestor that has one.
		$first_child = self::children( (int) $post->ID, $term_id, 'ASC', 1 );
		if ( array() !== $first_child ) {
			$found['next'] = $first_child[0];
			return $found;
		}

		$node          = $post;
		$node_siblings = $siblings;
		$node_index    = $index;
		for ( $depth = 0; $depth < self::MAX_DEPTH; $depth++ ) {
			if ( isset( $node_siblings[ $node_index + 1 ] ) ) {
				$found['next'] = $node_siblings[ $node_index + 1 ];
				break;
			}
			$parent_id = (int) $node->post_parent;
			if ( $parent_id <= 0 || Handbooks::for_post( $parent_id ) !== $term_id ) {
				break;
			}
			$parent = get_post( $parent_id );
			if ( ! $parent instanceof WP_Post ) {
				break;
			}
			$node          = $parent;
			$node_siblings = self::children( (int) $node->post_parent, $term_id );
			$position      = array_search( (int) $node->ID, $node_siblings, true );
			if ( false === $position ) {
				break;
			}
			$node_index = (int) $position;
		}

		return $found;
	}

	/**
	 * Returns the ids of the published pages of a handbook below one parent,
	 * in the order of the navigation or in its reverse.
	 *
	 * @param int    $parent_id Parent page, 0 for the top level.
	 * @param int    $term_id   Handbook.
	 * @param string $order     'ASC' for the order of the navigation, 'DESC' for its reverse.
	 * @param int    $limit     How many ids at most, -1 for all.
	 * @return array<int, int>
	 */
	private static function children( int $parent_id, int $term_id, string $order = 'ASC', int $limit = -1 ): array {
		$order = 'DESC' === $order ? 'DESC' : 'ASC';
		$query = new WP_Query(
			array(
				'post_type'      => Handbook::POST_TYPE,
				'post_status'    => 'publish',
				'post_parent'    => $parent_id,
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'orderby'        => array(
					'menu_order' => $order,
					'title'      => $order,
				),
				'no_found_rows'  => true,
				// include_children is off, as in every handbook query: a page belongs
				// to exactly one handbook (see PageTree::children_map()).
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Pages belong to a handbook by term; there is no other key to scope by.
					array(
						'taxonomy'         => Handbooks::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $term_id,
						'include_children' => false,
					),
				),
			)
		);

		return PostIds::of( $query->posts );
	}
}
