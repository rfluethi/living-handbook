<?php
/**
 * How many people may read a page, in three steps.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Handbook;

use LivingHandbook\Access\AccessController;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The breadth of a readership: 0 everyone, 1 everyone signed in, 2 fewer.
 *
 * Two warnings compare readerships: the parent page in a stricter handbook
 * (Admin\ParentNotice) and the protected file on a page more people may read
 * (Files\ProtectedFileUse). Both ask the same question, so they share the
 * answer.
 *
 * @since 0.84.0
 */
final class Readership {

	/**
	 * Everyone, signed in or not.
	 */
	public const EVERYONE = 0;

	/**
	 * Everyone signed in (members of the site in a network).
	 */
	public const MEMBERS = 1;

	/**
	 * Fewer: a list of roles or people, or only those who edit.
	 */
	public const FEWER = 2;

	/**
	 * The readership of a handbook. No handbook is work in progress, read only
	 * by those who edit (AccessController::reads_unassigned()).
	 *
	 * @param int $term_id Term id, 0 for none.
	 * @return int
	 */
	public static function of_handbook( int $term_id ): int {
		if ( $term_id <= 0 ) {
			return self::FEWER;
		}
		$visibility = (string) get_term_meta( $term_id, Handbooks::META_VISIBILITY, true );
		if ( Handbooks::VISIBILITY_PUBLIC === $visibility ) {
			return self::EVERYONE;
		}
		if ( Handbooks::VISIBILITY_RESTRICTED === $visibility ) {
			return self::FEWER;
		}

		return self::MEMBERS;
	}

	/**
	 * The readership of any post: a handbook page or learning path by its
	 * handbook, anything else by what it is meant for. A draft counts as what
	 * it will be once published, and a password admits anyone who has it, so
	 * only a private post has fewer readers.
	 *
	 * @param int $post_id Post id.
	 * @return int
	 */
	public static function of_post( int $post_id ): int {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return self::FEWER;
		}
		if ( in_array( $post->post_type, AccessController::guarded_post_types(), true ) ) {
			return self::of_handbook( Handbooks::for_post( $post_id ) );
		}

		return 'private' === $post->post_status ? self::FEWER : self::EVERYONE;
	}

	/**
	 * Whether readership $a admits fewer readers than readership $b. Two
	 * "fewer" readerships are lists that need not overlap, so either counts as
	 * stricter than the other, unless they belong to the same handbook (the
	 * caller decides that and does not ask).
	 *
	 * @param int $a Readership.
	 * @param int $b Readership.
	 * @return bool
	 */
	public static function stricter( int $a, int $b ): bool {
		return $a > $b || ( self::FEWER === $a && self::FEWER === $b );
	}
}
