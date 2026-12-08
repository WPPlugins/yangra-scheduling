<?php
/**
 * Spam checks for public bookings.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the abuse checks on a booking sent from the widget, cheapest first: the honeypot, the fill time, the
 * optional CAPTCHA, then the rate limits. The booking rules themselves, including the duplicate rule, stay in
 * BookingService. The honeypot and the fill time fail as BOOKING_FAILED, which tells a bot nothing.
 */
class SpamGuard {

	/**
	 * Honeypot or fill time: refused without saying why.
	 */
	const BOOKING_FAILED = 'booking_failed';

	/**
	 * The fill-time token is older than a page's session.
	 */
	const SESSION_EXPIRED = 'session_expired';

	const CAPTCHA_FAILED      = 'captcha_failed';
	const CAPTCHA_UNREACHABLE = 'captcha_unreachable';
	const RATE_LIMITED        = 'rate_limited';

	/**
	 * Fill-time tokens.
	 *
	 * @var FormToken
	 */
	private $tokens;

	/**
	 * Rate limits.
	 *
	 * @var RateLimiter
	 */
	private $limits;

	/**
	 * Optional CAPTCHA.
	 *
	 * @var Captcha
	 */
	private $captcha;

	/**
	 * Constructor.
	 *
	 * @param FormToken   $tokens  Fill-time tokens.
	 * @param RateLimiter $limits  Rate limits.
	 * @param Captcha     $captcha Optional CAPTCHA; off by default.
	 */
	public function __construct( FormToken $tokens, RateLimiter $limits, Captcha $captcha ) {
		$this->tokens  = $tokens;
		$this->limits  = $limits;
		$this->captcha = $captcha;
	}

	/**
	 * A fill-time token for the widget to send back.
	 *
	 * @param int $now Unix time.
	 * @return string
	 */
	public function form_token( int $now ): string {
		return $this->tokens->issue( $now );
	}

	/**
	 * The optional CAPTCHA.
	 *
	 * @return Captcha
	 */
	public function captcha(): Captcha {
		return $this->captcha;
	}

	/**
	 * Checks a booking before it is made.
	 *
	 * @param array<string, mixed> $submission `website` (the honeypot), `form_token`, `captcha_token` and `email`.
	 * @param string               $ip         Visitor's IP address, or empty.
	 * @param int                  $now        Unix time.
	 * @return string|null Null when it may go ahead, otherwise one of the reason constants.
	 */
	public function check( array $submission, string $ip, int $now ): ?string {
		if ( '' !== trim( (string) ( $submission['website'] ?? '' ) ) ) {
			return self::BOOKING_FAILED;
		}

		switch ( $this->tokens->check( $submission['form_token'] ?? null, $now ) ) {
			case FormToken::OK:
				break;
			case FormToken::EXPIRED:
				return self::SESSION_EXPIRED;
			default:
				return self::BOOKING_FAILED;
		}

		switch ( $this->captcha->verify( $submission['captcha_token'] ?? null, $ip ) ) {
			case Captcha::OK:
				break;
			case Captcha::UNREACHABLE:
				return self::CAPTCHA_UNREACHABLE;
			default:
				return self::CAPTCHA_FAILED;
		}

		if ( ! $this->limits->allows( $ip, (string) ( $submission['email'] ?? '' ), $now ) ) {
			return self::RATE_LIMITED;
		}

		return null;
	}

	/**
	 * Counts a booking that was made towards the rate limits.
	 *
	 * @param string $ip    Visitor's IP address, or empty.
	 * @param string $email Email the booking was made with.
	 * @param int    $now   Unix time.
	 * @return void
	 */
	public function record( string $ip, string $email, int $now ): void {
		$this->limits->record( $ip, $email, $now );
	}
}
