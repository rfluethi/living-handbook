<?php
/**
 * The repository archive an import reads from.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds the repository archive that is open for the current folder import.
 *
 * A large folder import downloads the repository once as an archive instead of
 * fetching every file (see ArchiveSource). While an archive is open here,
 * GitSync::sync_page() and the image map read from it. It is one archive per
 * request, which is why the state is static. Split out of GitSync in 0.83.0,
 * unchanged in behaviour.
 *
 * @since 0.83.0
 */
final class CurrentArchive {

	/**
	 * From how many files on a folder import switches to the repository archive.
	 *
	 * Below this, fetching each file is the cheaper way: the archive is the whole
	 * repository, so a handful of pages would mean downloading everything else
	 * too. Above it, the request count is what hurts, and one download beats a
	 * hundred (see ArchiveSource).
	 */
	private const ARCHIVE_THRESHOLD = 20;

	/**
	 * The repository archive currently open for an import, if any.
	 *
	 * Set for the duration of one folder import. While it is set, sync_page() and
	 * the image map read from it instead of fetching each file over HTTP.
	 *
	 * @var ArchiveSource|null
	 */
	private static ?ArchiveSource $archive = null;

	/**
	 * Owner, repo and branch the open archive belongs to.
	 *
	 * @var array<string, string>
	 */
	private static array $archive_repo = array();

	/**
	 * Open the repository archive when the import is large enough to profit.
	 *
	 * Failure is not fatal: the import falls back to fetching each file, which is
	 * what it did before. The note explains that, so a slow run is not a mystery.
	 *
	 * @param array<string, string> $parsed Owner, repo, branch and path.
	 * @param int                   $count  Number of pages the import will create.
	 * @return string A note for the import report, or an empty string.
	 */
	public static function open_if_worthwhile( array $parsed, int $count ): string {
		if ( $count < self::ARCHIVE_THRESHOLD ) {
			return '';
		}

		$archive = new ArchiveSource();
		$opened  = $archive->open( $parsed['owner'], $parsed['repo'], $parsed['branch'] );
		if ( is_wp_error( $opened ) ) {
			return sprintf(
				/* translators: %s: reason the repository archive could not be downloaded. */
				__( 'The repository archive could not be downloaded (%s), so every file is fetched on its own. That is slower and may hit the GitHub rate limit.', 'living-handbook' ),
				$opened->get_error_message()
			);
		}

		self::$archive      = $archive;
		self::$archive_repo = array(
			'owner'  => $parsed['owner'],
			'repo'   => $parsed['repo'],
			'branch' => $parsed['branch'],
		);
		return '';
	}

	/**
	 * Let go of the archive without deleting it, for the next pass to reopen.
	 *
	 * @return string Path of the kept file, empty when there is none.
	 */
	public static function detach(): string {
		$path = '';
		if ( self::$archive instanceof ArchiveSource ) {
			$path = self::$archive->detach();
		}
		self::$archive      = null;
		self::$archive_repo = array();
		return $path;
	}

	/**
	 * Close the repository archive and delete the downloaded file.
	 *
	 * @return void
	 */
	public static function close(): void {
		if ( self::$archive instanceof ArchiveSource ) {
			self::$archive->close();
		}
		self::$archive      = null;
		self::$archive_repo = array();
	}

	/**
	 * Read a repository file from the open archive, if it holds it.
	 *
	 * Takes the raw URL the import would otherwise fetch and answers from the
	 * archive when it belongs to the same repository, branch and path. Returns
	 * null whenever anything does not match, so the caller falls back to the
	 * HTTP request and the import works with or without an archive.
	 *
	 * @param string $raw_url A raw.githubusercontent.com URL.
	 * @return string|null File contents, or null when the archive cannot serve it.
	 */
	public static function contents( string $raw_url ): ?string {
		if ( ! self::$archive instanceof ArchiveSource || array() === self::$archive_repo ) {
			return null;
		}

		$path = wp_parse_url( $raw_url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return null;
		}
		$host = wp_parse_url( $raw_url, PHP_URL_HOST );
		if ( 'raw.githubusercontent.com' !== strtolower( (string) $host ) ) {
			return null;
		}

		$segments = array_map( 'rawurldecode', explode( '/', ltrim( $path, '/' ) ) );
		if ( count( $segments ) < 4 ) {
			return null;
		}
		$owner  = array_shift( $segments );
		$repo   = array_shift( $segments );
		$branch = array_shift( $segments );

		if ( ( self::$archive_repo['owner'] ?? '' ) !== $owner
			|| ( self::$archive_repo['repo'] ?? '' ) !== $repo
			|| ( self::$archive_repo['branch'] ?? '' ) !== $branch ) {
			return null;
		}

		return self::$archive->contents( implode( '/', $segments ) );
	}

	/**
	 * Takes over an archive a paused job kept on disk, for the repository it
	 * was downloaded from.
	 *
	 * @param ArchiveSource         $archive The reopened archive.
	 * @param array<string, string> $parsed  Owner, repo and branch.
	 * @return void
	 */
	public static function adopt( ArchiveSource $archive, array $parsed ): void {
		self::$archive      = $archive;
		self::$archive_repo = array(
			'owner'  => $parsed['owner'],
			'repo'   => $parsed['repo'],
			'branch' => $parsed['branch'],
		);
	}

	/**
	 * Returns the file path of the open archive, so a paused job can keep it.
	 *
	 * @return string Empty when no archive is open.
	 */
	public static function path(): string {
		return self::$archive instanceof ArchiveSource ? self::$archive->path() : '';
	}
}
