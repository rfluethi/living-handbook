<?php
/**
 * Path arithmetic of a folder import.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which Markdown files of a folder belong in an import, in which
 * order, and where each one goes in the page tree.
 *
 * Pure functions on paths and lists: no request, no database. That is why the
 * plan can be tested without WordPress (GitFolderPlanTest). Split out of
 * GitSync in 0.83.0, unchanged in behaviour.
 *
 * @since 0.83.0
 */
final class FolderPlan {

	/**
	 * Works out which page each repository path becomes, and what hangs under what.
	 *
	 * Separated from the import because this is the part that is easy to get
	 * wrong and impossible to check by looking at it: it decides whether a folder
	 * gets its own page or an invented one, which file is consumed as that page,
	 * and which folder every remaining file belongs to. It touches nothing and
	 * fetches nothing, so a test can hand it a tree and read the answer.
	 *
	 * @param array<int, string> $files Markdown paths, shallow first.
	 * @param string             $base  The folder the import points at.
	 * @return array{folders: array<int, array{path: string, index: string}>, files: array<int, array{path: string, folder: string}>}
	 */
	public static function plan_folder_import( array $files, string $base ): array {
		$base     = rtrim( $base, '/' );
		$folders  = array();
		$consumed = array();

		foreach ( self::folders_of( $files, $base ) as $folder ) {
			$index = self::index_file_of( $files, $folder );
			if ( '' !== $index ) {
				$consumed[ $index ] = true;
			}
			$folders[] = array(
				'path'  => $folder,
				'index' => $index,
			);
		}

		$rest = array();
		foreach ( $files as $file ) {
			// Only index files that actually became a folder's page are dropped
			// here. The README of the folder the import points at has no folder
			// page above it, so it stays an ordinary top-level page instead of
			// vanishing.
			if ( isset( $consumed[ $file ] ) ) {
				continue;
			}
			$rest[] = array(
				'path'   => $file,
				'folder' => self::dirname_of( $file ),
			);
		}

		return array(
			'folders' => $folders,
			'files'   => $rest,
		);
	}

	/**
	 * Returns the Markdown files under a base path, shallow first and alphabetical.
	 *
	 * @param array<int, array<string, mixed>> $entries Tree entries from the API.
	 * @param string                           $base    Base path.
	 * @return array<int, string> Repository paths.
	 */
	public static function markdown_under( array $entries, string $base ): array {
		$base   = rtrim( $base, '/' );
		$prefix = '' === $base ? '' : $base . '/';
		$files  = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || 'blob' !== ( isset( $entry['type'] ) ? $entry['type'] : '' ) ) {
				continue;
			}
			$path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
			if ( '' === $path || 'md' !== strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
				continue;
			}
			if ( '' !== $prefix && 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$files[] = $path;
		}

