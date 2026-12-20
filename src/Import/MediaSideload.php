<?php
/**
 * Files an import stores in the media library.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Support\Vendored;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the files an import brings along in the media library.
 *
 * Every way in (the ZIP and the GitHub import, the folder import, the GitHub
 * sync, the bundle import) hands its images and documents to this class. It
 * decides what a file is by the name it will be stored under and by its
 * content, sanitises SVG, and reuses an earlier upload only when it is the
 * plugin's own and unchanged (META_IMPORT_FILE, META_IMPORT_HASH).
 *
 * Moved out of MarkdownImportPage in 0.84.0, unchanged.
 *
 * @since 0.84.0
 */
final class MediaSideload {

	/**
	 * The SVG sanitizer, as its library names it.
	 *
	 * A string rather than an import: a release build moves the library into its
	 * own namespace, so the name is resolved at runtime. See Vendored.
	 */
	private const SVG_SANITIZER = 'enshrined\\svgSanitize\\Sanitizer';

	/**
	 * The file extensions an import stores as images (see image_file_name()).
	 */
	public const IMAGE_EXTENSIONS = array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg' );

	/**
	 * Attachment meta holding the source file name of an imported file.
	 *
	 * Together with META_IMPORT_HASH it marks a file the plugin imported, so a
	 * re-import reuses only its own uploads and uploads again when the source
	 * changed. The uninstall removes both.
	 */
	public const META_IMPORT_FILE = '_living_handbook_import_file';

	/**
	 * Attachment meta holding the MD5 of an imported file's contents.
	 */
	public const META_IMPORT_HASH = '_living_handbook_import_hash';

	/**
	 * Sideloads one image into the media library. A re-import reuses only a
	 * previously imported attachment for the same file whose contents are
	 * unchanged, so a foreign upload that happens to share the file name is never
	 * picked up, and a changed source image is re-imported rather than reused.
	 *
	 * @param string $file_name Image file name.
	 * @param string $data      Binary data.
	 * @param int    $parent_id Page to attach the image to, so the media library
	 *                          shows it as "uploaded to" that page. 0 leaves it
	 *                          unattached. A shared image keeps the first page it
	 *                          was attached to.
	 * @return string Media URL, or an empty string on failure.
	 */
	public static function sideload_image( string $file_name, string $data, int $parent_id = 0 ): string {
		// Decide what the file is before anything else, and decide it on the name
		// it will be stored under. Up to 0.75.1 this took any name it was handed:
		// the ZIP import only ever passes images, but the GitHub sync passes
		// whatever a page in a foreign repository references, so "![x](evil.html)"
		// went through wp_upload_bits(), which accepts .html for anyone holding
		// unfiltered_html. That was stored XSS in the media library, from someone
		// else's repository. And the SVG check looked at the raw name while the
		// file was stored under sanitize_file_name(), which trims trailing dots:
		// "logo.svg." was not an SVG to the check and was one on disk, so it
		// skipped the cleaning.
		$stored_name = self::image_file_name( $file_name, $data );
		if ( '' === $stored_name ) {
			return '';
		}
		return self::store( $file_name, $stored_name, $data, $parent_id );
	}

	/**
	 * Sideloads one file from a bundle: an image, or a document the bundle's pages
	 * link to.
	 *
	 * A bundle carries every upload its pages reference, a PDF as much as a
	 * screenshot, and it used to hand all of them to sideload_image(). Now that
	 * that takes images only, the other files come through here, against a list
	 * of their own: documents, spreadsheets, presentations, audio, video, archives
	 * and plain text, and only when the content matches the extension. HTML,
	 * scripts and stylesheets are never on it, whoever runs the import.
	 *
	 * @param string $file_name File name from the bundle.
	 * @param string $data      File contents.
	 * @return string Media URL, or an empty string when the file was refused.
	 */
	public static function sideload_media( string $file_name, string $data ): string {
		if ( '' !== self::image_file_name( $file_name, $data ) ) {
			return self::sideload_image( $file_name, $data );
		}
		$stored_name = self::document_file_name( $file_name, $data );
		if ( '' === $stored_name ) {
			return '';
		}
		return self::store( $file_name, $stored_name, $data, 0 );
	}

