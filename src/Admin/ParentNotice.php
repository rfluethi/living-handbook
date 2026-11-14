<?php
/**
 * A warning in the editor when a page sits below a page fewer people may read.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Admin;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Handbook\Readership;
use LivingHandbook\PostType\Handbook;
use WP_Post;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warns the author when the parent page lies in a stricter handbook.
 *
 * A page's address is built from the slugs of its parent pages. A public page
 * below a page of a restricted handbook therefore carries the slug of that
 * page in its own address: /handbook/merger-plan/opening-hours/. The access
 * rules hide the parent's title everywhere they can (navigation, breadcrumbs,
 * search), but an address is an address. It cannot be filtered without
 * breaking every link to the page, so the place to catch it is the moment the
 * parent is chosen.
 *
 * The check runs on the saved page and travels to the editor as a read-only
 * REST field; EditorNotices shows it as a warning notice after every save.
 *
 * @since 0.83.0
 */
final class ParentNotice {

	/**
	 * Name of the REST field carrying the warning text.
	 */
	public const FIELD = 'living_handbook_parent_notice';

	/**
	 * Registers the warning with the editor notices.
	 *
	 * @return void
	 */
	public function register(): void {
		EditorNotices::add(
			self::FIELD,
			array( Handbook::POST_TYPE ),
			array( __CLASS__, 'message' ),
			static fn(): string => __( 'Warning when the parent page is in a handbook fewer people may read.', 'living-handbook' )
		);
	}

	/**
	 * The warning for a page, or an empty string when there is nothing to say.
	 *
	 * @param int $post_id Page id.
	 * @return string
	 */
	public static function message( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || $post->post_parent <= 0 ) {
			return '';
		}

		$own    = Handbooks::for_post( $post_id );
		$parent = Handbooks::for_post( (int) $post->post_parent );
		// A page in no handbook is not out yet; it gets the warning once it is.
		if ( $own <= 0 || $own === $parent || ! Readership::stricter( Readership::of_handbook( $parent ), Readership::of_handbook( $own ) ) ) {
			return '';
		}

		$term = $parent > 0 ? get_term( $parent, Handbooks::TAXONOMY ) : null;
		$name = $term instanceof WP_Term ? $term->name : __( 'no handbook', 'living-handbook' );

		return sprintf(
			/* translators: 1: title of the parent page, 2: name of its handbook. */
			__( 'The parent page "%1$s" is in "%2$s", which fewer people may read than this page. Its slug is part of this page\'s address, so readers of this page see it. Choose a parent in the same handbook, or none.', 'living-handbook' ),
			get_the_title( $post->post_parent ),
			$name
		);
	}
}