		return self::shallow_first( $files );
	}

	/**
	 * Sorts repository paths shallow first, then alphabetically, so a folder's
	 * page always exists before the pages that hang under it.
	 *
	 * @param array<int, string> $paths Paths relative to the import base.
	 * @return array<int, string>
	 */
	private static function shallow_first( array $paths ): array {
		usort(
			$paths,
			static function ( string $a, string $b ): int {
				$depth = substr_count( $a, '/' ) <=> substr_count( $b, '/' );
				return 0 !== $depth ? $depth : strcmp( $a, $b );
			}
		);

		return $paths;
	}

	/**
	 * Every folder that holds at least one of the files, shallow first, base
	 * folder excluded (its page is the handbook, not a page).
	 *
	 * @param array<int, string> $files Repository paths.
	 * @param string             $base  Base path.
	 * @return array<int, string>
	 */
	private static function folders_of( array $files, string $base ): array {
		$folders = array();
		foreach ( $files as $file ) {
			$folder = self::dirname_of( $file );
			while ( '' !== $folder && $folder !== $base && ! isset( $folders[ $folder ] ) ) {
				$folders[ $folder ] = substr_count( $folder, '/' );
				$folder             = self::dirname_of( $folder );
			}
		}
		asort( $folders );
		return array_keys( $folders );
	}

	/**
	 * The folder's own file, if it has one: index.md wins over README.md.
	 *
	 * @param array<int, string> $files  Repository paths.
	 * @param string             $folder Folder path.
	 * @return string Path, or '' when the folder has neither.
	 */
	private static function index_file_of( array $files, string $folder ): string {
		$found = '';
		foreach ( $files as $file ) {
			if ( self::dirname_of( $file ) !== $folder || ! self::is_index_file( $file ) ) {
				continue;
			}
			if ( 'index.md' === strtolower( basename( $file ) ) ) {
				return $file;
			}
			$found = $file;
		}
		return $found;
	}

	/**
	 * Whether a file is a folder's own page.
	 *
	 * @param string $file Repository path.
	 * @return bool
	 */
	private static function is_index_file( string $file ): bool {
		return in_array( strtolower( basename( $file ) ), array( 'index.md', 'readme.md' ), true );
	}

	/**
	 * The folder part of a repository path.
	 *
	 * @param string $path Repository path.
	 * @return string
	 */
	public static function dirname_of( string $path ): string {
		$cut = strrpos( $path, '/' );
		return false === $cut ? '' : substr( $path, 0, $cut );
	}

	/**
	 * The raw URL of a file in the imported repository.
	 *
	 * @param array{owner:string, repo:string, branch:string, path:string} $parsed Parsed tree URL.
	 * @param string                                                       $file   Repository path.
	 * @return string
	 */
	public static function raw_url( array $parsed, string $file ): string {
		$segments = array_map( 'rawurlencode', explode( '/', $file ) );
		return 'https://raw.githubusercontent.com/' . rawurlencode( $parsed['owner'] ) . '/'
			. rawurlencode( $parsed['repo'] ) . '/' . rawurlencode( $parsed['branch'] ) . '/'
			. implode( '/', $segments );
	}

	/**
	 * The Markdown files under a local folder, as paths relative to it, shallow
	 * first and alphabetical, so it matches the order the GitHub tree walk uses.
	 *
	 * @param string $dir Absolute folder path.
	 * @return array<int, string> Relative paths.
	 */
	public static function local_markdown_paths( string $dir ): array {
		$files    = array();
		$prefix   = rtrim( $dir, '/' ) . '/';
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( ! $file instanceof \SplFileInfo || ! $file->isFile() || 'md' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$path = $file->getPathname();
			if ( 0 === strpos( $path, $prefix ) ) {
				$files[] = substr( $path, strlen( $prefix ) );
			}
		}

		return self::shallow_first( $files );
	}

	/**
	 * Returns every way a tree URL can be read, shortest branch first.
	 *
	 * The segments are decoded: a folder with a space or an umlaut arrives as
	 * "Benutzer%20Handbuch" when the URL is copied from the address bar, and
	 * the tree lists the plain name. Up to 0.75.0 the encoded form was compared
	 * and the folder was reported as empty. A branch written as "feature%2Fx"
	 * decodes to "feature/x" the same way.
	 *
	 * Public and static so the parsing can be tested on its own.
	 *
	 * @param string $url Tree URL.
	 * @return array<int, array{owner:string, repo:string, branch:string, path:string}>
	 */
	public static function tree_url_candidates( string $url ): array {
		$url = (string) preg_replace( '/[?#].*$/', '', trim( $url ) );
		if ( 1 !== preg_match( '#^https?://github\.com/([^/]+)/([^/]+)/tree/(.+?)/?$#', $url, $matches ) ) {
			return array();
		}
		$segments = array_map( 'rawurldecode', explode( '/', $matches[3] ) );
		if ( count( $segments ) < 2 || in_array( '', $segments, true ) || in_array( '..', $segments, true ) ) {
			return array();
		}

		$out = array();
		// At least one segment stays for the folder; importing a whole branch
		// root is not what a tree URL to a folder asks for. Eight is far more
		// slashes than any real branch name carries, and keeps a long folder
		// path from turning into as many API requests.
		$last = min( count( $segments ) - 1, 8 );
		for ( $i = 1; $i <= $last; $i++ ) {
			$out[] = array(
				'owner'  => rawurldecode( $matches[1] ),
				'repo'   => rawurldecode( $matches[2] ),
				'branch' => implode( '/', array_slice( $segments, 0, $i ) ),
				'path'   => implode( '/', array_slice( $segments, $i ) ),
			);
		}
		return $out;
	}

	/**
	 * Resolve a relative reference against a base URL, the way a browser resolves
	 * a link on a page: the reference is applied to the base's folder, and "." and
	 * ".." segments are collapsed. Returns '' if the base cannot be parsed.
	 *
	 * @param string $base_url The absolute URL the reference sits on.
	 * @param string $relative The relative reference (e.g. "../assets/x.svg").
	 * @return string The resolved absolute URL, or ''.
	 */
	public static function resolve_relative_url( string $base_url, string $relative ): string {
		$parts = wp_parse_url( $base_url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return '';
		}
		$relative = (string) preg_replace( '/[?#].*$/', '', $relative );
		$dir      = self::dirname_of( (string) $parts['path'] );
		if ( str_starts_with( $relative, '/' ) ) {
			// A path from the root means the repository root, the way GitHub
			// shows it, not the folder of the page. Up to 0.75.0 "/assets/x.png"
			// on docs/guide.md was looked for at docs/assets/x.png. On a raw URL
			// the root is the first three segments: owner, repository, branch
			// (a branch with a slash is one encoded segment there).
			$segments = explode( '/', ltrim( (string) $parts['path'], '/' ) );
			$dir      = '/' . implode( '/', array_slice( $segments, 0, 3 ) );
		}
		$path = self::normalize_path( $dir . '/' . ltrim( $relative, '/' ) );
		if ( str_starts_with( $relative, '/' ) && 0 !== strpos( $path . '/', $dir . '/' ) ) {
			return '';
		}
		return $parts['scheme'] . '://' . $parts['host'] . $path;
	}

	/**
	 * Collapse "." and ".." segments in a path. A ".." that would climb above the
	 * root is dropped, so the result never escapes the root.
	 *
	 * @param string $path A path, possibly with . and .. segments.
	 * @return string The normalised path, starting with "/".
	 */
	public static function normalize_path( string $path ): string {
		$out = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $out );
				continue;
			}
			$out[] = $segment;
		}
		return '/' . implode( '/', $out );
	}
}
