<?php
/**
 * The ordered lesson list of a learning path.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Training;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Frontend\PageTree;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\PostIds;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the lesson list, and answers what a given person sees of it.
 *
 * The stored list is a plain array of post ids in the order the editor put them
 * in. Everything else is derived: which of them still exist, which are
 * published, which belong to the path's handbook, and which this person may
 * read. Nothing about a lesson is copied into the path, so a page renamed or
 * moved tomorrow needs no bookkeeping here.
 */
final class Lessons {

	/**
	 * How many lessons one path holds at most.
	 *
	 * Not a data model limit, a sanity bound: the list is stored as one meta
	 * value and rendered as one page, and a path with a thousand lessons is a
	 * mistake rather than a use case. It is far above any onboarding path and
	 * keeps a broken import from writing an unbounded array.
	 */
	public const MAX = 200;

	/**
	 * How many learning paths the entry page of one handbook lists at most.
	 *
	 * A sanity bound like MAX: a handbook with more paths than this has a
	 * structure problem a longer list would not solve.
	 */
	public const MAX_PATHS = 50;

	/**
	 * Sanitizes a lesson list: positive integers, no duplicates, bounded.
	 *
	 * Deliberately not checking here whether the ids exist or belong to the
	 * handbook. That decision depends on the state of other posts, which can
	 * change after the save, so it is made when the list is read instead. What
	 * this guarantees is the shape.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, int>
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array();
		foreach ( $value as $id ) {
			$id = absint( $id );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX ) {
				break;
			}
		}

		return $ids;
	}

	/**
	 * Returns the stored lesson list of a path, in order and unfiltered.
	 *
	 * @param int $training_id Learning path id.
	 * @return array<int, int>
	 */
	public static function stored( int $training_id ): array {
		if ( $training_id <= 0 ) {
			return array();
		}

		return self::sanitize( get_post_meta( $training_id, Training::META_LESSONS, true ) );
	}

	/**
	 * Stores a lesson list.
	 *
	 * @param int               $training_id Learning path id.
	 * @param array<int, mixed> $ids        Lesson ids in order.
	 * @return void
	 */
	public static function store( int $training_id, array $ids ): void {
		if ( $training_id <= 0 ) {
			return;
		}
		$clean = self::sanitize( $ids );
		if ( array() === $clean ) {
			delete_post_meta( $training_id, Training::META_LESSONS );

			return;
		}

		update_post_meta( $training_id, Training::META_LESSONS, $clean );
	}

	/**
	 * Sanitizes the section headings of a path: lesson id => heading.
	 *
	 * @since 0.83.0
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>
	 */
	public static function sanitize_sections( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $lesson => $heading ) {
			$lesson  = absint( $lesson );
			$heading = is_scalar( $heading ) ? trim( sanitize_text_field( (string) $heading ) ) : '';
			if ( $lesson > 0 && '' !== $heading ) {
				$out[ $lesson ] = mb_substr( $heading, 0, 200 );
			}
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The section headings of a path, for the lessons it still lists.
	 *
	 * A heading belongs to the lesson it stands before, not to a position, so
	 * it moves with the lesson when the order changes. When that lesson is one
	 * this reader does not see, the heading moves on to the next lesson they
	 * do see (PathView::render_lessons()).
	 *
	 * @since 0.83.0
	 *
	 * @param int $training_id Learning path id.
	 * @return array<int, string> Lesson id => heading.
	 */
	public static function sections( int $training_id ): array {
		if ( $training_id <= 0 ) {
			return array();
		}

		return array_intersect_key(
			self::sanitize_sections( get_post_meta( $training_id, Training::META_SECTIONS, true ) ),
			array_flip( self::stored( $training_id ) )
		);
	}

	/**
	 * Stores the section headings of a path.
	 *
	 * @since 0.83.0
	 *
	 * @param int                 $training_id Learning path id.
	 * @param array<mixed, mixed> $sections    Lesson id => heading.
	 * @return void
	 */
	public static function store_sections( int $training_id, array $sections ): void {
		if ( $training_id <= 0 ) {
			return;
		}
		$clean = array_intersect_key( self::sanitize_sections( $sections ), array_flip( self::stored( $training_id ) ) );
		if ( array() === $clean ) {
			delete_post_meta( $training_id, Training::META_SECTIONS );

			return;
		}

		update_post_meta( $training_id, Training::META_SECTIONS, $clean );
	}

	/**
	 * Returns the lessons of a path that this person actually sees, in order.
	 *
	 * Four things drop a lesson out: it no longer exists, it is not published,
	 * it belongs to a different handbook than the path, or this person may not
	 * read it. The last one is the reason the whole list is resolved per person
	 * rather than cached once: a path that quietly listed the title of an
	 * internal page would give away that the page exists, and a counter that
	 * included it would tell everyone how many they are missing.
	 *
	 * The consequence is deliberate and worth saying out loud: the same path can
	 * be six lessons long for one person and eight for another.
	 *
	 * @param int $training_id Learning path id.
	 * @param int $user_id     User id (0 for a guest).
	 * @return array<int, WP_Post>
	 */
	public static function visible( int $training_id, int $user_id ): array {
		$ids = self::visible_ids_for( array( $training_id ), $user_id )[ $training_id ] ?? array();
		if ( array() === $ids ) {
			return array();
		}

		// The callers show the lessons, so they get them whole, read in one
		// query. Of their terms nothing is read: a lesson is shown by its title
		// and its address, and the access decision is already made.
		_prime_post_caches( $ids, false, false );
		$lessons = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				$lessons[] = $post;
			}
		}

