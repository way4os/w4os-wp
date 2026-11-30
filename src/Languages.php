<?php

namespace W4OS\WP;

/**
 * The languages of a site that has several, through the filters the multilingual plugins share (the public API of WPML, which
 * Polylang answers too): which page is the translation of which, in which language a visitor reads. A site with no such plugin
 * has one language: every page is its own translation, nothing changes.
 */
final class Languages {

	/** @return list<string> the codes of the languages of the site, none for a site of one language */
	public static function codes(): array {
		if ( ! has_filter( 'wpml_active_languages' ) ) {
			return array();
		}
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );

		return is_array( $languages ) ? array_map( 'strval', array_keys( $languages ) ) : array();
	}

	/** Whether the site has several languages. */
	public static function several(): bool {
		return count( self::codes() ) > 1;
	}

	/** The language of the site by default, '' for a site of one language. */
	public static function original(): string {
		$code = has_filter( 'wpml_default_language' ) ? apply_filters( 'wpml_default_language', null ) : '';

		return is_string( $code ) ? $code : '';
	}

	/**
	 * The language being read: the one of the visitor on the site, the one a manager filters the admin on; '' for all of them
	 * or for a site of one language.
	 */
	public static function current(): string {
		$code = has_filter( 'wpml_current_language' ) ? apply_filters( 'wpml_current_language', null ) : '';

		return is_string( $code ) && in_array( $code, self::codes(), true ) ? $code : '';
	}

	/** The language of a page, '' when it has none. */
	public static function of( int $page ): string {
		$details = has_filter( 'wpml_post_language_details' ) ? apply_filters( 'wpml_post_language_details', null, $page ) : null;

		return is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
	}

	/** The translation of a page in a language: its id, 0 when it has none (or for a site of one language). */
	public static function in( int $page, string $language ): int {
		if ( $page <= 0 || '' === $language || ! has_filter( 'wpml_object_id' ) ) {
			return 0;
		}

		return (int) apply_filters( 'wpml_object_id', $page, (string) ( get_post_type( $page ) ?: 'page' ), false, $language );
	}

	/** The page a visitor is shown for a page: its translation in the language being read, else itself. */
	public static function shown( int $page ): int {
		$language = is_admin() ? '' : self::current();

		return self::in( $page, $language ) ?: $page;
	}

	/** The address a visitor is sent to for an address of the site: the same page in the language being read; else as it is. */
	public static function url( string $url ): string {
		if ( '' === $url || is_admin() || ! self::several() ) {
			return $url;
		}
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$page  = self::page( (string) strtok( $url, '?' ) );
		$shown = $page > 0 ? self::shown( $page ) : 0;
		if ( $shown <= 0 || $shown === $page ) {
			return $url;
		}
		$address = (string) get_permalink( $shown );

		return '' === $query ? $address : $address . ( str_contains( $address, '?' ) ? '&' : '?' ) . $query;
	}

	/**
	 * The page of the site an address is of, 0 when it is none: found by its path, whatever the language being read (the
	 * multilingual plugins narrow the queries of WordPress to that language), else as WordPress finds it.
	 */
	public static function page( string $url ): int {
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( (string) wp_parse_url( $url, PHP_URL_HOST ) !== (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) {
			return 0;
		}
		$path  = trim( str_starts_with( $path, $home ) ? substr( $path, strlen( $home ) ) : $path, '/' );
		$found = '' === $path ? null : get_page_by_path( $path );

		return null !== $found ? (int) $found->ID : (int) url_to_postid( $url );
	}

	/**
	 * The page that stands for a page and its translations in a list: the one in the language asked, else in the language of
	 * the site by default, else the first of its languages that has it.
	 */
	public static function standing( int $page, string $language ): int {
		foreach ( array_unique( array( $language, self::original(), ...self::codes() ) ) as $code ) {
			$found = self::in( $page, (string) $code );
			if ( $found > 0 ) {
				return $found;
			}
		}

		return $page;
	}

	/**
	 * Pages with one of each and its translations (standing()), in the order they came; all of them for a site of one language.
	 *
	 * @param list<int> $pages their ids
	 * @return list<int>
	 */
	public static function grouped( array $pages, string $language ): array {
		if ( ! self::several() ) {
			return array_values( $pages );
		}
		$kept = array();
		foreach ( $pages as $page ) {
			$kept[ self::standing( (int) $page, $language ) ] = true;
		}

		return array_keys( $kept );
	}
}
