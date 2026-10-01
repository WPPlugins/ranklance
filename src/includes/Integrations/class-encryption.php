<?php
/**
 * Credential encryption and decryption using libsodium.
 *
 * Provides authenticated encryption for API tokens, refresh tokens,
 * and other secrets stored in the ranklance_integrations table.
 * Uses sodium_crypto_secretbox() with a key derived from WordPress
 * AUTH_KEY and SECURE_AUTH_SALT constants.
 *
 * @package Ranklance\Integrations
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Encryption
 *
 * Wraps libsodium's authenticated symmetric encryption for storing
 * integration credentials at rest. Keys are derived from WordPress
 * salt constants so they are unique per installation.
 *
 * @since 1.0.0
 */
class Encryption {

	/**
	 * Encrypts a plaintext string using sodium_crypto_secretbox.
	 *
	 * Returns a base64-encoded string containing the nonce prepended
	 * to the ciphertext. Returns false if sodium is not available or
	 * encryption fails.
	 *
	 * @since 1.0.0
	 *
	 * @param string $plaintext The value to encrypt.
	 * @return string|false Base64-encoded nonce+ciphertext, or false on failure.
	 */
	public static function encrypt( string $plaintext ) {
		if ( ! self::is_available() ) {
			return false;
		}

		$key   = self::derive_key();
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$ciphertext = sodium_crypto_secretbox( $plaintext, $nonce, $key );
		} catch ( \SodiumException $e ) {
			return false;
		}

		// Prepend the nonce so we can recover it at decryption time.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required for binary-safe storage.
		return base64_encode( $nonce . $ciphertext );
	}

	/**
	 * Decrypts a base64-encoded nonce+ciphertext string.
	 *
	 * Returns the original plaintext or false if decryption fails
	 * (wrong key, tampered data, or sodium not available).
	 *
	 * @since 1.0.0
	 *
	 * @param string $encoded Base64-encoded nonce+ciphertext from encrypt().
	 * @return string|false The decrypted plaintext, or false on failure.
	 */
	public static function decrypt( string $encoded ) {
		if ( ! self::is_available() ) {
			return false;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required for binary-safe retrieval.
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded ) {
			return false;
		}

		$nonce_length = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

		if ( strlen( $decoded ) < $nonce_length ) {
			return false;
		}

		$nonce      = substr( $decoded, 0, $nonce_length );
		$ciphertext = substr( $decoded, $nonce_length );
		$key        = self::derive_key();

		try {
			$plaintext = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
		} catch ( \SodiumException $e ) {
			return false;
		}

		return $plaintext;
	}

	/**
	 * Checks whether libsodium is available.
	 *
	 * PHP 7.2+ bundles libsodium by default. This check is a safety
	 * net for edge-case hosting environments that disable the extension.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if sodium functions are available.
	 */
	public static function is_available(): bool {
		return function_exists( 'sodium_crypto_secretbox' );
	}

	/**
	 * Derives a 32-byte encryption key from WordPress salt constants.
	 *
	 * Combines AUTH_KEY and SECURE_AUTH_SALT, then hashes with SHA-256
	 * to produce a fixed-length key suitable for secretbox.
	 *
	 * @since 1.0.0
	 *
	 * @return string 32-byte binary key.
	 */
	private static function derive_key(): string {
		$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : 'ranklance-fallback-auth' )
			. ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : 'ranklance-fallback-salt' );

		return hash( 'sha256', $material, true );
	}
}