		// The address of a page below another is built from its parents.
		// Lessons come from all over the handbook, so without this each one
		// loaded its parents one by one: a path of twenty lessons took 31
		// queries to show its list.
		PageTree::prime_ancestors( $lessons );

		return $lessons;
	}

	/**
	 * Returns the ids of the lessons several paths have for this person, each
	 * list in the path's own order.
	 *
	 * What visible() answers for one path, for a list of them at the cost of
	 * one: the lesson lists of all paths are read in one query, and the lessons
	 * of all paths of a handbook are found and decided together, then shared
	 * out path by path. The entry page lists every path of a handbook with its
	 * lesson count, and up to 0.75.1 asked visible() path by path, two queries
	 * and more each, loading every lesson whole to count it.
	 *
	 * The rule is the one visible() always applied, per lesson and per path: a
	 * lesson is in a path's list only when the path names it, it is published,
	 * it is in the path's handbook, and this person may read it. The ids come
	 * from WP_Query, so the access layer on the query applies; the decision per
	 * page is AccessController::readable_posts(), can_view_post() with its
	 * filter, on the few columns PageTree reads, so counting a lesson does not
	 * load its text.
	 *
	 * The query and readable_posts() decide for the current user, so $user_id
	 * has to be the current user; the explicit check per lesson only repeats
	 * the decision for that id.
	 *
	 * @param array<int, int> $training_ids Learning path ids.
	 * @param int             $user_id      User id (0 for a guest), for the explicit check per lesson.
	 * @return array<int, array<int, int>> Lesson ids per path id.
	 */
	public static function visible_ids_for( array $training_ids, int $user_id ): array {
		$training_ids = array_values( array_unique( array_filter( array_map( 'intval', $training_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $training_ids ) {
			return array();
		}

		// The lesson list is a meta value; read those of all paths at once.
		update_meta_cache( 'post', $training_ids );

		$out      = array();
		$wanted   = array();
		$handbook = array();
		foreach ( $training_ids as $training_id ) {
			$out[ $training_id ] = array();

			$ids = self::stored( $training_id );
			if ( array() === $ids ) {
				continue;
			}
			$term = Handbooks::for_post( $training_id );
			if ( $term <= 0 ) {
				continue;
			}
			$handbook[ $training_id ] = $term;
			$wanted[ $term ]          = array_merge( $wanted[ $term ] ?? array(), $ids );
		}

		// One query per handbook, which is one query: the paths shown together
		// are the paths of one handbook. A lesson outside that handbook is not
		// found, and so not listed, as before.
		$readable = array();
		foreach ( $wanted as $term => $ids ) {
			$ids   = array_values( array_unique( $ids ) );
			$query = new WP_Query(
				array(
					'post_type'           => Handbook::POST_TYPE,
					'post_status'         => 'publish',
					'post__in'            => $ids,
					'posts_per_page'      => count( $ids ),
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A lesson outside the path's handbook is not a lesson; the ids are already narrowed by post__in.
						array(
							'taxonomy'         => Handbooks::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => $term,
							'include_children' => false,
						),
					),
				)
			);
			$found = AccessController::readable_posts( PageTree::partial_posts( PostIds::of( $query->posts ) ) );
			foreach ( $found as $post ) {
				if ( $post instanceof WP_Post ) {
					$readable[ $term ][ (int) $post->ID ] = $post;
				}
			}
		}

		foreach ( $handbook as $training_id => $term ) {
			foreach ( self::stored( $training_id ) as $id ) {
				$post = $readable[ $term ][ $id ] ?? null;
				// The explicit check visible() always made, for the user asked
				// about, on the partial post, which does not load it again.
				if ( $post instanceof WP_Post && AccessController::can_view_post( $post, $user_id ) ) {
					$out[ $training_id ][] = $id;
				}
			}
		}

		return $out;
	}

	/**
	 * Returns where a page sits in a path for this person, counted from 1.
	 *
	 * @param int $training_id Learning path id.
	 * @param int $post_id     Handbook page id.
	 * @param int $user_id     User id (0 for a guest).
	 * @return int Position from 1, or 0 when the page is not in the path.
	 */
	public static function position( int $training_id, int $post_id, int $user_id ): int {
		return self::position_in( self::visible( $training_id, $user_id ), $post_id );
	}

	/**
	 * Returns where a page sits in a list of lessons already resolved, counted
	 * from 1, or 0 when it is not in the list.
	 *
	 * @param array<int, WP_Post> $lessons Lessons in order, as visible() returns them.
	 * @param int                 $post_id Handbook page id.
	 * @return int
	 */
	public static function position_in( array $lessons, int $post_id ): int {
		foreach ( array_values( $lessons ) as $index => $lesson ) {
			if ( $lesson->ID === $post_id ) {
				return $index + 1;
			}
		}

		return 0;
	}

	/**
	 * Returns the learning paths of one handbook that this person may read.
	 *
	 * @param int $handbook_term_id Handbook term id.
	 * @param int $user_id          User id (0 for a guest).
	 * @return array<int, WP_Post>
	 */
	public static function paths_of_handbook( int $handbook_term_id, int $user_id ): array {
		if ( $handbook_term_id <= 0 || ! Training::is_enabled() ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => Training::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => self::MAX_PATHS,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The paths of one handbook are what the entry page lists.
					array(
						'taxonomy'         => Handbooks::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $handbook_term_id,
						'include_children' => false,
					),
				),
			)
		);

		$paths = array();
		foreach ( $query->posts as $post ) {
			if ( $post instanceof WP_Post && AccessController::can_view_post( $post->ID, $user_id ) ) {
				$paths[] = $post;
			}
		}

		return $paths;
	}
}
