<?php
/**
 * Authenticated encryption for short secrets at rest.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts a short secret so it can wait in the database, such as a manage token in a queued email job's
 * arguments, without the database alone revealing it. The key comes from a site secret kept in wp-config.php,
 * never in the database. Uses libsodium's secretbox; WordPress ships a fallback for PHP without the extension.
 */
final class Sealer {

	/**
	 * Encryption key, derived from the secret.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Constructor.
	 *
	 * @param string $secret Site secret, such as `wp_salt( 'auth' )`.
	 */
	public function __construct( string $secret ) {
		$this->key = sodium_crypto_generichash( 'yangra-scheduling-sealer|' . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypts a secret.
	 *
	 * @param string $plain Secret.
	 * @return string URL-safe base64 of nonce and ciphertext.
	 */
	public function seal( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return sodium_bin2base64( $nonce . sodium_crypto_secretbox( $plain, $nonce, $this->key ), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}

	/**
	 * Decrypts what seal() made.
	 *
	 * @param string $sealed From seal().
	 * @return string|null Null when it was not sealed with this secret, or was changed.
	 */
	public function open( string $sealed ): ?string {
		try {
			$raw = sodium_base642bin( $sealed, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
		} catch ( \SodiumException $e ) {
			return null;
		}

		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$this->key
		);

		return false === $plain ? null : $plain;
	}
}
