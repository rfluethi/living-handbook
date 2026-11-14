<?php
/**
 * One header of an HTTP response.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Support;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads one header of a wp_remote_*() response as a string.
 *
 * The core function wp_remote_retrieve_header() returns an array when the
 * response carries the header more than once. Cast to a string, that array would read as
 * "Array", and cast to a number as 1. The first value counts here.
 *
 * @since 0.84.0
 */
final class HttpHeader {

	/**
	 * The header's value, '' when it is missing.
	 *
	 * @param array<string, mixed>|WP_Error $response Response.
	 * @param string                        $name     Header name.
	 * @return string
	 */
	public static function get( $response, string $name ): string {
		$value = wp_remote_retrieve_header( $response, $name );
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}
}
