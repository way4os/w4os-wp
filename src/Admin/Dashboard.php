<?php

namespace W4OS\WP\Admin;

use W4OS\Views\BlockUnavailable;
use W4OS\Engine\Client\EngineException;
use W4OS\Views\HealthReport;
use W4OS\Views\ListHtml;
use W4OS\WP\Connection;
use W4OS\WP\Texts;

/**
 * The dashboard as the contract of the engine describes it (the part `dashboard` of `x-admin`): its notices, shown in the notice
 * area of WordPress, then its cards in their order, each a box of WordPress (a meta box: folded, moved, hidden and kept per user
 * by WordPress), on the page of the plugin and on the Dashboard of WordPress. A card is a block of the helpers, how many rows of a list a filter keeps of all it has, the counts of a list
 * by filter, or the first rows of a list. Nothing here says which cards there are.
 */
final class Dashboard {

	/**
	 * @param array<string,mixed> $part the part of the contract
	 */
	public static function render( array $part ): void {
		UpgradePanel::render();
		// As the Dashboard of WordPress lays its boxes out: its holder, its four columns, its nonces
		$screen  = get_current_screen();
		$columns = absint( $screen->get_columns() );
		echo '<div id="dashboard-widgets-wrap"><div id="dashboard-widgets" class="metabox-holder' . ( $columns > 0 ? ' columns-' . (int) $columns : '' ) . '">';
		foreach ( self::CONTEXTS as $position => $context ) {
			printf( '<div id="postbox-container-%d" class="postbox-container">', (int) $position + 1 );
			do_meta_boxes( $screen->id, $context, $part );
			echo '</div>';
		}
		echo '</div>';
		wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
		wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );
		echo '</div>';
	}

	/** The columns of a dashboard of WordPress, in their order. */
	private const CONTEXTS = array( 'normal', 'side', 'column3', 'column4' );

	/**
	 * The boxes of the cards on the page of the plugin, the first two columns filled in turn, and the script that folds and
	 * moves them.
	 *
	 * @param array<string,mixed> $part the part of the contract
	 */
	public static function boxes( array $part ): void {
		$screen = get_current_screen();
		foreach ( self::cards( $part ) as $position => $card ) {
			add_meta_box( $card['id'], $card['title'], array( self::class, 'box' ), $screen, self::CONTEXTS[ $position % 2 ], 'default', $card['card'] );
		}
		wp_enqueue_script( 'postbox' );
		wp_add_inline_script( 'postbox', 'jQuery( function () { postboxes.add_postbox_toggles( pagenow ); } );' );
	}

	/** The same boxes on the Dashboard of WordPress, for who manages the grid. */
	public static function widgets(): void {
		if ( ! current_user_can( Pages::CAPABILITY ) || ! Connection::get()->configured() ) {
			return;
		}
		try {
			$part = Layout::parts( 'w4os' )[0] ?? array();
		} catch ( \Throwable ) {
			return;
		}
		if ( 'dashboard' !== ( $part['kind'] ?? '' ) ) {
			return;
		}
		foreach ( self::cards( (array) $part ) as $position => $card ) {
			wp_add_dashboard_widget( $card['id'], $card['title'], array( self::class, 'box' ), null, $card['card'], self::CONTEXTS[ $position % 2 ] );
		}
	}

	/**
	 * The cards of the dashboard as boxes: an id of its own for each (what it shows, of what), its title.
	 *
	 * @param array<string,mixed> $part the part of the contract
	 * @return list<array{id: string, title: string, card: array<string,mixed>}>
	 */
	public static function cards( array $part ): array {
		$boxes = array();
		foreach ( (array) ( $part['cards'] ?? array() ) as $card ) {
			$card    = (array) $card;
			$boxes[] = array(
				'id'    => 'w4os_' . sanitize_key( str_replace( '-', '_', ( $card['kind'] ?? '' ) . '_' . ( $card['block'] ?? $card['type'] ?? '' ) ) ),
				'title' => Texts::t( (string) ( $card['title'] ?? '' ) ),
				'card'  => $card,
			);
		}

		return $boxes;
	}

	/**
	 * What a box holds: the card it was made for.
	 *
	 * @param mixed               $given what the screen was drawn with
	 * @param array<string,mixed> $box   the box, its card in `args`
	 */
	public static function box( $given, array $box ): void {
		echo self::card( (array) ( $box['args'] ?? array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by card()
	}

	/**
	 * The notices of the dashboard, for the notice area of WordPress: each under the name of the plugin.
	 *
	 * @param array<string,mixed> $part the part of the contract
	 */
	public static function notices( array $part ): string {
		$html = '';
		foreach ( (array) ( $part['notices'] ?? array() ) as $notice ) {
			'health' === ( $notice['kind'] ?? '' ) && $html .= self::health( (array) $notice );
		}

		return $html;
	}

	/**
	 * The notice of the health of the grid, on one line: how many problems the report found, and a link to its page. Nothing
	 * when it finds none.
	 *
	 * @param array<string,mixed> $notice
	 */
	public static function health( array $notice ): string {
		$url = Layout::url( array( 'kind' => 'health' ) );
		try {
			$health = Connection::get()->engine()->health();
		} catch ( EngineException $e ) {
			return sprintf( '<div class="notice notice-error w4os-health-notice"><p><strong>w4os:</strong> %s <a href="%s">%s</a></p></div>', esc_html( Texts::error( $e ) ), esc_url( $url ), esc_html( Texts::t( 'admin_health_link' ) ) );
		}
		[ $errors, $warnings ] = HealthReport::counts( $health );
		$said                  = HealthReport::issuesHtml( $errors, $warnings, Texts::t( ... ), $url );

		return '' === $said ? '' : sprintf( '<div class="notice notice-%s w4os-health-notice"><p><strong>w4os:</strong> %s</p></div>', $errors > 0 ? 'error' : 'warning', $said );
	}

	/**
	 * A card: its content, the link to its list at its foot (its title is the one of its box). An empty box for a list the
	 * engine does not describe.
	 *
	 * @param array<string,mixed> $card
	 */
	public static function card( array $card ): string {
		$type = (string) ( $card['type'] ?? '' );
		$url  = '' === $type ? '' : Layout::url(
			array(
				'kind' => 'list',
				'type' => $type,
			)
		);
		try {
			$body = match ( (string) ( $card['kind'] ?? '' ) ) {
				'block'  => '<div class="w4os-card-block">' . Connection::get()->block( (string) $card['block'], array( 'title' => '' ) ) . '</div>',
				'count'  => self::count( $card, $type ),
				'counts' => self::counts( $card, $type, $url ),
				'rows'   => self::rows( $card, $type ),
				default  => null,
			};
		} catch ( EngineException $e ) {
			$body = '<p class="w4os-card-error">' . esc_html( Texts::error( $e ) ) . '</p>';
		} catch ( BlockUnavailable $e ) {
			$body = '<p class="w4os-card-error">' . esc_html( $e->getMessage() ) . '</p>';
		}
		if ( null === $body ) {
			return '';
		}

		return sprintf(
			'<div class="w4os-card w4os-card-%s">%s%s</div>',
			esc_attr( (string) $card['kind'] ),
			$body,
			'' === $url ? '' : sprintf( '<p class="w4os-card-foot w4os-more"><a href="%s">%s</a></p>', esc_url( $url ), esc_html( Texts::t( 'see_all' ) ) )
		);
	}

	/**
	 * How many rows a list has with a filter.
	 *
	 * @param array<string,mixed> $filter
	 * @throws EngineException when the list cannot be read
	 */
	private static function total( string $type, array $filter ): ?int {
		return ListTable::listed( $type, $filter, 1 )?->total;
	}

	/**
	 * How many of all a filter keeps: "3/5", its text in words for who cannot see it.
	 *
	 * @param array<string,mixed> $card
	 */
	private static function count( array $card, string $type ): ?string {
		$all = self::total( $type, array() );
		if ( null === $all ) {
			return null;
		}
		$part = (int) self::total( $type, (array) ( $card['filter'] ?? array() ) );
		$said = Texts::t( (string) ( $card['text'] ?? '' ), array( number_format_i18n( $part ), number_format_i18n( $all ) ) );

		return sprintf( '<p class="w4os-card-number" title="%s"><span aria-hidden="true">%s/%s</span><span class="screen-reader-text">%s</span></p>', esc_attr( $said ), esc_html( number_format_i18n( $part ) ), esc_html( number_format_i18n( $all ) ), esc_html( $said ) );
	}

	/**
	 * The total of a list, then how many each filter keeps, named by the label of its value, each leading to the list so filtered.
	 *
	 * @param array<string,mixed> $card
	 */
	private static function counts( array $card, string $type, string $url ): ?string {
		$list = ListTable::described( $type );
		$all  = self::total( $type, array() );
		if ( null === $list || null === $all ) {
			return null;
		}
		$row  = static fn ( string $label, int $total, string $to ): string => sprintf( '<li><a href="%s"><span>%s</span><strong>%s</strong></a></li>', esc_url( $to ), esc_html( $label ), esc_html( number_format_i18n( $total ) ) );
		$html = $row( Texts::t( 'total' ), $all, $url );
		foreach ( (array) ( $card['filters'] ?? array() ) as $filter ) {
			$filter = (array) $filter;
			$name   = (string) array_key_first( $filter );
			$value  = (string) $filter[ $name ];
			$values = array_column( (array) ( array_column( $list['filters'], null, 'name' )[ $name ]['values'] ?? array() ), null, 'value' );
			$label  = isset( $values[ $value ] ) ? (string) ( $values[ $value ]['text'] ?? Texts::t( (string) $values[ $value ]['label'] ) ) : $value;
			$html  .= $row( $label, (int) self::total( $type, $filter ), add_query_arg( $filter, $url ) );
		}

		return '<ul class="w4os-card-list">' . $html . '</ul>';
	}

	/**
	 * The first rows of a list as it sorts them: the name of each, leading to its page, and the column it is sorted by.
	 *
	 * @param array<string,mixed> $card
	 */
	private static function rows( array $card, string $type ): ?string {
		$view = ListTable::listed( $type, array(), max( 1, (int) ( $card['rows'] ?? 5 ) ) );
		if ( null === $view ) {
			return null;
		}
		$first  = $view->columns[0] ?? null;
		$sorted = array_values( array_filter( array( ...$view->columns, ...$view->secondary ), static fn ( $column ) => $column->sorted && $column !== $first ) )[0] ?? null;
		$html   = '';
		foreach ( $view->rows as $row ) {
			$name  = null === $first ? '' : ListHtml::cell( $first->definition, $row->item, ListTable::options() );
			$html .= sprintf(
				'<li>%s%s</li>',
				null === $row->link ? '<span>' . $name . '</span>' : '<a href="' . esc_url( $row->link ) . '">' . $name . '</a>',
				null === $sorted ? '' : '<span class="w4os-subtitle">' . ListHtml::cell( $sorted->definition, $row->item, ListTable::options() ) . '</span>'
			);
		}

		return '' === $html ? '<p class="w4os-card-empty">' . esc_html( Texts::t( (string) ( $view->list['texts']['empty'] ?? 'no_' . $type ) ) ) . '</p>' : '<ul class="w4os-card-list">' . $html . '</ul>';
	}
}
