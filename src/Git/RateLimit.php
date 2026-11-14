<?php
/**
 * The GitHub rate limit as the sync and the import meet it.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

use LivingHandbook\Support\HttpHeader;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembers until when GitHub refuses further unauthenticated requests.
 *
 * Without a token GitHub allows 60 requests an hour. Every response is shown
 * to note(); once the limit is reached, the folder import pauses instead of
 * failing page after page, and the note in its report says from when it can go
 * on. Split out of GitSync in 0.83.0, unchanged in behaviour.
 *
 * @since 0.83.0
 */
final class RateLimit {

	/**
	 * When GitHub's request quota comes back, as a Unix timestamp, or 0.
	 *
	 * GitHub answers every API request with how many requests are left in the
	 * hour and when the count resets. An import that runs into that limit used to
	 * carry on and write an error onto every remaining page, which leaves a
	 * half-imported handbook that looks finished. The limit is now read from the
	 * answers, and the import stops on a whole page and says when it can be
	 * continued. The headers come from api.github.com, and only the requests of
	 * this class are read for them: the tree and, through note_rate_limit(),
	 * every file and image. ArchiveSource asks api.github.com for the archive
	 * once and checks the limit on its own.
	 *
	 * @var int
	 */
	private static int $reset = 0;

	/**
	 * Remember what a GitHub answer says about the remaining request quota.
	 *
	 * Called after every request this class makes to GitHub. A response without
	 * the headers (the raw file host) says nothing and changes nothing.
	 *
	 * @param array<string, mixed>|WP_Error $response Response from wp_safe_remote_get().
	 * @return void
	 */
	public static function note( $response ): void {
		if ( is_wp_error( $response ) ) {
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			$after       = (int) HttpHeader::get( $response, 'retry-after' );
			self::$reset = time() + ( $after > 0 ? $after : MINUTE_IN_SECONDS );
			return;
		}

		$remaining = HttpHeader::get( $response, 'x-ratelimit-remaining' );
		if ( '' === $remaining ) {
			return;
		}
		if ( (int) $remaining > 0 ) {
			self::$reset = 0;
			return;
		}

		$reset       = (int) HttpHeader::get( $response, 'x-ratelimit-reset' );
		self::$reset = $reset > time() ? $reset : time() + HOUR_IN_SECONDS;
	}

	/**
	 * Whether GitHub is currently refusing further requests.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return self::$reset > time();
	}

	/**
	 * The note an import leaves when it stops because the quota is used up.
	 *
	 * @param int $done  Pages imported so far.
	 * @param int $total Pages in the work list.
	 * @return string
	 */
	public static function message( int $done, int $total ): string {
		return sprintf(
			/* translators: 1: pages imported so far, 2: total pages, 3: local time the limit resets. */
			_n(
				'GitHub\'s hourly request limit is used up. The import stopped after %1$d of %2$d page, nothing is lost. Start it again from %3$s: pages that already exist are updated, not duplicated.',
				'GitHub\'s hourly request limit is used up. The import stopped after %1$d of %2$d pages, nothing is lost. Start it again from %3$s: pages that already exist are updated, not duplicated.',
				$total,
				'living-handbook'
			),
			$done,
			$total,
			wp_date( (string) get_option( 'time_format', 'H:i' ), self::$reset )
		);
	}

	/**
	 * Returns the time from which GitHub accepts requests again.
	 *
	 * @return int Unix time; 0 when no limit was met.
	 */
	public static function reset_time(): int {
		return self::$reset;
	}

	/**
	 * Forgets a limit met earlier in this request, at the start of a new pass.
	 *
	 * @return void
	 */
	public static function clear(): void {
		self::$reset = 0;
	}
}
