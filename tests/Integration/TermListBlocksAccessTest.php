<?php
/**
 * Core blocks that list terms do not name the handbooks a reader may not view.
 *
 * Categories, Tag Cloud and Terms Query print the terms of a taxonomy the site
 * picks. Pointed at the handbooks they listed every one of them, with name,
 * address and number of pages, also for a guest and also the restricted ones
 * (0.82.0 and earlier). The plugin's own overview and menu never did.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_UnitTestCase;

/**
 * The handbooks in the term lists of core blocks.
 */
final class TermListBlocksAccessTest extends WP_UnitTestCase {

	/**
	 * The public handbook.
	 *
	 * @var int
	 */
	private int $open = 0;

	/**
	 * The restricted handbook.
	 *
	 * @var int
	 */
	private int $closed = 0;

	/**
	 * Two handbooks with a page each, so neither is empty.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->open   = $this->handbook( 'Manual', Handbooks::VISIBILITY_PUBLIC );
		$this->closed = $this->handbook( 'Board minutes', Handbooks::VISIBILITY_RESTRICTED );
		wp_set_current_user( 0 );
	}

	/**
	 * A handbook with one published page.
	 *
	 * @param string $name       Name.
	 * @param string $visibility One of the VISIBILITY_* constants.
	 * @return int Term id.
	 */
	private function handbook( string $name, string $visibility ): int {
		$term = (int) self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => $name,
			)
		);
		update_term_meta( $term, Handbooks::META_VISIBILITY, $visibility );

		$page = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $page, array( $term ), Handbooks::TAXONOMY );

		return $term;
	}

	/**
	 * The blocks under test, as block markup.
	 *
	 * @return array<string, string> Markup by block name.
	 */
	private function blocks(): array {
		$blocks = array(
			'core/categories' => '<!-- wp:categories {"taxonomy":"' . Handbooks::TAXONOMY . '","showEmpty":true,"showPostCounts":true} /-->',
			'core/tag-cloud'  => '<!-- wp:tag-cloud {"taxonomy":"' . Handbooks::TAXONOMY . '","showTagCounts":true} /-->',
		);
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'core/term-template' ) ) {
			$blocks['core/terms-query'] = '<!-- wp:terms-query {"termQuery":{"perPage":20,"taxonomy":"' . Handbooks::TAXONOMY . '","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}} -->'
				. '<div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div>'
				. '<!-- /wp:terms-query -->';
		}

		return $blocks;
	}

	/**
	 * A guest sees the public handbook in each block and not the restricted one.
	 *
	 * @return void
	 */
	public function test_a_guest_does_not_see_a_restricted_handbook(): void {
		foreach ( $this->blocks() as $name => $markup ) {
			$html = do_blocks( $markup );

			$this->assertStringContainsString( 'Manual', $html, $name . ' lists the public handbook.' );
			$this->assertStringNotContainsString( 'Board minutes', $html, $name . ' does not name the restricted handbook.' );
		}
	}

	/**
	 * A block that names its terms cannot ask for the restricted one either.
	 *
	 * @return void
	 */
	public function test_an_explicit_include_does_not_reach_it(): void {
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'core/term-template' ) ) {
			$this->markTestSkipped( 'The Terms Query block needs WordPress 6.9.' );
		}

		$markup = '<!-- wp:terms-query {"termQuery":{"perPage":20,"taxonomy":"' . Handbooks::TAXONOMY . '","order":"asc","orderBy":"name","include":[' . $this->closed . '],"hideEmpty":false,"showNested":false,"inherit":false}} -->'
			. '<div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div>'
			. '<!-- /wp:terms-query -->';

		$this->assertStringNotContainsString( 'Board minutes', do_blocks( $markup ) );
	}

	/**
	 * An administrator reads every handbook and gets the whole list.
	 *
	 * @return void
	 */
	public function test_an_administrator_sees_both(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		foreach ( $this->blocks() as $name => $markup ) {
			$this->assertStringContainsString( 'Board minutes', do_blocks( $markup ), $name );
		}
	}

	/**
	 * The rule ends with the block. A lookup made afterwards, as the import and
	 * the scheduled sync make them as a guest, still finds every handbook, and
	 * so does one made while an ordinary block renders.
	 *
	 * @return void
	 */
	public function test_the_rule_ends_with_the_block(): void {
		foreach ( $this->blocks() as $markup ) {
			do_blocks( $markup );
		}
		do_blocks( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );

		$names = wp_list_pluck(
			get_terms(
				array(
					'taxonomy'   => Handbooks::TAXONOMY,
					'hide_empty' => false,
				)
			),
			'name'
		);

		$this->assertContains( 'Board minutes', $names );
		$this->assertInstanceOf( \WP_Term::class, get_term_by( 'name', 'Board minutes', Handbooks::TAXONOMY ) );
	}
}
