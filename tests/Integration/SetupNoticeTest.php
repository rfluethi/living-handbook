<?php
/**
 * Integration tests for the setup notice after activation.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Git\GitSync;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Import\AppHandbook;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Onboarding;
use WP_UnitTestCase;

/**
 * The notice ticks off what is done and goes once everything is.
 */
final class SetupNoticeTest extends WP_UnitTestCase {

	/**
	 * An administrator on the dashboard with the notice pending.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		update_option( Onboarding::OPTION_SETUP_NOTICE, 1 );
	}

	/**
	 * Back to the front end.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		set_current_screen( 'front' );
		delete_option( Onboarding::OPTION_SETUP_NOTICE );
		parent::tear_down();
	}

	/**
	 * The notice as printed now.
	 *
	 * @return string
	 */
	private function notice(): string {
		ob_start();
		( new Onboarding() )->setup_notice();

		return (string) ob_get_clean();
	}

	/**
	 * Nothing done, the example loaded, then a handbook of one's own.
	 *
	 * @return void
	 */
	public function test_steps_are_ticked_off_and_the_notice_goes(): void {
		$this->assertStringNotContainsString( '<s>', $this->notice() );

		$example = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		$page    = (int) self::factory()->post->create( array( 'post_type' => Handbook::POST_TYPE ) );
		update_post_meta( $page, GitSync::META_APP, '1' );
		wp_set_object_terms( $page, array( $example ), Handbooks::TAXONOMY );

		$markup = $this->notice();
		if ( AppHandbook::can_load() ) {
			$this->assertSame( 1, substr_count( $markup, '<s>' ), 'The example step is ticked off.' );
		}
		$this->assertStringContainsString( 'Create a handbook', $markup );

		self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		$this->assertSame( '', $this->notice() );
		$this->assertFalse( get_option( Onboarding::OPTION_SETUP_NOTICE ) );
	}
}
