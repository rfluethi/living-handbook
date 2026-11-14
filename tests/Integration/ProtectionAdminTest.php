<?php
/**
 * Integration tests for the buttons on the Access tab.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Files\ProtectedFileUse;
use LivingHandbook\Files\ProtectionAdmin;
use WP_UnitTestCase;

/**
 * The buttons sit in the settings form but send forms of their own.
 */
final class ProtectionAdminTest extends WP_UnitTestCase {

	/**
	 * Before 0.84.0 the buttons sent the settings form with formaction, and its
	 * action=update made admin-post.php answer 400.
	 *
	 * @return void
	 */
	public function test_buttons_send_their_own_forms(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		ProtectionAdmin::render_field();
		$field = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'formaction', $field );
		$this->assertStringContainsString( 'form="living-handbook-protect-selftest-form"', $field );
		$this->assertStringContainsString( 'form="living-handbook-file-use-scan-form"', $field );

		ob_start();
		do_action( 'admin_footer' );
		$footer = (string) ob_get_clean();
		$this->assertSame( 1, preg_match( '#<form id="living-handbook-file-use-scan-form" method="post" action="[^"]*admin-post\.php" hidden><input type="hidden" name="action" value="' . ProtectedFileUse::ACTION_SCAN . '"><input type="hidden" name="_wpnonce" value="([^"]+)">#', $footer, $nonce ) );
		$this->assertSame( 1, wp_verify_nonce( $nonce[1], ProtectedFileUse::ACTION_SCAN ) );
		$this->assertStringContainsString( 'value="' . ProtectionAdmin::ACTION_TEST . '"', $footer );
	}
}
