<?php
/**
 * Integration tests for public handbooks in the XML sitemap.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Frontend\Sitemap;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_UnitTestCase;

/**
 * The switch lists exactly what a guest may read.
 */
final class SitemapTest extends WP_UnitTestCase {

	/**
	 * Removes the switch.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( Sitemap::OPTION_ENABLED );
		parent::tear_down();
	}

	/**
	 * A handbook with a visibility and one published page.
	 *
	 * @param string $visibility Visibility.
	 * @return array{0: int, 1: int} Term id and page id.
	 */
	private function handbook_with_page( string $visibility ): array {
		$term = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $term, Handbooks::META_VISIBILITY, $visibility );
		$page = (int) self::factory()->post->create( array( 'post_type' => Handbook::POST_TYPE ) );
		wp_set_object_terms( $page, array( $term ), Handbooks::TAXONOMY );

		return array( $term, $page );
	}

	/**
	 * The page addresses the sitemap provider lists for the handbook type.
	 *
	 * @return array<int, string>
	 */
	private function listed_pages(): array {
		$provider = wp_sitemaps_get_server()->registry->get_provider( 'posts' );
		$types    = $provider->get_object_subtypes();
		if ( ! isset( $types[ Handbook::POST_TYPE ] ) ) {
			return array();
		}

		return array_column( $provider->get_url_list( 1, Handbook::POST_TYPE ), 'loc' );
	}

	/**
	 * Off: no handbook type in the sitemap.
	 *
	 * @return void
	 */
	public function test_off_by_default(): void {
		$this->handbook_with_page( Handbooks::VISIBILITY_PUBLIC );

		$this->assertSame( array(), $this->listed_pages() );
		$this->assertArrayNotHasKey( Handbooks::TAXONOMY, wp_sitemaps_get_server()->registry->get_provider( 'taxonomies' )->get_object_subtypes() );
	}

	/**
	 * On: pages and the entry page of the public handbook, nothing else.
	 *
	 * @return void
	 */
	public function test_on_lists_only_public_handbooks(): void {
		list( $public, $public_page ) = $this->handbook_with_page( Handbooks::VISIBILITY_PUBLIC );
		list( $members, $members_page ) = $this->handbook_with_page( Handbooks::VISIBILITY_MEMBERS );
		list( $restricted, $restricted_page ) = $this->handbook_with_page( Handbooks::VISIBILITY_RESTRICTED );
		update_option( Sitemap::OPTION_ENABLED, 1 );

		$this->assertSame( array( get_permalink( $public_page ) ), $this->listed_pages() );

		$terms = array_column( wp_sitemaps_get_server()->registry->get_provider( 'taxonomies' )->get_url_list( 1, Handbooks::TAXONOMY ), 'loc' );
		$this->assertSame( array( get_term_link( $public, Handbooks::TAXONOMY ) ), $terms );
		unset( $members, $members_page, $restricted, $restricted_page );
	}

	/**
	 * On, but no public handbook: the type stays out rather than an empty list.
	 *
	 * @return void
	 */
	public function test_on_without_public_handbook_adds_nothing(): void {
		$this->handbook_with_page( Handbooks::VISIBILITY_MEMBERS );
		update_option( Sitemap::OPTION_ENABLED, 1 );

		$this->assertSame( array(), $this->listed_pages() );
	}
}
