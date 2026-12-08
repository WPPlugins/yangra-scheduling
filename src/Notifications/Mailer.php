<?php
/**
 * Sends emails with wp_mail().
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use Yangra\Scheduling\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an Email through wp_mail(), so SMTP and mail-service plugins deliver it. The sender from Settings is set
 * on these emails only, never site-wide.
 */
class Mailer {

	/**
	 * Name the iCalendar attachment has in the visitor's mail app.
	 */
	const ICS_FILENAME = 'booking.ics';

	/**
	 * Files that keep the temporary folder from being served, written before any attachment. get_temp_dir() can
	 * fall back to a folder under the web root (wp-content), so the folder denies direct access.
	 */
	const GUARD_FILES = array(
		'.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
		'index.php' => "<?php\n// Silence is golden.\n",
	);

	/**
	 * Sends one email. Attachments are written to temporary files, which every wp_mail() replacement can read,
	 * in a new folder that denies direct access, and removed afterwards with the folder.
	 *
	 * @param Email $email Email.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function send( Email $email ): bool {
		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			sprintf( 'From: %s <%s>', self::header_text( Settings::sender_name() ), Settings::sender_email() ),
		);
		if ( '' !== $email->reply_to() ) {
			$headers[] = 'Reply-To: ' . $email->reply_to();
		}

		$files = $email->files();
		if ( '' !== $email->ics() ) {
			$files = array( self::ICS_FILENAME => $email->ics() ) + $files;
		}

		$folder      = array() === $files ? '' : $this->temporary_folder();
		$attachments = array();
		foreach ( '' === $folder ? array() : $files as $name => $contents ) {
			$name = sanitize_file_name( (string) $name );
			if ( isset( self::GUARD_FILES[ $name ] ) ) {
				continue;
			}
			$file = $folder . '/' . $name;
			if ( false !== file_put_contents( $file, $contents ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file in our own protected folder.
				$attachments[] = $file;
			}
		}

		try {
			return wp_mail( $email->to(), self::header_text( $email->subject() ), $email->body(), $headers, $attachments );
		} finally {
			foreach ( $attachments as $file ) {
				wp_delete_file( $file );
			}
			if ( '' !== $folder ) {
				self::remove_folder( $folder );
			}
		}
	}

	/**
	 * A new, empty folder for one email's attachments, so the files can keep friendly names. It holds the guard
	 * files first; without the deny rule the folder is removed and no attachment is written.
	 *
	 * @return string Path, or empty when none could be made.
	 */
	private function temporary_folder(): string {
		$folder = trailingslashit( get_temp_dir() ) . 'yangra-scheduling-' . wp_generate_password( 24, false );
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}

		foreach ( self::GUARD_FILES as $name => $contents ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A guard file in our own temporary folder.
			if ( false === file_put_contents( $folder . '/' . $name, $contents ) && '.htaccess' === $name ) {
				self::remove_folder( $folder );
				return '';
			}
		}

		return $folder;
	}

	/**
	 * Removes the temporary folder's guard files and the folder. Best effort: it only ever holds our own files.
	 *
	 * @param string $folder Path.
	 */
	private static function remove_folder( string $folder ): void {
		foreach ( array_keys( self::GUARD_FILES ) as $name ) {
			if ( file_exists( $folder . '/' . $name ) ) {
				wp_delete_file( $folder . '/' . $name );
			}
		}
		@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best effort; the folder is empty and temporary.
	}

	/**
	 * Text safe for a mail header: one line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function header_text( string $text ): string {
		return trim( (string) preg_replace( '/[\r\n]+/', ' ', $text ) );
	}
}
