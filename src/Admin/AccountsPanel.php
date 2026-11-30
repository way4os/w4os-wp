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
			if ( 'settings' === $asked ) {
				update_option( Viewer::OPTION, Viewer::LINKED === sanitize_key( wp_unslash( $_POST['w4os_accounts_mode'] ?? '' ) ) ? Viewer::LINKED : Viewer::SEPARATE );
				update_option( Scan::AUTO, ! empty( $_POST['w4os_accounts_auto'] ) );
				update_option( SitePages::PRIORITY, max( 1, min( 9999, absint( wp_unslash( $_POST['w4os_pages_priority'] ?? 10 ) ) ) ) );
				Scan::schedule();
				Notices::add( 'success', Texts::t( 'settings_saved' ) );
			} elseif ( 'check' === $asked ) {
				Scan::run();
			} elseif ( 'sync' === $asked ) {
				$done = Scan::apply( Scan::run() );
				Scan::run();
				/* translators: 1: number of avatars linked, 2: number of links removed */
				Notices::add( 'success', sprintf( __( 'Links synchronized: %1$d added, %2$d removed.', 'w4os' ), $done['linked'], $done['removed'] ) );
			}
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/** The setting, shown with the settings of the avatars. */
	public static function settings(): void {
		echo '<form method="post" class="w4os-settings w4os-accounts"><h2 class="title">WordPress</h2>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="w4os_accounts" value="settings"><table class="form-table w4os-form" role="presentation"><tbody><tr class="w4os-row"><th scope="row">' . esc_html__( 'Avatars and accounts', 'w4os' ) . '</th><td><fieldset>';
		foreach ( array(
			Viewer::SEPARATE => array( __( 'Separate', 'w4os' ), __( 'Avatars sign in without a WordPress account. A WordPress account can own avatars when linked.', 'w4os' ) ),
			Viewer::LINKED   => array( __( 'Linked', 'w4os' ), __( 'Each avatar that signs in gets a WordPress account, as in w4os 2.x. An account can own several avatars.', 'w4os' ) ),
		) as $mode => [ $label, $help ] ) {
			printf( '<label><input type="radio" name="w4os_accounts_mode" value="%s"%s> %s</label><p class="description">%s</p>', esc_attr( $mode ), checked( Viewer::mode(), $mode, false ), esc_html( $label ), esc_html( $help ) );
		}
		echo '</fieldset></td></tr><tr class="w4os-row"><th scope="row">' . esc_html__( 'Synchronization', 'w4os' ) . '</th><td>';
		printf( '<label><input type="checkbox" name="w4os_accounts_auto" value="1"%s> %s</label><p class="description">%s</p>', checked( Scan::auto(), true, false ), esc_html__( 'Synchronize links automatically, once a day', 'w4os' ), esc_html__( 'Otherwise links are checked and synchronized from the Diagnostics page.', 'w4os' ) );
		echo '</td></tr><tr class="w4os-row"><th scope="row"><label for="w4os-pages-priority">' . esc_html__( 'Pages priority', 'w4os' ) . '</label></th><td>';
		printf( '<input type="number" class="small-text" id="w4os-pages-priority" name="w4os_pages_priority" min="1" max="9999" value="%d"><p class="description">%s</p>', (int) SitePages::priority(), esc_html__( 'The login, registration and profile pages replace the ones of WordPress at this filter priority (default 10). Raise it when another plugin sets its own pages and these should win; lower it to let the other plugin win.', 'w4os' ) );
		echo '</td></tr></tbody></table><p class="submit"><button type="submit" class="button button-primary">' . esc_html( Texts::t( 'action_save_changes' ) ) . '</button></p></form>';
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
			__( 'Links to avatars no longer on the grid', 'w4os' ),
			array( __( 'Avatar UUID', 'w4os' ), __( 'Account', 'w4os' ) ),
			array_map( static fn ( array $row ): array => array( '<code>' . esc_html( (string) $row['uuid'] ) . '</code>', self::user( (int) $row['user'] ) ), $found['missing'] )
		);
		self::listed(
			__( 'Avatars claimed by a second account in w4os 2.x', 'w4os' ),
			array( __( 'Avatar UUID', 'w4os' ), __( 'Account', 'w4os' ), __( 'Owner', 'w4os' ) ),
			array_map( static fn ( array $row ): array => array( '<code>' . esc_html( (string) $row['uuid'] ) . '</code>', self::user( (int) $row['user'] ), self::user( (int) $row['owner'] ) ), $found['claimed'] )
		);
	}
}
