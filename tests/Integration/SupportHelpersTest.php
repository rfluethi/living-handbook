<?php
/**
 * Integration tests for the small helpers that came with PHPStan level 7.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Support\HttpHeader;
use LivingHandbook\Support\ParsedBlock;
use LivingHandbook\Support\PostIds;
use WP_UnitTestCase;

/**
 * Query results, response headers and parsed blocks in their loose forms.
 */
final class SupportHelpersTest extends WP_UnitTestCase {

	/**
	 * Ids and posts both become ids; a post is not read as 1.
	 *
	 * @return void
	 */
	public function test_post_ids(): void {
		$post = get_post( self::factory()->post->create() );
		$this->assertSame( array( 7, $post->ID ), PostIds::of( array( '7', $post ) ) );
		$this->assertSame( $post->ID, PostIds::first( array( $post ) ) );
		$this->assertSame( 0, PostIds::first( array() ) );
		$this->assertSame( array(), PostIds::of( false ) );
	}

	/**
	 * A header sent twice reads as its first value, not as "Array".
	 *
	 * @return void
	 */
	public function test_http_header(): void {
		$response = array(
			'headers' => array(
				'location'    => 'https://codeload.github.com/a',
				'retry-after' => array( '30', '60' ),
			),
		);
		$this->assertSame( 'https://codeload.github.com/a', HttpHeader::get( $response, 'location' ) );
		$this->assertSame( '30', HttpHeader::get( $response, 'retry-after' ) );
		$this->assertSame( '', HttpHeader::get( $response, 'x-missing' ) );
		$this->assertSame( '', HttpHeader::get( new \WP_Error( 'x' ), 'location' ) );
	}

	/**
	 * A block with keys missing serializes as before, without warnings.
	 *
	 * @return void
	 */
	public function test_parsed_block(): void {
		$markup = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>A</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$blocks = array_map( array( ParsedBlock::class, 'normalise' ), parse_blocks( $markup ) );
		$this->assertSame( $markup, serialize_blocks( $blocks ) );

		$bare = ParsedBlock::normalise( array( 'blockName' => 'core/separator' ) );
		$this->assertSame( '<!-- wp:separator /-->', serialize_blocks( array( $bare ) ) );
	}
}
