<?php

namespace W4OS\WP;

/**
 * What the plugin has to tell on the page being made: in the admin as WordPress notices, on the site above the content of the page
 * (whatever the theme).
 */
final class Notices {

	/** @var list<array{level: string, text: string, html: bool}> */
	private static array $notices = array();

	/** @param string $level success, info, warning, error */
	public static function add( string $level, string $text, bool $html = false, string $after = '', string $code = '' ): void {
		$notice = array(
			'level' => in_array( $level, array( 'success', 'info', 'warning', 'error' ), true ) ? $level : 'info',
			'text'  => $text,
			'html'  => $html,
			// What the plugin itself adds under the text (a button), already escaped
			'after' => $after,
			// What it is about, for a notice the page may have from elsewhere too (a restart the engine keeps telling)
			'code'  => $code,
		);
		'' === trim( $text ) || in_array( $notice, self::$notices, true ) || self::$notices[] = $notice;
	}

	/**
	 * Forgets the notices about what the page tells by itself (their codes): told once.
	 *
	 * @param list<string> $codes
	 */
	public static function without( array $codes ): void {
		self::$notices = array_values( array_filter( self::$notices, static fn ( array $notice ): bool => '' === ( $notice['code'] ?? '' ) || ! in_array( $notice['code'], $codes, true ) ) );
	}

	/** The notices as HTML, then forgotten. */
	public static function take(): string {
		$html          = self::html();
		self::$notices = array();

		return $html;
	}

	/**
	 * The notices as HTML, kept: for the content of a page of the site, which a theme or another plugin may ask more than once
	 * before it is shown.
	 */
	public static function html(): string {
		$html = '';
		foreach ( self::$notices as $notice ) {
			$html .= sprintf(
				'<div class="notice notice-%1$s w4os-notice w4os-notice-%1$s" role="%2$s"><p>%3$s</p>%4$s</div>',
				esc_attr( $notice['level'] ),
				'error' === $notice['level'] ? 'alert' : 'status',
				$notice['html'] ? wp_kses_post( $notice['text'] ) : esc_html( $notice['text'] ),
				(string) ( $notice['after'] ?? '' )
			);
		}

		return $html;
	}

	/** The key the notices of the visitor are kept under: its user, or for a guest a token of its own in a cookie. */
	private static function key( bool $make ): ?string {
		if ( is_user_logged_in() ) {
			return 'w4os_notices_u' . get_current_user_id();
		}
		$token = isset( $_COOKIE['w4os_notices'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_COOKIE['w4os_notices'] ) ) : '';
		if ( '' === $token && $make && ! headers_sent() ) {
			$token = bin2hex( random_bytes( 16 ) );
			setcookie( 'w4os_notices', $token, time() + 300, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
		}

		return '' === $token ? null : 'w4os_notices_g' . $token;
	}

	/** Keeps the notices for the next page of the visitor (after a redirect). */
	public static function keep(): void {
		$key = array() === self::$notices ? null : self::key( true );
		null === $key || set_transient( $key, self::$notices, 300 );
		self::$notices = array();
	}

	/** Takes back the notices kept before a redirect. */
	public static function restore(): void {
		$key = self::key( false );
		if ( null === $key ) {
			return;
		}
		$kept = get_transient( $key );
		if ( is_array( $kept ) ) {
			delete_transient( $key );
			self::$notices = array( ...$kept, ...self::$notices );
		}
	}
}
