<?php
/**
 * Every tab of the settings screen renders.
 *
 * Nothing rendered the settings fields in a test. A percent sign in an inline
 * style inside a printf() format, written while fixing the sideways scrolling
 * of the Classification tab, turned that tab into a fatal error, and every
 * check stayed green: it was found in the debug log of a test site. This test
 * is the check that was missing.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Setup\Settings;
use LivingHandbook\Taxonomy\Taxonomies;
use WP_UnitTestCase;

/**
 * The settings screen, tab by tab.
 */
final class SettingsScreenTest extends WP_UnitTestCase {

	/**
	 * An administrator on the settings screen.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	/**
	 * Reset the request and the screen between tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$_GET = array();
		unset( $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	/**
	 * Each tab renders its form without an error, with a save button.
	 *
	 * @return void
	 */
	public function test_every_tab_renders(): void {
		$settings = new Settings();
		$settings->register_settings();

		foreach ( array_keys( Settings::tabs() ) as $tab ) {
			$_GET['tab'] = $tab;

			ob_start();
			$settings->render_page();
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( '<form', $html, 'The tab ' . $tab . ' has a form.' );
			$this->assertStringContainsString( 'type="submit"', $html, 'The tab ' . $tab . ' can be saved.' );
		}
	}

	/**
	 * The Classification tab offers one checkbox per classifying taxonomy, each
	 * with its explanation set in below it without widening the page.
	 *
	 * @return void
	 */
	public function test_the_classification_tab_lists_every_taxonomy(): void {
		ob_start();
		( new Settings() )->render_taxonomies_field();
		$html = (string) ob_get_clean();

		$this->assertSame( count( Taxonomies::all() ), substr_count( $html, 'type="checkbox"' ) );
		$this->assertStringContainsString( 'max-width:100%;', $html );
		$this->assertStringNotContainsString( 'margin-inline-start:1.7rem;display:inline-block', $html );
	}
}
