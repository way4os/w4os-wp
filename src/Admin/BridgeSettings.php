<?php

namespace W4OS\WP\Admin;

use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Front\SitePages;
use W4OS\WP\Users\Scan;
use W4OS\WP\Users\Viewer;

/**
 * The settings WordPress has of its own (the part `bridge` of the admin layout): how avatars and accounts are synchronized,
 * and the priority of the pages that override the ones of WordPress. Described in the shape of the
 * forms of the engine, drawn and saved with the form of the page they are on; their texts are the plugin's, WordPress means
 * nothing to another site.
 */
final class BridgeSettings {

	/** The name its fields are posted under. */
	public const SCOPE = 'bridge';

	/**
	 * The form, in the shape of a form of settings of the contract.
	 *
	 * @return array<string,mixed>
	 */
	public static function form(): array {
		$access = array( 'level' => 200 );

		return array(
			'group'  => 'wordpress',
			'groups' => array(
				array(
					'name'  => 'wordpress',
					'label' => 'WordPress',
				),
			),
			'fields' => array(
				array(
					'group'              => 'wordpress',
					'name'               => 'sync',
					'type'               => 'select',
					'widget'             => 'buttons',
					'label'              => __( 'Avatars synchronization', 'w4os' ),
					'options'            => array(
						Viewer::NONE      => __( 'None', 'w4os' ),
						Viewer::AUTOMATIC => __( 'Automatic', 'w4os' ),
						Viewer::MANUAL    => __( 'Manual', 'w4os' ),
					),
					// What happens with each choice: the one of the choice selected is shown
					'optionDescriptions' => array(
						Viewer::NONE      => __( 'Avatars sign in without a WordPress account. Nothing is synchronized.', 'w4os' ),
						Viewer::AUTOMATIC => __( 'Each avatar that signs in gets a WordPress account. Their links are checked and repaired once a day.', 'w4os' ),
						Viewer::MANUAL    => __( 'Each avatar that signs in gets a WordPress account. Their links are checked and repaired from the Diagnostics page only.', 'w4os' ),
					),
					'default'            => Viewer::NONE,
					'access'             => $access,
				),
				array(
					'group'       => 'wordpress',
					'name'        => 'overridePriority',
					'type'        => 'integer',
					'label'       => __( 'Override priority', 'w4os' ),
					'description' => array( self::priorityHelp() ),
					'minimum'     => 1,
					'maximum'     => 9999,
					'default'     => 10,
					'access'      => $access,
				),
			),
		);
	}

	/** @return array<string,mixed> the values the site has */
	public static function values(): array {
		return array(
			'sync'             => Viewer::sync(),
			'overridePriority' => SitePages::priority(),
		);
	}

	public static function view(): FormView {
		return FormView::of( self::form(), self::values(), Access::uuid(), Access::manager(), Access::level() );
	}

	/**
	 * What is posted, as the site keeps it: a synchronization that is one of the three, a priority within its bounds.
	 *
	 * @param array<string,mixed> $posted
	 * @return array{sync: string, overridePriority: int}
	 */
	public static function taken( array $posted ): array {
		return array(
			'sync'             => in_array( $posted['sync'] ?? '', array( Viewer::AUTOMATIC, Viewer::MANUAL ), true ) ? (string) $posted['sync'] : Viewer::NONE,
			'overridePriority' => max( 1, min( 9999, (int) ( $posted['overridePriority'] ?? 10 ) ?: 10 ) ),
		);
	}

	/**
	 * What the priority is for, and to which pages it applies: the ones that override the defaults of WordPress, named as their
	 * box is; said when none does now.
	 */
	public static function priorityHelp(): string {
		$box  = sprintf( \W4OS\WP\Texts::t( 'web_address_override' ), 'WordPress' );
		$on   = array_filter( SitePages::PURPOSES, array( SitePages::class, 'overrides' ) );
		/* translators: %s: the label of the box "Override WordPress defaults" */
		$help = sprintf( __( 'Applies only to the pages where “%s” is ticked: their filters run at this priority. Raise it when another plugin sets its own pages and these should win; lower it to let the other plugin win.', 'w4os' ), $box );

		return array() === $on ? $help . ' ' . __( 'No page overrides them now: it has no effect.', 'w4os' ) : $help;
	}

	/** Saves what the form of the page posted for these settings (the nonce checked by the page). */
	public static function save(): void {
		if ( ! Access::manager() || ! isset( $_POST[ Fields::POSTED . '_' . self::SCOPE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the page
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by the page, cleaned by taken()
		$taken = self::taken( (array) wp_unslash( $_POST[ Fields::POSTED . '_' . self::SCOPE ] ) );
		update_option( Viewer::OPTION, $taken['sync'] );
		update_option( SitePages::PRIORITY, $taken['overridePriority'] );
		Scan::schedule();
	}
}
