<?php
/**
 * The app's own handbook, offered as a one-click import.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Git\FolderImport;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the handbook the plugin's own documentation lives in.
 *
 * The handbook ships inside the plugin, as Markdown under docs/, and the
 * "App handbook" tab imports it from there. Shipping it means it always matches
 * the installed version and no install ever depends on a repository staying
 * reachable. The Markdown is authored in a public repository and copied into the
 * plugin at build time, so it still has one editing source; it just travels with
 * the release.
 *
 * A fork, or anyone who would rather pull the latest state straight from GitHub,
 * overrides the source through the `living_handbook_app_handbook_url` filter: any
 * non-empty tree URL it returns is imported instead of the bundled folder. The
 * default is empty, meaning "use the bundled copy". Returning nothing from the
 * filter with no bundled folder present hides the tab and the setup hint, so
 * there is never a button that leads nowhere.
 */
final class AppHandbook {

	/**
	 * The bundled folders, all four under docs/ since 0.69.0: the kind of
	 * handbook, then its language. Before that the user handbook lived under
	 * handbuch/ and the technical documentation under docs/ and docs-de/, which
	 * was two roots, a German folder name in an English repository, and the
	 * language once in the path and once in the folder name.
	 */
	private const PATH_DE      = 'docs/user/de';
	private const PATH_EN      = 'docs/user/en';
	private const PATH_DOCS_DE = 'docs/technical/de';
	private const PATH_DOCS_EN = 'docs/technical/en';

	/**
	 * Returns what can be loaded, in the order it is offered.
	 *
	 * Four entries rather than one, because the plugin ships four handbooks and
	 * the import used to pick one of them for you, from the admin language. That
	 * is right often enough to be annoying when it is wrong: a German admin who
	 * wants the English handbook had no way to say so, and the technical
	 * documentation could not be loaded at all.
	 *
	 * A folder that is not in this build is left out rather than offered and then
	 * failing: a build without the docs/ folder simply shows fewer entries.
	 *
	 * @return array<string, array{label: string, dir: string}>
	 */
	public static function entries(): array {
		$all = array(
			'user-de' => array(
				'label' => __( 'User handbook (German)', 'living-handbook' ),
				'dir'   => self::PATH_DE,
			),
			'user-en' => array(
				'label' => __( 'User handbook (English)', 'living-handbook' ),
				'dir'   => self::PATH_EN,
			),
			'docs-de' => array(
				'label' => __( 'Technical documentation (German)', 'living-handbook' ),
				'dir'   => self::PATH_DOCS_DE,
			),
			'docs-en' => array(
				'label' => __( 'Technical documentation (English)', 'living-handbook' ),
				'dir'   => self::PATH_DOCS_EN,
			),
		);

		$out = array();
		foreach ( $all as $key => $entry ) {
			$dir = rtrim( LIVING_HANDBOOK_DIR, '/' ) . '/' . $entry['dir'];
			if ( is_dir( $dir ) ) {
				$entry['dir'] = $dir;
				$out[ $key ]  = $entry;
			}
		}

		return $out;
	}

	/**
	 * Returns the entry preselected in the form: the user handbook in the admin
	 * language, or the first one there is.
	 *
	 * @return string The key, or '' when nothing is bundled.
	 */
	public static function default_key(): string {
		$entries = self::entries();
		if ( array() === $entries ) {
			return '';
		}

		$wanted = ( 0 === strpos( determine_locale(), 'de' ) ) ? 'user-de' : 'user-en';
		if ( isset( $entries[ $wanted ] ) ) {
			return $wanted;
		}

		return (string) array_key_first( $entries );
	}

	/**
	 * Returns whether the app handbook can be offered: the user may import, and
	 * there is either something bundled or a GitHub override to load from.
	 *
	 * @return bool
	 */
	public static function can_load(): bool {
		return MarkdownImportPage::can_import() && ( '' !== self::override_url() || array() !== self::entries() );
	}

	/**
	 * Returns the bundled folder of one entry, or of the default entry.
	 *
	 * @param string $key Entry key; empty for the default.
	 * @return string Absolute path, or ''.
	 */
	public static function local_dir( string $key = '' ): string {
		$entries = self::entries();
		if ( '' === $key ) {
			$key = self::default_key();
		}

		return isset( $entries[ $key ] ) ? $entries[ $key ]['dir'] : '';
	}

	/**
	 * Returns a GitHub tree URL to load from instead of the bundled folder, or ''
	 * to use the bundle. Empty by default: the app handbook ships with the plugin.
	 *
	 * @return string The override URL, or ''.
	 */
	public static function override_url(): string {
		$locale = determine_locale();

		/**
		 * Filters the source the app handbook is loaded from. Return a
		 * github.com/.../tree/<branch>/<path> URL to pull from GitHub instead of
		 * the bundled folder, or '' (the default) to use the bundled copy.
		 *
		 * @since 0.41.0
		 *
		 * @param string $default The default, an empty string (use the bundle).
		 * @param string $locale  The current admin locale.
		 */
		$url = (string) apply_filters( 'living_handbook_app_handbook_url', '', $locale );

		return trim( $url );
	}

	/**
	 * Loads the app handbook into a handbook, published straight away. It is
	 * curated content, so its front-end visibility is governed by the handbook it
	 * lands in, not by a draft status. A GitHub override is imported as a folder;
	 * otherwise the bundled folder is imported from disk.
	 *
	 * @param int    $handbook_id Target handbook term id (0 for none).
	 * @param string $key         Which of the bundled handbooks; empty for the default.
	 * @param bool   $managed     Whether the pages stay tied to the shipped copy: locked in the
	 *                            editor and refreshed by a later load. False loads them as
	 *                            ordinary pages, free to edit, and they age from then on.
	 *                            Ignored for a GitHub source from the
	 *                            living_handbook_app_handbook_url filter: those pages are
	 *                            always tied to their repository.
	 * @return array<string, mixed>|WP_Error The pages on success, a WP_Error on failure.
	 */
	public static function load( int $handbook_id, string $key = '', bool $managed = true ) {
		$sync     = new FolderImport();
		$override = self::override_url();
		if ( '' !== $override && ( '' === $key || self::default_key() === $key ) ) {
			// The override is about the app's own handbook, so it applies to the
			// entry that used to be the only one. In one call: this runs from a
			// button that expects the whole handbook back at once, and the app
			// handbook is small enough for that.
			return $sync->import_folder_complete( $override, $handbook_id, true );
		}

		$dir = self::local_dir( $key );
		if ( '' === $dir ) {
			return new WP_Error( 'living_handbook_import', __( 'That handbook is not available in this build.', 'living-handbook' ), array( 'status' => 404 ) );
		}

		return $sync->import_local_folder( $dir, $handbook_id, true, $managed );
	}
}
