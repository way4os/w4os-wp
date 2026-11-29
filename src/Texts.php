<?php

namespace W4OS\WP;

use W4OS\Engine\I18n\Catalog;

/**
 * The texts of the engine (its catalog: labels of lists and forms, notices, errors) in the language of the page. The few texts that
 * are the plugin's own go through WordPress (`__()`, text domain `w4os`).
 */
final class Texts {

	/** @var array<string,array<string,string>> the texts read, by locale */
	private static array $read = array();

	/** The locale of the page, as WordPress has it (fr_FR). */
	public static function locale(): string {
		return function_exists( 'determine_locale' ) ? (string) determine_locale() : 'en_US';
	}

	/** The language of the page as the engine and the helpers take it (en, fr-FR, pt-BR). */
	public static function language(): string {
		return str_replace( '_', '-', Catalog::locale( self::locale() ) );
	}

	/**
	 * The text of a key of the catalog, its values put in its %s; in English when the language has none, the key itself for an
	 * unknown one.
	 *
	 * @param list<scalar> $vars
	 */
	public static function t( string $key, array $vars = array() ): string {
		$key    = (string) preg_replace( '/^w4os\./', '', $key );
		$locale = self::locale();
		self::$read[ $locale ] ??= Catalog::messages( $locale );
		$text = self::$read[ $locale ][ $key ] ?? Catalog::MESSAGES[ $key ] ?? $key;
		if ( array() === $vars ) {
			return $text;
		}
		try {
			return vsprintf( $text, array_values( $vars ) );
		} catch ( \ValueError ) {
			return $text;
		}
	}

	/** Whether the catalog has a key. */
	public static function has( string $key ): bool {
		return isset( Catalog::MESSAGES[ $key ] );
	}

	/** A text that counts (%d regions), in the form its number takes in the language of the page. */
	public static function count( string $key, int $n ): string {
		return sprintf( str_replace( '%d', '%s', Catalog::plural( self::locale(), $key, $n ) ), number_format_i18n( $n ) );
	}

	/**
	 * A notice of the engine (what it did, what is left to do): its text in the catalog (`notice_<code>`, its {params} put in),
	 * else its English detail.
	 *
	 * @param string|array{code?: string, params?: array<string,scalar>, detail?: string} $notice
	 */
	public static function notice( string|array $notice ): string {
		if ( is_string( $notice ) ) {
			return $notice;
		}
		$key = 'notice_' . str_replace( '-', '_', (string) ( $notice['code'] ?? '' ) );
		if ( ! isset( $notice['code'] ) || ! self::has( $key ) ) {
			return (string) ( $notice['detail'] ?? ( $notice['code'] ?? '' ) );
		}
		$params = (array) ( $notice['params'] ?? array() );

		return strtr( self::t( $key ), (array) array_combine( array_map( static fn ( $name ) => '{' . $name . '}', array_keys( $params ) ), array_map( 'strval', array_values( $params ) ) ) );
	}

	/**
	 * What a refusal of the engine says in the language of the page: the text of its code; its own words (in English) for a code
	 * that tells nothing of its own, or when it did not answer.
	 */
	public static function error( \W4OS\Engine\Client\EngineException $e ): string {
		$key = Catalog::errorKey( $e->problemCode, isset( $e->problem['resource'] ) ? (string) $e->problem['resource'] : null );

		return $e->answered() && self::has( $key ) && ! in_array( $e->problemCode, array( 'invalid-request', 'internal-error' ), true ) ? self::t( $key ) : $e->getMessage();
	}
}
