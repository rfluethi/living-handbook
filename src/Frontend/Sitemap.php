<?php
/**
 * Public handbooks in the XML sitemap of WordPress.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Frontend;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Training\Training;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the pages, learning paths and entry pages of public handbooks in
 * wp-sitemap.xml, when the site switches it on.
 *
 * The handbook types are kept out of the sitemap by default (Handbook,
 * Training), because most handbooks are internal and a sitemap would hand
 * titles and addresses to search engines. A site whose handbook is meant to be
 * found, a user manual or a public knowledge base, had no way to say so. With
 * the switch on, the sitemap lists exactly what a logged-out visitor may read:
 * pages, learning paths and entry pages of handbooks set to "public". Members
 * and restricted handbooks stay out whatever the switch says.
 *
 * Only the core sitemap. SEO plugins that build their own (Yoast, Rank Math)
 * read their own settings; there the handbook types are switched on or off
 * like any other type.
 *
 * @since 0.83.0
 */
final class Sitemap {

	/**
	 * Option that switches the public handbooks into the sitemap: 0 or 1.
	 */
	public const OPTION_ENABLED = 'living_handbook_sitemap';

	/**
	 * Registers the hooks. They do nothing while the switch is off.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Handbook and Training took their types out (priority 10).
		add_filter( 'wp_sitemaps_post_types', array( $this, 'add_post_types' ), 20 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'posts_query_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'add_taxonomy' ), 20 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'terms_query_args' ), 10, 2 );
	}

	/**
	 * Whether the switch is on.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return '1' === (string) get_option( self::OPTION_ENABLED, '0' );
	}

	/**
	 * Keeps the switch a plain 0 or 1.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public static function sanitize_enabled( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Adds the handbook page type, and the learning path type when learning
	 * paths are switched on.
	 *
	 * @param array<string, \WP_Post_Type>|mixed $post_types Sitemap post types.
	 * @return array<string, \WP_Post_Type>|mixed
	 */
	public function add_post_types( $post_types ) {
		if ( ! is_array( $post_types ) || ! self::enabled() || array() === self::public_handbooks() ) {
			return $post_types;
		}
		$types = array( Handbook::POST_TYPE );
		if ( Training::is_enabled() ) {
			$types[] = Training::POST_TYPE;
		}
		foreach ( $types as $type ) {
			$object = get_post_type_object( $type );
			if ( null !== $object ) {
				$post_types[ $type ] = $object;
			}
		}

		return $post_types;
	}

	/**
	 * Narrows the query of a handbook type to the public handbooks.
	 *
	 * @param array<string, mixed>|mixed $args      Query arguments.
	 * @param string                     $post_type Post type of the sitemap page.
	 * @return array<string, mixed>|mixed
	 */
	public function posts_query_args( $args, $post_type = '' ) {
		if ( ! is_array( $args ) || ! in_array( $post_type, array( Handbook::POST_TYPE, Training::POST_TYPE ), true ) ) {
			return $args;
		}
		$public            = self::public_handbooks();
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the sitemap is cached by crawlers and paged by core.
			array(
				'taxonomy'         => Handbooks::TAXONOMY,
				'field'            => 'term_id',
				'terms'            => array() === $public ? array( 0 ) : $public,
				'include_children' => false,
			),
		);

		return $args;
	}

	/**
	 * Adds the handbooks, whose entry pages are their term archives.
	 *
	 * @param array<string, \WP_Taxonomy>|mixed $taxonomies Sitemap taxonomies.
	 * @return array<string, \WP_Taxonomy>|mixed
	 */
	public function add_taxonomy( $taxonomies ) {
		if ( ! is_array( $taxonomies ) || ! self::enabled() || array() === self::public_handbooks() ) {
			return $taxonomies;
		}
		$object = get_taxonomy( Handbooks::TAXONOMY );
		if ( false !== $object ) {
			$taxonomies[ Handbooks::TAXONOMY ] = $object;
		}

		return $taxonomies;
	}

	/**
	 * Narrows the handbooks to the public ones.
	 *
	 * @param array<string, mixed>|mixed $args     Term query arguments.
	 * @param string                     $taxonomy Taxonomy of the sitemap page.
	 * @return array<string, mixed>|mixed
	 */
	public function terms_query_args( $args, $taxonomy = '' ) {
		if ( ! is_array( $args ) || Handbooks::TAXONOMY !== $taxonomy ) {
			return $args;
		}
		$public          = self::public_handbooks();
		$args['include'] = array() === $public ? array( 0 ) : $public;

		return $args;
	}

	/**
	 * Ids of the handbooks set to "public". A handbook without a setting is
	 * "members" (Handbooks::register_term_meta), so it is not one of them.
	 *
	 * @return array<int, int>
	 */
	public static function public_handbooks(): array {
		$ids = get_terms(
			array(
				'taxonomy'   => Handbooks::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a handful of handbooks, read when the sitemap is built.
					array(
						'key'   => Handbooks::META_VISIBILITY,
						'value' => Handbooks::VISIBILITY_PUBLIC,
					),
				),
			)
		);

		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}
}