	/**
	 * Store a file that passed its check, or reuse the earlier import of it.
	 *
	 * @param string $file_name   Name the source used, the key for reuse.
	 * @param string $stored_name Checked name it is stored under.
	 * @param string $data        File contents.
	 * @param int    $parent_id   Page to attach it to, or 0.
	 * @return string Media URL, or an empty string on failure.
	 */
	private static function store( string $file_name, string $stored_name, string $data, int $parent_id ): string {
		if ( '' === $stored_name ) {
			return '';
		}
		$is_svg = 'svg' === strtolower( (string) pathinfo( $stored_name, PATHINFO_EXTENSION ) );

		$hash     = md5( $data );
		$existing = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per imported file; name and hash live only in attachment meta.
					'relation' => 'AND',
					array(
						'key'   => self::META_IMPORT_FILE,
						'value' => $file_name,
					),
					array(
						'key'   => self::META_IMPORT_HASH,
						'value' => $hash,
					),
				),
			)
		);
		$found    = isset( $existing[0] ) ? (int) $existing[0] : 0;
		if ( $found > 0 ) {
			// Attach a reused image that is still unattached, so it stops showing
			// as "unattached" once it lands on a page. A shared image keeps its
			// first page.
			if ( $parent_id > 0 && 0 === (int) wp_get_post_parent_id( $found ) ) {
				wp_update_post(
					array(
						'ID'          => $found,
						'post_parent' => $parent_id,
					)
				);
			}
			$url = wp_get_attachment_url( $found );
			return is_string( $url ) ? $url : '';
		}

		// An SVG can carry script, so a hostile SVG from an imported ZIP would be
		// stored XSS in the media library. Sanitize it before storing; if it
		// cannot be sanitized (library missing or invalid SVG), skip it rather
		// than store an unchecked file.
		if ( $is_svg ) {
			$data = self::sanitize_svg( $data );
			if ( '' === $data ) {
				return '';
			}
		}

		// WordPress does not allow the SVG mime type by default, so wp_upload_bits
		// would refuse the file. Permit it only for the moment of this write, and
		// only for the already-sanitized SVG, so the site's own upload rules for
		// users are not changed.
		$allow_svg = static function ( array $mimes ): array {
			$mimes['svg'] = 'image/svg+xml';
			return $mimes;
		};
		if ( $is_svg ) {
			add_filter( 'upload_mimes', $allow_svg );
		}
		$upload = wp_upload_bits( $stored_name, null, $data );
		if ( $is_svg ) {
			remove_filter( 'upload_mimes', $allow_svg );
		}
		if ( ! empty( $upload['error'] ) || ! isset( $upload['file'] ) ) {
			return '';
		}
		$file = (string) $upload['file'];

		$type          = wp_check_filetype( $file );
		$mime          = ( is_string( $type['type'] ) && '' !== $type['type'] )
			? $type['type']
			: ( $is_svg ? 'image/svg+xml' : '' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => pathinfo( $file_name, PATHINFO_FILENAME ),
				'post_status'    => 'inherit',
				'post_parent'    => $parent_id,
			),
			$file,
			$parent_id
		);
		if ( 0 === $attachment_id ) {
			return '';
		}

		// Mark this as an imported file so a re-import can find and reuse it, and
		// store a content hash so a changed source image is re-uploaded, not reused.
		update_post_meta( $attachment_id, self::META_IMPORT_FILE, $file_name );
		update_post_meta( $attachment_id, self::META_IMPORT_HASH, $hash );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file ) );

		$url = wp_get_attachment_url( $attachment_id );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Returns the name an imported image is stored under, or '' when it is no image.
	 *
	 * Two checks, both needed. The name, after sanitize_file_name() and so
	 * exactly as it will lie on disk, has to end in one of IMAGE_EXTENSIONS; the
	 * site's general upload rules are not enough, because they allow HTML for
	 * administrators and editors, and an import can run as one of them. And the
	 * content has to be what the name says: a raster image is read by
	 * getimagesizefromstring() and must report the type its extension claims,
	 * so an HTML file called "x.png" is refused rather than stored and served
	 * with whatever type the server guesses. An SVG cannot be read that way; it
	 * has to contain an svg element, and is cleaned by the caller after that.
	 * Nor can an AVIF everywhere: PHP 8.1, the oldest the plugin runs on, reads
	 * it as 0x0 at best, depending on the build, so its file signature is
	 * checked instead (see is_avif()).
	 *
	 * Public and static so the decision can be tested on its own.
	 *
	 * @param string $file_name Name the source used.
	 * @param string $data      File contents.
	 * @return string
	 */
	public static function image_file_name( string $file_name, string $data ): string {
		$name = sanitize_file_name( basename( str_replace( '\\', '/', $file_name ) ) );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || ! in_array( $ext, self::IMAGE_EXTENSIONS, true ) || '' === $data ) {
			return '';
		}

		if ( 'svg' === $ext ) {
			return false !== stripos( $data, '<svg' ) ? $name : '';
		}
		if ( 'avif' === $ext ) {
			return self::is_avif( $data ) ? $name : '';
		}

		$size = @getimagesizefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not an image is an answer here, not a warning.
		$mime = is_array( $size ) ? (string) $size['mime'] : '';
		$want = array(
			'png'  => 'image/png',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
		);

		return $want[ $ext ] === $mime ? $name : '';
	}

	/**
	 * Whether the data starts like an AVIF file.
	 *
	 * AVIF is an ISO base media file: it opens with an "ftyp" box whose major
	 * brand, or one of whose compatible brands, is "avif" (a still image) or
	 * "avis" (an image sequence). An HTML file named "x.avif" has none of that.
	 * This is the same reading WordPress's own wp_get_avif_info() starts with,
	 * without depending on the PHP version.
	 *
	 * @param string $data File contents.
	 * @return bool
	 */
	private static function is_avif( string $data ): bool {
		if ( strlen( $data ) < 16 || 'ftyp' !== substr( $data, 4, 4 ) ) {
			return false;
		}
		$box = unpack( 'N', substr( $data, 0, 4 ) );
		$end = min( is_array( $box ) ? (int) $box[1] : 0, strlen( $data ) );

		// Major brand at 8, minor version at 12, compatible brands from 16.
		$brands = array( substr( $data, 8, 4 ) );
		for ( $at = 16; $at + 4 <= $end; $at += 4 ) {
			$brands[] = substr( $data, $at, 4 );
		}
		return array() !== array_intersect( array( 'avif', 'avis' ), $brands );
	}

	/**
	 * Returns the name a bundle document is stored under, or '' when it is refused.
	 *
	 * The extension has to belong to one of the harmless file kinds WordPress
	 * knows (wp_get_ext_types(), without "code" and without flash), and the
	 * content has to agree with it: wp_check_filetype_and_ext() reads the file
	 * and drops a type whose real content says otherwise, the same check
	 * WordPress runs on an ordinary upload.
	 *
	 * @param string $file_name Name the source used.
	 * @param string $data      File contents.
	 * @return string
	 */
	public static function document_file_name( string $file_name, string $data ): string {
		$name = sanitize_file_name( basename( str_replace( '\\', '/', $file_name ) ) );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || '' === $ext || '' === $data ) {
			return '';
		}

		$kinds   = array( 'document', 'spreadsheet', 'interactive', 'audio', 'video', 'archive', 'text' );
		$allowed = array();
		foreach ( wp_get_ext_types() as $kind => $extensions ) {
			if ( in_array( $kind, $kinds, true ) ) {
				$allowed = array_merge( $allowed, (array) $extensions );
			}
		}
		$allowed = array_diff( $allowed, array( 'swf' ) );
		if ( ! in_array( $ext, $allowed, true ) ) {
			return '';
		}

		$tmp = wp_tempnam( $name );
		if ( '' === $tmp ) {
			return '';
		}
		file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temporary copy to read the real type from.
		$checked = wp_check_filetype_and_ext( $tmp, $name );
		wp_delete_file( $tmp );

		return ( is_string( $checked['ext'] ) && '' !== $checked['ext'] ) ? $name : '';
	}

	/**
	 * Sanitize raw SVG markup with enshrined/svg-sanitize before it is stored.
	 * The library is loaded from vendor/ on demand, like the Markdown converter.
	 *
	 * @param string $data Raw SVG file contents.
	 * @return string Sanitized SVG, or an empty string when it cannot be sanitized.
	 */
	private static function sanitize_svg( string $data ): string {
		if ( ! Vendored::exists( self::SVG_SANITIZER ) ) {
			Vendored::load();
		}
		if ( ! Vendored::exists( self::SVG_SANITIZER ) ) {
			return '';
		}

		$class = Vendored::name( self::SVG_SANITIZER );

		/**
		 * The library class, under whichever name this installation has it.
		 *
		 * @var \enshrined\svgSanitize\Sanitizer $sanitizer
		 */
		$sanitizer = new $class();
		$clean     = $sanitizer->sanitize( $data );
		return is_string( $clean ) ? $clean : '';
	}
}
