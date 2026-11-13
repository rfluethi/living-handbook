<?php
/**
 * The handbook in the breadcrumb trail of a handbook page.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Frontend;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Onboarding;
use LivingHandbook\Training\Training;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts the overview and the handbook into the trail of the core Breadcrumbs
 * block.
 *
 * The block (WordPress 7.0) builds the trail of a hierarchical post type from
 * its parent pages alone: "Home / Installation / Server". Which handbook the
 * page is in, the one thing a reader who came from a search needs to know,
 * was missing, and the handbook entry page could not be reached from the
 * trail. With "prefers taxonomy" the block shows the handbook instead, but
 * then the parent pages are gone. This adds the handbook (with the handbooks
 * above it) and the overview page between "Home" and the parent pages:
 * "Home / Handbooks / Operations / Installation / Server".
 *
 * Runs at priority 5, before AccessController::guard_breadcrumbs() (10), so a
 * handbook the reader may not see is taken out again like any other item.
 *
 * @since 0.83.0
 */
final class Breadcrumbs {

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'block_core_breadcrumbs_items', array( $this, 'add_handbook' ), 5 );
	}

	/**
	 * Inserts the overview and the handbook trail after the home item.
	 *
	 * @param array<int, array<string, mixed>>|mixed $items The trail as the block built it.
	 * @return array<int, array<string, mixed>>|mixed
	 */
	public function add_handbook( $items ) {
		if ( ! is_array( $items ) || ! is_singular( array( Handbook::POST_TYPE, Training::POST_TYPE ) ) ) {
			return $items;
		}

		$extra = array();
		$known = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['url'] ) && is_string( $item['url'] ) ) {
				$known[ untrailingslashit( $item['url'] ) ] = true;
			}
		}

		$overview = (int) get_option( Onboarding::OPTION_OVERVIEW_PAGE, 0 );
		if ( $overview > 0 && 'publish' === get_post_status( $overview ) ) {
			$link = get_permalink( $overview );
			if ( is_string( $link ) && ! isset( $known[ untrailingslashit( $link ) ] ) ) {
				$extra[] = array(
					'label' => get_the_title( $overview ),
					'url'   => $link,
				);
			}
		}

		$term_id = Handbooks::for_post( (int) get_queried_object_id() );
		if ( $term_id > 0 ) {
			$chain = array_reverse( array_map( 'intval', get_ancestors( $term_id, Handbooks::TAXONOMY, 'taxonomy' ) ) );
			foreach ( array_merge( $chain, array( $term_id ) ) as $id ) {
				$term = get_term( $id, Handbooks::TAXONOMY );
				$link = $term instanceof WP_Term ? get_term_link( $term ) : '';
				if ( ! $term instanceof WP_Term || ! is_string( $link ) || isset( $known[ untrailingslashit( $link ) ] ) ) {
					continue;
				}
				$extra[] = array(
					'label' => $term->name,
					'url'   => $link,
				);
			}
		}

		if ( array() === $extra ) {
			return $items;
		}

		// After "Home" when the block shows it, otherwise at the start.
		$first = $items[0] ?? null;
		$at    = is_array( $first ) && isset( $first['url'] ) && is_string( $first['url'] )
			&& untrailingslashit( $first['url'] ) === untrailingslashit( home_url( '/' ) ) ? 1 : 0;
		array_splice( $items, $at, 0, $extra );

		return $items;
	}

	/**
	 * Whether the core Breadcrumbs block is there to be placed in a template.
	 * It came with WordPress 7.0; the plugin supports 6.8.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return \WP_Block_Type_Registry::get_instance()->is_registered( 'core/breadcrumbs' );
	}
}
