<?php
/**
 * Reading a Markdown ZIP.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use WP_Error;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the importable entries out of a Markdown ZIP, within bounds.
 *
 * The bounds (entry count, size per file, total size) are what stands between
 * a prepared archive and the server's memory.
 *
 * Moved out of MarkdownImportPage in 0.84.0, unchanged.
 *
 * @since 0.84.0
 */
final class ZipReader {

	/**
	 * Most entries a Markdown ZIP may have. The bundle import has its own
	 * limits, see HandbookImport::BUNDLE_MAX_ENTRIES.
	 */
	public const ZIP_MAX_ENTRIES = 2000;

	/**
	 * Largest file of a Markdown ZIP that is read, uncompressed. A larger one
	 * is left out and named (see read_zip()).
	 */
	public const ZIP_MAX_FILE_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Most bytes a Markdown ZIP may unpack to, changeable with the
	 * living_handbook_zip_max_bytes filter.
	 */
	public const ZIP_MAX_TOTAL_BYTES = 100 * MB_IN_BYTES;

	/**
	 * An operation-level import error as a WP_Error, which the REST server turns
	 * into a 4xx/5xx response and apiFetch turns into a rejected promise. Used for
	 * failures that abort a whole import (not per-page failures, which stay a data
	 * field so a batch can list them and continue).
	 *
	 * @param string $message Human-readable message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	private static function import_error( string $message, int $status = 400 ): WP_Error {
		return new WP_Error( 'living_handbook_import', $message, array( 'status' => $status ) );
	}

	/**
	 * Reads the importable entries out of a ZIP, within bounds.
	 *
	 * Public and static so the bounds can be tested on their own. The callback
	 * around it starts with is_uploaded_file(), which by design only says yes to
	 * a real HTTP upload, so the reading would otherwise be unreachable from a
	 * test, and the bounds are the part worth pinning: they are what stands
	 * between a prepared archive and the server's memory.
	 *
	 * An entry above ZIP_MAX_FILE_BYTES is left out rather than refusing the
	 * whole archive, and if it is one the import would have used, a Markdown
	 * file, an image or the mkdocs.yml, its path is returned under "skipped",
	 * so the screen can name it. Up to 0.75.1 it was left out without a word.
	 *
	 * @param string $path Path of the ZIP on disk.
	 * @return array{markdown: array<string, string>, images: array<string, string>, mkdocs: string, skipped: array<int, string>}|WP_Error
	 */
	public static function read_zip( string $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::import_error( __( 'ZipArchive is not available on the server.', 'living-handbook' ), 501 );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return self::import_error( __( 'Could not open the ZIP file.', 'living-handbook' ) );
		}

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive::$numFiles is a PHP core property.
		$file_count = $zip->numFiles;
		if ( $file_count > self::ZIP_MAX_ENTRIES ) {
			$zip->close();
			/* translators: %d: maximum number of entries in a ZIP. */
			return self::import_error( sprintf( __( 'The ZIP has too many entries (maximum is %d).', 'living-handbook' ), self::ZIP_MAX_ENTRIES ) );
		}

		$markdown_files = array();
		$image_files    = array();
		$mkdocs_yaml    = '';
		$skipped        = array();
		$total_bytes    = 0;

		/**
		 * Filters the most bytes an imported ZIP may unpack to. This is a safety
		 * limit against memory exhaustion; the real ceiling is the server's PHP
		 * config (upload_max_filesize, post_max_size, memory_limit). Raise it in
		 * code only if the server can handle it.
		 *
		 * @since 0.21.0
		 *
		 * @param int $bytes Default limit in bytes.
		 */
		$max_total = (int) apply_filters( 'living_handbook_zip_max_bytes', self::ZIP_MAX_TOTAL_BYTES );

		for ( $i = 0; $i < $file_count; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			$base = basename( $name );
			if ( '' === $base || 0 === strpos( $base, '.' ) || false !== strpos( $name, '__MACOSX' ) ) {
				continue;
			}

			$ext       = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
			$is_mkdocs = in_array( strtolower( $base ), array( 'mkdocs.yml', 'mkdocs.yaml' ), true );
			$wanted    = 'md' === $ext || in_array( $ext, MediaSideload::IMAGE_EXTENSIONS, true ) || $is_mkdocs;

			// Guard against a prepared archive: skip a single oversized entry,
			// and stop before the uncompressed total exhausts memory.
			$stat = $zip->statIndex( $i );
			$size = is_array( $stat ) ? (int) $stat['size'] : 0;
			if ( $size > self::ZIP_MAX_FILE_BYTES ) {
				if ( $wanted ) {
					$skipped[] = $name;
				}
				continue;
			}
			$total_bytes += $size;
			if ( $total_bytes > $max_total ) {
				$zip->close();
				/* translators: %d: maximum uncompressed size in whole megabytes. */
				return self::import_error( sprintf( __( 'The ZIP is too large: the uncompressed contents exceed %d MB.', 'living-handbook' ), (int) round( $max_total / MB_IN_BYTES ) ) );
			}

			$content = $zip->getFromIndex( $i );
			if ( false === $content ) {
				continue;
			}
			if ( 'md' === $ext ) {
				$markdown_files[ $name ] = $content;
			} elseif ( in_array( $ext, MediaSideload::IMAGE_EXTENSIONS, true ) ) {
				$image_files[ $base ] = $content;
			} elseif ( '' === $mkdocs_yaml && $is_mkdocs ) {
				$mkdocs_yaml = $content;
			}
		}
		$zip->close();

		return array(
			'markdown' => $markdown_files,
			'images'   => $image_files,
			'mkdocs'   => $mkdocs_yaml,
			'skipped'  => $skipped,
		);
	}
}
