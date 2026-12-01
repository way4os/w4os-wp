<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Front\SitePages;
use W4OS\WP\Notices;
use W4OS\WP\Texts;
use W4OS\WP\Users\Links;
use W4OS\WP\Users\Scan;
use W4OS\WP\Users\Viewer;

/**
 * What is WordPress's own about the avatars: how they go with the users of the site (a setting, with the settings of the
 * avatars) and the check of their links (a report, with the diagnostics), which a manager runs and applies.
 */
final class AccountsPanel {

	private const NONCE = 'w4os-accounts';

	/** How many rows of each list of the report are shown. */
	private const SHOWN = 100;

	/** Does what the forms of the panel post (their nonce checked), then comes back to the page. */
	public static function act(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_accounts'] ) || ! Access::manager() ) {
			return;
		}
		check_admin_referer( self::NONCE );
		$asked = sanitize_key( wp_unslash( $_POST['w4os_accounts'] ) );
		try {
			if ( 'check' === $asked ) {
				Scan::run();
			} elseif ( 'sync' === $asked ) {
				$done = Scan::apply( Scan::run() );
				Scan::run();
				/* translators: 1: number of avatars linked, 2: number of links to avatars not found, kept */
				Notices::add( 'success', sprintf( __( 'Links synchronized: %1$d added. %2$d links to avatars not found on the grid are kept; remove them one by one below if they are really gone.', 'w4os' ), $done['linked'], $done['missing'] ) );
			} elseif ( 'release' === $asked && isset( $_POST['w4os_release'] ) ) {
				$uuid = Links::uuid( sanitize_text_field( wp_unslash( $_POST['w4os_release'] ) ) );
				$name = self::avatarName( $uuid );
				if ( Scan::release( $uuid ) ) {
					Scan::run();
					/* translators: %s: the name or UUID of an avatar */
					Notices::add( 'success', sprintf( __( 'Link to %s removed.', 'w4os' ), $name ) );
				} else {
					/* translators: %s: the name or UUID of an avatar */
					Notices::add( 'warning', sprintf( __( 'Link to %s kept: the grid still has this avatar, or could not say.', 'w4os' ), $name ) );
				}
			}
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/** The name an avatar had (kept by w4os 2.x with its owner), else its UUID. */
	private static function avatarName( string $uuid ): string {
		$owner = Links::owner( $uuid );
		$name  = null === $owner ? '' : trim( (string) get_user_meta( $owner, 'w4os_firstname', true ) . ' ' . (string) get_user_meta( $owner, 'w4os_lastname', true ) );

		return '' !== $name ? $name : $uuid;
	}

	/** The button that takes back the link to one avatar, in a form of its own. */
	private static function releaseButton( string $uuid ): string {
		return '<form method="post" class="w4os-accounts-release">' . wp_nonce_field( self::NONCE, '_wpnonce', true, false )
			. '<input type="hidden" name="w4os_release" value="' . esc_attr( $uuid ) . '">'
			. '<button class="button" name="w4os_accounts" value="release">' . esc_html__( 'Remove this link', 'w4os' ) . '</button></form>';
	}

	/** A user of the site, as a link to its account. */
	private static function user( int $id ): string {
		$user = get_user_by( 'id', $id );

		return $user instanceof \WP_User ? sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_user_link( $id ) ), esc_html( $user->user_login ) ) : esc_html( '#' . $id );
	}

	/**
	 * A list of the report, folded, its count in its title.
	 *
	 * @param list<string>       $heads
	 * @param list<list<string>> $rows  cells, already escaped
	 */
	private static function listed( string $title, array $heads, array $rows ): void {
		if ( array() === $rows ) {
			return;
		}
		printf( '<details class="w4os-report"><summary><span class="w4os-report-title">%s</span> <span class="w4os-indicator w4os-tone-warning">%s</span></summary><table class="widefat striped w4os-health"><thead><tr>', esc_html( $title ), esc_html( number_format_i18n( count( $rows ) ) ) );
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, self::SHOWN ) as $row ) {
			echo '<tr><td>' . implode( '</td><td>', $row ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells escaped by the caller
		}
		echo '</tbody></table></details>';
	}

	/** The report of the check, shown with the diagnostics. */
	public static function report(): void {
		$found = Scan::last();
		echo '<h2 class="title">' . esc_html__( 'WordPress accounts', 'w4os' ) . '</h2><form method="post" class="w4os-accounts-report">';
		wp_nonce_field( self::NONCE );
		$pending = null === $found ? 0 : count( $found['proposed'] ) + count( $found['missing'] );
		echo '<p class="w4os-health-summary">';
		if ( null === $found ) {
			echo '<span class="description">' . esc_html__( 'Links between accounts and avatars have not been checked yet.', 'w4os' ) . '</span> ';
		} else {
			printf(
				'<span class="w4os-indicator w4os-tone-%s">%s</span> <span class="description">%s</span> ',
				0 === $pending ? 'ok' : 'warning',
				/* translators: 1: avatars on the grid, 2: avatars owned by an account, 3: avatars without account */
				esc_html( sprintf( __( '%1$s avatars: %2$s linked to an account, %3$s without account', 'w4os' ), number_format_i18n( $found['avatars'] ), number_format_i18n( $found['owned'] ), number_format_i18n( $found['free'] ) ) ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $found['at'] ) )
			);
		}
		echo '<button class="button" name="w4os_accounts" value="check">' . esc_html( Texts::t( 'admin_health_check' ) ) . '</button>';
		0 === $pending || print( ' <button class="button button-primary" name="w4os_accounts" value="sync">' . esc_html__( 'Synchronize', 'w4os' ) . '</button>' );
		echo '</p></form>';
		if ( null === $found ) {
			return;
		}
		self::listed(
			__( 'Avatars to link, by email', 'w4os' ),
			array( __( 'Avatar', 'w4os' ), __( 'Email', 'w4os' ), __( 'Account', 'w4os' ) ),
			array_map( static fn ( array $row ): array => array( esc_html( (string) $row['name'] ), esc_html( (string) $row['email'] ), self::user( (int) $row['user'] ) ), $found['proposed'] )
		);
		self::listed(
			__( 'Links to avatars not found on the grid (kept until removed one by one)', 'w4os' ),
			array( __( 'Avatar', 'w4os' ), __( 'Avatar UUID', 'w4os' ), __( 'Account', 'w4os' ), '' ),
			array_map( static fn ( array $row ): array => array( esc_html( self::avatarName( (string) $row['uuid'] ) ), '<code>' . esc_html( (string) $row['uuid'] ) . '</code>', self::user( (int) $row['user'] ), self::releaseButton( (string) $row['uuid'] ) ), $found['missing'] )
		);
		self::listed(
			__( 'Avatars claimed by a second account in w4os 2.x', 'w4os' ),
			array( __( 'Avatar UUID', 'w4os' ), __( 'Account', 'w4os' ), __( 'Owner', 'w4os' ) ),
			array_map( static fn ( array $row ): array => array( '<code>' . esc_html( (string) $row['uuid'] ) . '</code>', self::user( (int) $row['user'] ), self::user( (int) $row['owner'] ) ), $found['claimed'] )
		);
	}
}
