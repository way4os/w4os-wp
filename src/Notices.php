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
	public static function add( string $level, string $text, bool $html = false ): void {
		$notice = array(
			'level' => in_array( $level, array( 'success', 'info', 'warning', 'error' ), true ) ? $level : 'info',
			'text'  => $text,
			'html'  => $html,
		);
		'' === trim( $text ) || in_array( $notice, self::$notices, true ) || self::$notices[] = $notice;
	}

	/** The notices as HTML, then forgotten. */
	public static function take(): string {
		$html = '';
		foreach ( self::$notices as $notice ) {
			$html .= sprintf(
				'<div class="notice notice-%1$s w4os-notice w4os-notice-%1$s" role="%2$s"><p>%3$s</p></div>',
				esc_attr( $notice['level'] ),
				'error' === $notice['level'] ? 'alert' : 'status',
				$notice['html'] ? wp_kses_post( $notice['text'] ) : esc_html( $notice['text'] )
			);
		}
		self::$notices = array();

		return $html;
	}

	/** Keeps the notices for the next page of the user (after a redirect). */
	public static function keep(): void {
		array() === self::$notices || set_transient( 'w4os_notices_' . get_current_user_id(), self::$notices, 60 );
		self::$notices = array();
	}

	/** Takes back the notices kept before a redirect. */
	public static function restore(): void {
		$key  = 'w4os_notices_' . get_current_user_id();
		$kept = get_transient( $key );
		if ( is_array( $kept ) ) {
			delete_transient( $key );
			self::$notices = array( ...$kept, ...self::$notices );
		}
	}
}
