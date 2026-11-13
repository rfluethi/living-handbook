<?php
/**
 * Request parameters of 0.82.0 and earlier.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps links with the old parameter names working.
 *
 * Up to 0.82.0 the plugin's parameters started with "lh_", a prefix too short
 * for the plugin directory, and with plain permalinks a page was addressed by
 * the old post type name ("?handbook=start"). Those names are in links people
 * have sent and bookmarked, and in an nginx rule an administrator pasted by
 * hand for the protected files (`?lh_file=`). The plugin itself only reads
 * the current names.
 *
 * So, as the plugin loads, an old parameter is copied to its current name
 * when the current one is not set: every reader downstream sees the current
 * name, whoever wrote the link. On the front end a request that carried old
 * names is then sent on, with a permanent redirect, to the same address with
 * the current ones, so the address bar, bookmarks and search engines move
 * over and the scripts of the page read what the server read.
 *
 * @since 0.83.0
 */
final class LegacyArgs {

	/**
	 * Old parameter to current one, valid on every request.
	 */
	public const ARGS = array(
		'lh_s'        => 'living_handbook_search',
		'lh_type'     => 'living_handbook_filter_type',
		'lh_topic'    => 'living_handbook_filter_topic',
		'lh_role'     => 'living_handbook_filter_role',
		'lh_audience' => 'living_handbook_filter_audience',
		'lh_path'     => 'living_handbook_path_id',
		'lh_file'     => 'living_handbook_file',
		'lh_status'   => 'living_handbook_review_status',
		'lh_source'   => 'living_handbook_source_filter',
	);

	/**
	 * Old query variables of the post types and the handbook taxonomy to the
	 * current ones. Only on the front end: in the admin "handbook" is the name
	 * of a form field of the plugin's own screens.
	 */
	public const QUERY_VARS = array(
		'handbook'     => 'living_handbook_page',
		'lh_training'  => 'living_handbook_path',
		'handbook_set' => 'living_handbook_set',
	);

	/**
	 * Parameters that are not redirected: the file delivery answers before any
	 * template, and a redirect would only add a round trip to every file.
	 */
	private const NOT_REDIRECTED = array( 'lh_file' );

	/**
	 * Copies the old parameters of this request and registers the redirect.
	 *
	 * @return void
	 */
	public function register(): void {
		self::adopt();
		add_action( 'template_redirect', array( $this, 'redirect' ), 0 );
	}

	/**
	 * Copies every old parameter of this request to its current name.
	 *
	 * @return void
	 */
	public static function adopt(): void {
		foreach ( self::map() as $old => $new ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only renames a parameter; whoever reads it checks it as before.
			if ( isset( $_GET[ $old ] ) && ! isset( $_GET[ $new ] ) ) {
				$_GET[ $new ] = $_GET[ $old ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Copied unchanged, slashes and all, as WordPress would have set it; unslashed and sanitised where it is read.
				if ( ! isset( $_REQUEST[ $new ] ) ) {
					$_REQUEST[ $new ] = $_GET[ $old ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- As above.
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}
	}

	/**
	 * Sends a front-end request with old parameter names on to the current ones.
	 *
	 * @return void
	 */
	public function redirect(): void {
		$target = self::current_url();
		if ( null === $target ) {
			return;
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * The address of this request with the current parameter names, or null
	 * when it carries no old one.
	 *
	 * @return string|null
	 */
	public static function current_url(): ?string {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return null;
		}

		$found = array();
		foreach ( self::map() as $old => $new ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read to rename, not to act on.
			if ( isset( $_GET[ $old ] ) && ! in_array( $old, self::NOT_REDIRECTED, true ) ) {
				$found[ $old ] = $new;
			}
		}
		if ( array() === $found ) {
			return null;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only rebuilt into a same-site address, which wp_safe_redirect() checks.
		$url = home_url( $uri );
		$url = remove_query_arg( array_keys( $found ), $url );
		foreach ( $found as $old => $new ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Present: $found holds only keys set above. Encoded for the address; read and sanitised where it is used.
			$url = add_query_arg( $new, rawurlencode_deep( wp_unslash( $_GET[ $old ] ) ), $url );
		}

		return $url;
	}

	/**
	 * The renames that apply to this request.
	 *
	 * @return array<string, string>
	 */
	private static function map(): array {
		if ( is_admin() || wp_doing_ajax() || self::is_rest() ) {
			return self::ARGS;
		}
		return array_merge( self::ARGS, self::QUERY_VARS );
	}

	/**
	 * Whether this is a REST request, decided before WordPress knows it.
	 *
	 * @return bool
	 */
	private static function is_rest(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the presence of the parameter counts.
		if ( isset( $_GET['rest_route'] ) ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared, not output.
		return str_contains( $uri, '/' . rest_get_url_prefix() . '/' );
	}
}
