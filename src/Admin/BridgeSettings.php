<?php

namespace W4OS\WP\Admin;

use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Front\SitePages;
use W4OS\WP\Users\Scan;
use W4OS\WP\Users\Viewer;

/**
 * The settings WordPress has of its own (the part `bridge` of the admin layout): how avatars and accounts go together, the
 * daily check of their links, the priority of the pages of the site over the ones of WordPress. Described in the shape of the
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
					'name'               => 'accountsMode',
					'type'               => 'select',
					'widget'             => 'radio',
					'label'              => __( 'Avatars and accounts', 'w4os' ),
					'options'            => array(
						Viewer::SEPARATE => __( 'Separate', 'w4os' ),
						Viewer::LINKED   => __( 'Linked', 'w4os' ),
					),
					'optionDescriptions' => array(
						Viewer::SEPARATE => __( 'Avatars sign in without a WordPress account. A WordPress account can own avatars when linked.', 'w4os' ),
						Viewer::LINKED   => __( 'Each avatar that signs in gets a WordPress account, as in w4os 2.x. An account can own several avatars.', 'w4os' ),
					),
					'default'            => Viewer::SEPARATE,
					'access'             => $access,
				),
				array(
					'group'       => 'wordpress',
					'name'        => 'syncDaily',
					'type'        => 'boolean',
					'widget'      => 'switch',
					'label'       => __( 'Synchronize links automatically, once a day', 'w4os' ),
					'description' => array( __( 'Otherwise links are checked and synchronized from the Diagnostics page.', 'w4os' ) ),
					'default'     => false,
					'access'      => $access,
				),
				array(
					'group'       => 'wordpress',
					'name'        => 'pagesPriority',
					'type'        => 'integer',
					'label'       => __( 'Pages priority', 'w4os' ),
					'description' => array( __( 'The login, registration and profile pages replace the ones of WordPress at this filter priority. Raise it when another plugin sets its own pages and these should win; lower it to let the other plugin win.', 'w4os' ) ),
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
			'accountsMode'  => Viewer::mode(),
			'syncDaily'     => Scan::auto(),
			'pagesPriority' => SitePages::priority(),
		);
	}

	public static function view(): FormView {
		return FormView::of( self::form(), self::values(), Access::uuid(), Access::manager(), Access::level() );
	}

	/**
	 * What is posted, as the site keeps it: a mode that is one of the two, a priority within its bounds.
	 *
	 * @param array<string,mixed> $posted
	 * @return array{accountsMode: string, syncDaily: bool, pagesPriority: int}
	 */
	public static function taken( array $posted ): array {
		return array(
			'accountsMode'  => Viewer::LINKED === ( $posted['accountsMode'] ?? '' ) ? Viewer::LINKED : Viewer::SEPARATE,
			'syncDaily'     => in_array( $posted['syncDaily'] ?? '', array( '1', 1, true, 'on' ), true ),
			'pagesPriority' => max( 1, min( 9999, (int) ( $posted['pagesPriority'] ?? 10 ) ?: 10 ) ),
		);
	}

	/** Saves what the form of the page posted for these settings (the nonce checked by the page). */
	public static function save(): void {
		if ( ! Access::manager() || ! isset( $_POST[ Fields::POSTED . '_' . self::SCOPE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the page
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by the page, cleaned by taken()
		$taken = self::taken( (array) wp_unslash( $_POST[ Fields::POSTED . '_' . self::SCOPE ] ) );
		update_option( Viewer::OPTION, $taken['accountsMode'] );
		update_option( Scan::AUTO, $taken['syncDaily'] );
		update_option( SitePages::PRIORITY, $taken['pagesPriority'] );
		Scan::schedule();
	}
}
