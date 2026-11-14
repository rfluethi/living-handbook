<?php
/**
 * A parsed block in the shape serialize_blocks() reads.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brings a parsed block into the shape serialize_blocks() reads.
 *
 * The core parser returns that shape, but its type is loose, and a block that
 * went through a filter or came from another site may lack a key. A missing
 * key would make the serializer warn and drop content, so every key is set,
 * with the value of an empty block where it is missing.
 *
 * @since 0.84.0
 *
 * @phpstan-type Shape array{blockName: string|null, attrs: array<mixed>, innerBlocks: array<int|string, array<mixed>>, innerHTML: string, innerContent: array<int|string, string|null>}
 */
final class ParsedBlock {

	/**
	 * The block with every key set. Inner blocks keep their own shape; the
	 * serializer reads them through the same keys.
	 *
	 * @param array<mixed> $block A parsed block.
	 * @return array<string, mixed>
	 * @phpstan-return Shape
	 */
	public static function normalise( array $block ): array {
		$inner = array();
		foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $key => $child ) {
			if ( is_array( $child ) ) {
				$inner[ $key ] = $child;
			}
		}

		$content = array();
		foreach ( is_array( $block['innerContent'] ?? null ) ? $block['innerContent'] : array() as $key => $chunk ) {
			if ( is_string( $chunk ) || null === $chunk ) {
				$content[ $key ] = $chunk;
			}
		}

		return array(
			'blockName'    => is_string( $block['blockName'] ?? null ) ? $block['blockName'] : null,
			'attrs'        => is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array(),
			'innerBlocks'  => $inner,
			'innerHTML'    => is_string( $block['innerHTML'] ?? null ) ? $block['innerHTML'] : '',
			'innerContent' => $content,
		);
	}
}
