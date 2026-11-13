<?php
/**
 * A warning in the editor when a page sits below a page fewer people may read.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Admin;

use LivingHandbook\Handbook\Handbooks;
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
 * REST field; a small script shows it as a warning notice after every save.
 *
 * @since 0.83.0
 */
final class ParentNotice {

	/**
	 * Name of the REST field carrying the warning text.
	 */
	public const FIELD = 'living_handbook_parent_notice';

	/**
	 * Script handle of the editor part.
	 */
	public const HANDLE = 'living-handbook-parent-notice';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_field' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Registers the read-only field, in the edit context only.
	 *
	 * @return void
	 */
	public function register_field(): void {
		register_rest_field(
			Handbook::POST_TYPE,
			self::FIELD,
			array(
				'get_callback' => array( $this, 'field_value' ),
				'schema'       => array(
					'description' => __( 'Warning when the parent page is in a handbook fewer people may read.', 'living-handbook' ),
					'type'        => 'string',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * The field value for one page.
	 *
	 * @param array<string, mixed> $data The prepared response.
	 * @return string
	 */
	public function field_value( array $data ): string {
		$post_id = isset( $data['id'] ) ? (int) $data['id'] : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return '';
		}

		return self::message( $post_id );
	}

	/**
	 * Loads the editor part on handbook pages.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || Handbook::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			LIVING_HANDBOOK_URL . 'assets/js/parent-notice.js',
			array( 'wp-data', 'wp-editor', 'wp-notices' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_add_inline_script( self::HANDLE, 'window.livingHandbookParentNotice = ' . wp_json_encode( array( 'field' => self::FIELD ) ) . ';', 'before' );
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
		if ( $own <= 0 || $own === $parent || ! self::stricter( $parent, $own ) ) {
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

	/**
	 * Whether handbook $a admits fewer readers than handbook $b.
	 *
	 * Public admits everyone, members everyone signed in, restricted a list.
	 * Two restricted handbooks have lists that need not overlap, so either
	 * counts as stricter than the other. No handbook is work in progress,
	 * read only by those who edit (AccessController::reads_unassigned()).
	 *
	 * @param int $a Term id, 0 for none.
	 * @param int $b Term id, 0 for none.
	 * @return bool
	 */
	private static function stricter( int $a, int $b ): bool {
		$rank_a = self::rank( $a );
		$rank_b = self::rank( $b );

		return $rank_a > $rank_b || ( 2 === $rank_a && 2 === $rank_b );
	}

	/**
	 * The breadth of a handbook's readership: 0 public, 1 members, 2 fewer.
	 *
	 * @param int $term_id Term id, 0 for none.
	 * @return int
	 */
	private static function rank( int $term_id ): int {
		if ( $term_id <= 0 ) {
			return 2;
		}
		$visibility = (string) get_term_meta( $term_id, Handbooks::META_VISIBILITY, true );
		if ( Handbooks::VISIBILITY_PUBLIC === $visibility ) {
			return 0;
		}
		if ( Handbooks::VISIBILITY_RESTRICTED === $visibility ) {
			return 2;
		}

		return 1;
	}
}
