<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\Contract;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Front\Helpers;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * The settings the site has of its own (how it reaches its grid, where its helpers are, who manages): the form the contract of
 * the engine describes for every site (`x-admin.site`), section by section where the contract places them. The plugin only
 * keeps the values, in its options.
 */
final class OwnSettings {

	/** The option each plain field of the form is kept in. */
	private const KEPT = array(
		'engine'     => 'engine',
		'loginUri'   => 'login',
		'apiUrl'     => 'api_url',
		'grid'       => 'grid',
		'helpersUrl' => 'helpers_url',
		'adminLevel' => 'admin_level',
		'sendMail'   => 'send_mail',
		'loginPage'  => 'login_page',
		'confirmEmail' => 'confirm_email',
		'hypergridExamples' => 'hypergrid_examples',
		'hypergridCount' => 'hypergrid_count',
	);

	/** The option each part of the database is kept in. */
	private const DATABASE = array(
		'host'     => 'db_host',
		'port'     => 'db_port',
		'database' => 'db_name',
		'user'     => 'db_user',
	);

	/** The name the fields are posted under. */
	private const POSTED = Fields::POSTED . '_site';

	/** The address of the page that connects the site. */
	public static function url(): string {
		return Layout::url(
			array(
				'kind'    => 'site',
				'section' => 'connection',
			)
		);
	}

	/**
	 * The values of the form, from the options of the plugin.
	 *
	 * @return array<string,mixed>
	 */
	public static function values(): array {
		$settings = Connection::get()->settings();
		$secrets  = (array) get_option( Connection::SECRETS, array() );
		$values   = array(
			'apiKey'   => (string) ( $secrets['api_key'] ?? '' ),
			'database' => array( 'password' => (string) ( $secrets['db_password'] ?? '' ) ),
		);
		foreach ( self::KEPT as $field => $option ) {
			$values[ $field ] = $settings[ $option ] ?? null;
		}
		foreach ( self::DATABASE as $part => $option ) {
			$values['database'][ $part ] = (string) ( $settings[ $option ] ?? '' );
		}

		return $values;
	}

	/**
	 * A section of the form, for the visitor; null when the contract describes none.
	 *
	 * @return ?array<string,mixed>
	 */
	public static function described( string $section ): ?array {
		$form = Connection::get()->contract()->siteFormOf();
		if ( null === $form ) {
			return null;
		}
		$form = Contract::sections( $form, array( $section ) );
		foreach ( $form['fields'] as $at => $field ) {
			// The address of the helpers the site uses without one: its own
			if ( 'helpersUrl' === $field['name'] ) {
				$form['fields'][ $at ] = array( 'default' => home_url( '/' . Helpers::slug() . '/' ) ) + array_diff_key( $field, array( 'example' => 1 ) );
			}
		}

		return $form;
	}

	/** The view of a section; null when the contract describes none. */
	public static function view( string $section ): ?FormView {
		$form = self::described( $section );

		return null === $form ? null : FormView::of( $form, self::values(), Access::uuid(), Access::manager(), Access::level() );
	}

	/**
	 * The settings a posted section gives, by option, and its secrets: each value cleaned by the type of its field.
	 *
	 * @param list<array<string,mixed>> $fields the fields of the section
	 * @param array<string,mixed>       $posted
	 * @return array{array<string,mixed>, array<string,string>}
	 */
	public static function taken( array $fields, array $posted ): array {
		$settings = array();
		$secrets  = array();
		foreach ( $fields as $field ) {
			$name  = (string) $field['name'];
			$value = $posted[ $name ] ?? null;
			if ( 'database' === $name ) {
				foreach ( self::DATABASE as $part => $option ) {
					$said                = trim( (string) ( $value[ $part ] ?? '' ) );
					$settings[ $option ] = 'port' === $part ? (string) preg_replace( '/\D/', '', $said ) : sanitize_text_field( $said );
				}
				isset( $value['password'] ) && $secrets['db_password'] = (string) $value['password'];
			} elseif ( 'apiKey' === $name ) {
				null === $value || $secrets['api_key'] = trim( (string) $value );
			} elseif ( isset( self::KEPT[ $name ] ) && ! empty( $field['multiple'] ) ) {
				// A list, a line each
				$lines                           = is_array( $value ) ? $value : (array) preg_split( '/\R/', (string) $value );
				$settings[ self::KEPT[ $name ] ] = array_values( array_filter( array_map( static fn ( $line ): string => sanitize_text_field( is_scalar( $line ) ? (string) $line : '' ), $lines ), static fn ( string $line ): bool => '' !== $line ) );
			} elseif ( isset( self::KEPT[ $name ] ) ) {
				$said                             = is_scalar( $value ) ? trim( (string) $value ) : '';
				$settings[ self::KEPT[ $name ] ] = match ( (string) ( $field['type'] ?? '' ) ) {
					'boolean' => '1' === $said,
					'integer' => max( (int) ( $field['minimum'] ?? PHP_INT_MIN ), min( (int) ( $field['maximum'] ?? PHP_INT_MAX ), (int) ( '' === $said ? ( $field['default'] ?? 0 ) : $said ) ) ),
					'url', 'page' => esc_url_raw( $said ),
					'select'  => isset( $field['options'][ $said ] ) ? $said : (string) ( Connection::get()->settings()[ self::KEPT[ $name ] ] ?? '' ),
					default   => sanitize_text_field( $said ),
				};
			}
		}

		return array( $settings, $secrets );
	}

	/** Saves a section from what is posted (the nonce checked by the page), the other settings kept. */
	public static function save( string $section ): void {
		$view = self::view( $section );
		if ( null === $view ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by the page, cleaned by taken()
		[ $settings, $secrets ] = self::taken( $view->fields, (array) wp_unslash( $_POST[ self::POSTED ] ?? array() ) );
		update_option( Connection::OPTION, $settings + Connection::get()->settings() );
		update_option( Connection::SECRETS, $secrets + (array) get_option( Connection::SECRETS, array() ), false );
		Connection::reset();
		'connection' === $section && self::connected();
	}

	/** Says the grid the site is connected to, once: after its connection was saved. A failure is said by its page (check()). */
	public static function connected(): void {
		$connection = Connection::get();
		if ( ! $connection->configured() ) {
			return;
		}
		try {
			$engine = $connection->engine();
			Notices::add( 'success', Texts::t( 'site_connected', array( $engine->gridName(), $engine->loginUri() ) ) );
		} catch ( \Throwable ) {
			return;
		}
	}

	/**
	 * What is wrong with the connection of the site, said on its page each time it is shown: a connection that works is said
	 * once, when it has just been saved (connected()), never as a standing notice.
	 */
	public static function check(): void {
		$connection = Connection::get();
		$settings   = $connection->settings();
		if ( 'bundled' === $settings['engine'] && ! Connection::bundles() ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html__( 'The built-in engine is missing. Install the plugin from its release zip.', 'w4os' ) );
		}
		if ( 'bundled' === $settings['engine'] && ! extension_loaded( 'pdo_mysql' ) ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::t( 'site_needs_pdo_mysql' ) ) );
		}
		if ( ! $connection->configured() ) {
			return;
		}
		try {
			$connection->engine()->gridName();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
		} catch ( \Throwable $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( $e->getMessage() ) );
		}
	}
}
