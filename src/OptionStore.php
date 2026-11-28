<?php

namespace W4OS\WP;

use W4OS\Engine\Config\SettingsStore;

/**
 * The settings the site keeps for the engine it bundles (what its settings pages change for a grid whose files it cannot write),
 * in an option of WordPress that is not loaded with every page.
 */
final class OptionStore implements SettingsStore {

	public const OPTION = 'w4os_engine_settings';

	/** @var ?array<string,array<string,string>> */
	private ?array $settings = null;

	public function all(): array {
		if ( null === $this->settings ) {
			$read           = get_option( self::OPTION, array() );
			$this->settings = is_array( $read ) ? array_map( static fn ( $section ) => array_map( 'strval', (array) $section ), $read ) : array();
		}

		return $this->settings;
	}

	public function writable(): bool {
		return true;
	}

	public function set( string $section, string $key, ?string $value ): void {
		$settings = $this->all();
		if ( null === $value ) {
			unset( $settings[ $section ][ $key ] );
		} else {
			$settings[ $section ][ $key ] = $value;
		}
		$this->settings = $settings;
		update_option( self::OPTION, $settings, false );
	}
}
