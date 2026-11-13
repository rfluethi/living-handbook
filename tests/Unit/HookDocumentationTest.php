<?php
/**
 * The hook documentation and the code say the same thing.
 *
 * Both directions of drift cost somebody an afternoon. A hook the docs promise
 * and the code does not have sends a reader looking for something that was never
 * built; a hook the code has and the docs do not mention is an extension point
 * nobody can find, which is the same as not having it. Seven of the fifteen
 * filters were in the second state until 0.60.0, and three announcements were in
 * the first.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * docs/technical/en/living-handbook-technical/hooks.md against src/.
 */
final class HookDocumentationTest extends TestCase {

	/**
	 * The plugin root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Every hook name the plugin fires.
	 *
	 * Matched across line breaks, because a call whose name sits on its own line
	 * is exactly as real as one that fits on a single line, and an earlier
	 * version of this search missed those and reported a clean result.
	 *
	 * @return array<int, string>
	 */
	private function hooks_in_code(): array {
		$found = array();
		$files = array( $this->root() . '/uninstall.php' );

		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->root() . '/src' ) );
		foreach ( $iterator as $file ) {
			if ( is_object( $file ) && method_exists( $file, 'getExtension' ) && 'php' === $file->getExtension() ) {
				$files[] = (string) $file->getPathname();
			}
		}

		foreach ( $files as $path ) {
			if ( ! is_readable( $path ) ) {
				continue;
			}

			$code = (string) file_get_contents( $path );
			if ( preg_match_all( "/(?:apply_filters|do_action)\s*\(\s*'(living_handbook_[a-z_]+)'/s", $code, $matches ) ) {
				$found = array_merge( $found, $matches[1] );
			}
		}

		$found = array_values( array_unique( $found ) );
		sort( $found );

		return $found;
	}

	/**
	 * Every hook name docs/technical/en/living-handbook-technical/hooks.md mentions.
	 *
	 * @return array<int, string>
	 */
	private function hooks_in_docs(): array {
		$path = $this->root() . '/docs/technical/en/living-handbook-technical/hooks.md';
		$this->assertFileExists( $path );

		preg_match_all( '/living_handbook_[a-z_]+/', (string) file_get_contents( $path ), $matches );

		// The post types and taxonomies share the prefix since 0.83.0, and the
		// page names them where a hook is about them. They are not hooks.
		$names = array( 'living_handbook_page', 'living_handbook_path', 'living_handbook_set', 'living_handbook_type', 'living_handbook_topic', 'living_handbook_role', 'living_handbook_audience' );
		$found = array_values( array_diff( array_unique( $matches[0] ), $names ) );
		sort( $found );

		return $found;
	}

	/**
	 * Every hook the plugin fires is documented.
	 *
	 * @return void
	 */
	public function test_every_hook_in_the_code_is_documented(): void {
		$missing = array_values( array_diff( $this->hooks_in_code(), $this->hooks_in_docs() ) );

		$this->assertSame(
			array(),
			$missing,
			"These hooks exist but docs/technical/en/living-handbook-technical/hooks.md does not mention them:\n  " . implode( "\n  ", $missing )
		);
	}

	/**
	 * And nothing is documented that the plugin does not fire.
	 *
	 * @return void
	 */
	public function test_nothing_is_documented_that_does_not_exist(): void {
		$phantom = array_values( array_diff( $this->hooks_in_docs(), $this->hooks_in_code() ) );

		$this->assertSame(
			array(),
			$phantom,
			"docs/technical/en/living-handbook-technical/hooks.md names these, and the code does not fire them:\n  " . implode( "\n  ", $phantom )
		);
	}

	/**
	 * Each one has its own section, not just a passing mention somewhere in the
	 * prose. A name inside a sentence is not documentation of that hook.
	 *
	 * @return void
	 */
	public function test_every_hook_has_a_heading_of_its_own(): void {
		$doc      = (string) file_get_contents( $this->root() . '/docs/technical/en/living-handbook-technical/hooks.md' );
		$headless = array();

		foreach ( $this->hooks_in_code() as $hook ) {
			if ( ! str_contains( $doc, '### `' . $hook . '`' ) ) {
				$headless[] = $hook;
			}
		}

		$this->assertSame(
			array(),
			$headless,
			"These hooks are mentioned but have no section of their own:\n  " . implode( "\n  ", $headless )
		);
	}

	/**
	 * Every hook says since when it exists, where it is fired.
	 *
	 * The WordPress documentation standard asks for @since on a hook, and
	 * somebody who writes against a filter has to know the oldest version of
	 * the plugin their code runs on. Up to 0.82.0 none of the hooks said so.
	 *
	 * Each name is looked for once per file; the docblock is the one that ends
	 * directly above the statement that fires the hook.
	 *
	 * @return void
	 */
	public function test_every_hook_says_since_when(): void {
		$undated  = array();
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->root() . '/src' ) );
		foreach ( $iterator as $file ) {
			if ( ! is_object( $file ) || ! method_exists( $file, 'getExtension' ) || 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( (string) $file->getPathname() );
			if ( ! preg_match_all( "/(?:apply_filters|do_action)\\s*\\(\\s*'(living_handbook_[a-z_]+)'/s", $code, $matches, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			foreach ( $matches[1] as $match ) {
				$before = substr( $code, 0, (int) $match[1] );
				$end    = strrpos( $before, '*/' );
				$start  = false === $end ? false : strrpos( substr( $before, 0, $end ), '/**' );
				if ( false === $end || false === $start ) {
					$undated[] = $match[0] . ' (no docblock)';
					continue;
				}
				$docblock = substr( $before, $start, $end - $start );
				// A second place that fires a hook points at the first one.
				if ( str_contains( $docblock, 'is documented in' ) ) {
					continue;
				}
				// The docblock has to be the one of this statement, not one
				// further up: nothing but the statement may lie between them.
				if ( substr_count( substr( $before, $end ), ';' ) > 0 || ! str_contains( $docblock, '@since' ) ) {
					$undated[] = $match[0] . ' in ' . basename( (string) $file->getPathname() );
				}
			}
		}

		$this->assertSame( array(), $undated, "These hooks have no @since in the docblock above them:\n  " . implode( "\n  ", $undated ) );
	}
}
