<?php
/**
 * Optional CAPTCHA.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * Cloudflare Turnstile or hCaptcha, with the site owner's own keys. Off unless the owner picks a provider and
 * gives both keys; while off, nothing is loaded and no request leaves the site.
 */
class Captcha {

	const NONE      = 'none';
	const TURNSTILE = 'turnstile';
	const HCAPTCHA  = 'hcaptcha';

	/**
	 * Every provider choice, `none` first: the default.
	 */
	const PROVIDERS = array( self::NONE, self::TURNSTILE, self::HCAPTCHA );

	const OK          = 'ok';
	const FAILED      = 'failed';
	const UNREACHABLE = 'unreachable';

	/**
	 * Each provider's browser script, in explicit-render mode, and its server-side check.
	 *
	 * The scripts are the services themselves, not offloaded copies of plugin code: both providers require
	 * loading them from their own domain and forbid bundling or proxying them. Only loaded once the owner turns
	 * a provider on with their own keys; disclosed in readme.txt under "External services".
	 */
	const ENDPOINTS = array(
		self::TURNSTILE => array(
			'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Service script, see above.
			'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Service script, see above.
		),
		self::HCAPTCHA  => array(
			'script' => 'https://js.hcaptcha.com/1/api.js?render=explicit', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Service script, see above.
			'verify' => 'https://api.hcaptcha.com/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Service script, see above.
		),
	);

	/**
	 * Provider, one of PROVIDERS.
	 *
	 * @var string
	 */
	private $provider;

	/**
	 * Site key, public.
	 *
	 * @var string
	 */
	private $site_key;

	/**
	 * Secret key, never sent to the browser.
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * Constructor.
	 *
	 * @param string $provider   One of PROVIDERS.
	 * @param string $site_key   Site key.
	 * @param string $secret_key Secret key.
	 */
	public function __construct( string $provider, string $site_key, string $secret_key ) {
		$this->provider   = $provider;
		$this->site_key   = $site_key;
		$this->secret_key = $secret_key;
	}

	/**
	 * Whether visitors must pass a challenge: a provider is chosen and both keys are set.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return isset( self::ENDPOINTS[ $this->provider ] ) && '' !== $this->site_key && '' !== $this->secret_key;
	}

	/**
	 * What the widget needs, or null when off. Never includes the secret.
	 *
	 * @return array{provider: string, siteKey: string, script: string}|null
	 */
	public function widget_config(): ?array {
		if ( ! $this->enabled() ) {
			return null;
		}

		return array(
			'provider' => $this->provider,
			'siteKey'  => $this->site_key,
			'script'   => self::ENDPOINTS[ $this->provider ]['script'],
		);
	}

	/**
	 * Asks the provider whether a challenge token is good. A missing token fails without asking.
	 *
	 * @param mixed  $token Token the widget sent.
	 * @param string $ip    Visitor's IP address, or empty.
	 * @return string OK, FAILED, or UNREACHABLE when the provider didn't answer clearly. OK when off.
	 */
	public function verify( $token, string $ip ): string {
		if ( ! $this->enabled() ) {
			return self::OK;
		}
		if ( ! is_string( $token ) || '' === trim( $token ) ) {
			return self::FAILED;
		}

		$body = array(
			'secret'   => $this->secret_key,
			'response' => $token,
		);
		if ( '' !== $ip ) {
			$body['remoteip'] = $ip;
		}
		if ( self::HCAPTCHA === $this->provider ) {
			$body['sitekey'] = $this->site_key;
		}

		$response = wp_remote_post(
			self::ENDPOINTS[ $this->provider ]['verify'],
			array(
				'timeout' => 10,
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return self::UNREACHABLE;
		}

		$answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $answer ) || ! isset( $answer['success'] ) ) {
			return self::UNREACHABLE;
		}

		return true === $answer['success'] ? self::OK : self::FAILED;
	}
}
