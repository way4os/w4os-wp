<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\Lists;
use W4OS\Views\ListHtml;
use W4OS\Views\ListView;
use W4OS\Views\Rows;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * A list of the engine (avatars, regions, simulators...) as a WordPress list table: its columns, sorts, search, filters, views with
 * their counts, pages and row actions are the ones the contract of the engine describes (x-list). One table for every list.
 */
final class ListTable extends \WP_List_Table {

	/** The parameters of the address WordPress or the table use: never a filter. */
	private const RESERVED = array( 'page', 'tab', 'item', 'paged', 's', 'orderby', 'order', '_wpnonce', '_wp_http_referer', 'w4os_action', 'w4os_choice', 'id', 'action', 'action2' );

	private ?ListView $view = null;

	private ?string $error = null;

	/**
	 * @param string $type the type of the engine (avatars, regions...)
	 * @param string $slug the slug of the admin page that shows it
	 */
	/**
	 * @param array<string,scalar> $fixed the filters the table always asks (the lists of an item: the parcels of that region)
	 */
	public function __construct( private string $type, private string $slug, private array $fixed = array() ) {
		parent::__construct(
			array(
				'singular' => 'w4os-' . $type,
				'plural'   => 'w4os-' . $type,
				'ajax'     => false,
				'screen'   => get_current_screen(),
			)
		);
	}

	/** The list as the contract describes it, null when the engine has none of this type. */
	public static function described( string $type ): ?array {
		$list = Connection::get()->contract()->listOf( $type );

		return null === $list ? null : Lists::showing( $list, null );
	}

	/**
	 * The query of the address as the list reads it: the search, the sort and the page of WordPress under the names of the engine.
	 *
	 * @param array<string,mixed> $get
	 * @return array<string,mixed>
	 */
	public static function asked( array $get ): array {
		$get     = wp_unslash( $get );
		$orderby = (string) ( $get['orderby'] ?? '' );

		return array_diff_key( $get, array_flip( self::RESERVED ) ) + array(
			'search' => (string) ( $get['s'] ?? '' ),
			'sort'   => '' === $orderby ? '' : ( 'desc' === strtolower( (string) ( $get['order'] ?? '' ) ) ? '-' : '' ) . $orderby,
			'page'   => max( 1, (int) ( $get['paged'] ?? 1 ) ),
		);
	}

	/** What the engine said when the list could not be read. */
	public function error(): ?string {
		return $this->error;
	}

	public function view(): ?ListView {
		return $this->view;
	}

	/**
	 * A list as the engine gives it for what is asked of it (its search, sort, page and filters, under the names of the engine).
	 *
	 * @param array<string,mixed> $asked
	 * @throws EngineException when it cannot be read
	 */
	public static function listed( string $type, array $asked, int $perPage, array $more = array() ): ?ListView {
		$list = self::described( $type );
		if ( null === $list ) {
			return null;
		}
		$engine = Connection::get()->engine();
		// A list of the machine (its simulators) shows the grid of the site only
		$fixed = $more;
		if ( empty( $list['scoped'] ) && '' !== $engine->grid() && in_array( 'grid', array_column( $list['filters'], 'name' ), true ) ) {
			$fixed['grid'] = $engine->grid();
		}
		$query            = Lists::query( $list, $asked, $perPage, $fixed );
		[ $items, $meta ] = $engine->items( $type, $query['api'], ! empty( $list['scoped'] ) );
		// The name of an avatar leads to its profile on the site
		$links = array();
		if ( 'avatars' === $type ) {
			$links = array(
				array(
					'key'       => 'profile',
					'attribute' => 'profilePage',
				),
			);
			$items = array_map( static fn ( array $item ) => $item + array( 'profilePage' => Routes::profileUrl( (string) ( $item['name'] ?? '' ) ) ), $items );
		}

		return ListView::of( Lists::offering( $list, $meta, $query['page'] ), $items, $meta, $query['page'], $links, Access::uuid(), Access::level(), $fixed );
	}

	/** Whether the viewer may open the form of the items of the list. */
	private bool $editable = false;

	public function prepare_items() {
		$list = self::described( $this->type );
		if ( null === $list ) {
			$this->error = Texts::t( 'list_not_described' );

			return;
		}
		$perPage = $this->get_items_per_page( 'w4os_per_page', (int) ( $list['pageSize'] ?? 0 ) ?: 50 );
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list is read, nothing changes
			$this->view = self::listed( $this->type, self::asked( $_GET ), $perPage, $this->fixed );
		} catch ( EngineException $e ) {
			$this->error = Texts::error( $e );

			return;
		}
		$this->editable = ItemPage::changeable( $this->type );
		$this->items    = $this->view->rows;
		$this->set_pagination_args(
			array(
				'total_items' => $this->view->total,
				'per_page'    => $perPage,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->view->columns[0]->name ?? '' );
	}

	public function get_columns() {
		$columns = array();
		foreach ( $this->view->columns ?? array() as $column ) {
			$columns[ $column->name ] = Texts::t( $column->label );
		}
		foreach ( $this->view->secondary ?? array() as $column ) {
			$columns[ $column->name ] = Texts::t( $column->label );
		}
		// The actions of each row, at its end, without a title
		null === $this->view || $columns['w4os_actions'] = '<span class="screen-reader-text">' . esc_html( Texts::t( 'actions' ) ) . '</span>';

		return $columns;
	}

	protected function get_sortable_columns() {
		$sortable = array();
		foreach ( array( ...( $this->view->columns ?? array() ), ...( $this->view->secondary ?? array() ) ) as $column ) {
			if ( null !== $column->sort ) {
				$sortable[ $column->name ] = array( $column->sort, $column->sorted && ! $column->descending );
			}
		}

		return $sortable;
	}

	/** The options of ListHtml::cell(): the texts and the language of the page, the pictures at the site's addresses. */
	public static function options(): array {
		return array(
			't'        => static fn ( string $key, array $vars = array() ): string => Texts::t( $key, $vars ),
			'language' => Texts::language(),
			// The site's client: a destination is its teleport link for a browser
			'client'   => 'browser',
			'picture'  => static fn ( ?string $picture, ?string $none, string $name ): string => \W4OS\Views\Picture::tag( null === $picture ? null : Routes::picturesUrl() . '/' . rawurlencode( $picture ) . '.jpg', Routes::silhouetteUrl( $none ), 'w4os-picture', 32 ),
		);
	}

	/**
	 * @param \W4OS\Views\RowView $row
	 * @param string              $name
	 */
	protected function column_default( $row, $name ) {
		foreach ( array( ...$this->view->columns, ...$this->view->secondary ) as $column ) {
			if ( $column->name !== $name ) {
				continue;
			}
			if ( 'indicators' === $column->type ) {
				return $this->indicators( $row, $name );
			}
			$html = ListHtml::cell( $column->definition, $row->item, self::options() );
			if ( $name !== ( $this->view->columns[0]->name ?? '' ) ) {
				return $html;
			}
			$html = '<strong>' . ( null === $row->link ? $html : '<a class="row-title" href="' . esc_url( $row->link ) . '">' . $html . '</a>' ) . '</strong>';
			if ( null !== $row->subtitle ) {
				$html .= '<br><span class="w4os-subtitle">' . ListHtml::subtitle( $row, self::options() ) . '</span>';
			}

			return $html;
		}

		return 'w4os_actions' === $name ? $this->menu( $row ) : '';
	}

	/** The actions of a row, at its end as in the Grav plugin: its links as icons (view, edit), then the menu of the others. */
	private function menu( \W4OS\Views\RowView $row ): string {
		$html = '';
		foreach ( $row->links as $link ) {
			$html .= self::iconLink( (string) $link['url'], 'view', Texts::t( 'action_view_item' ) );
		}
		// The form of the item, for who may change it
		if ( $this->editable ) {
			$html .= self::iconLink( add_query_arg( 'item', $row->id ), 'edit', Texts::t( (string) ItemPage::page( $this->type, ItemPage::EDIT )['label'] ) );
		}

		return '<div class="w4os-row-actions">' . $html . self::more( $this->actions( $row ) ) . '</div>';
	}

	/** A link of a row as the icon the engine names for it (Admin::ICONS actions), its words as its title. */
	public static function iconLink( string $url, string $action, string $text ): string {
		return '<a class="w4os-action-icon" href="' . esc_url( $url ) . '" title="' . esc_attr( $text ) . '">' . Icons::tag( Icons::action( $action ) ) . '<span class="screen-reader-text">' . esc_html( $text ) . '</span></a>';
	}

	/**
	 * The menu of the other actions of a row behind the dots, each link in its item (its class: `delete` for one that asks
	 * first); none without them.
	 *
	 * @param array<string,string> $links
	 */
	public static function more( array $links ): string {
		if ( array() === $links ) {
			return '';
		}
		$text  = Texts::t( 'actions' );
		$items = '';
		foreach ( $links as $class => $link ) {
			$items .= '<li class="' . esc_attr( $class ) . '">' . $link . '</li>';
		}

		return '<details class="w4os-more"><summary class="w4os-action-icon" title="' . esc_attr( $text ) . '">' . Icons::tag( Icons::action( 'more' ) ) . '<span class="screen-reader-text">' . esc_html( $text ) . '</span></summary><ul class="w4os-menu">' . $items . '</ul></details>';
	}

	/** The indicators of a row in a column: each the icon of its state, the action of its icon as a link. */
	private function indicators( \W4OS\Views\RowView $row, string $column ): string {
		$html = '';
		foreach ( $row->indicators[ $column ] ?? array() as $indicator ) {
			$mark  = self::indicator( $indicator );
			$html .= null === $indicator->action ? $mark : $this->actionLink( $row, $indicator->action, $mark );
		}

		return '<span class="w4os-indicators">' . $html . '</span>';
	}

	/**
	 * An indicator: the icon the engine names (Tabler Icons), its tone as its color, the label of its state as its title; the
	 * label as a word for an icon the set has not.
	 */
	public static function indicator( \W4OS\Views\IndicatorView $indicator ): string {
		$text  = '' === $indicator->label ? $indicator->name : Texts::t( $indicator->label );
		$drawn = Icons::drawn( $indicator->icon );
		$mark  = $drawn ? Icons::tag( $indicator->icon ) . '<span class="screen-reader-text">' . esc_html( $text ) . '</span>' : esc_html( $text );

		return '<span class="w4os-indicator w4os-tone-' . esc_attr( $indicator->tone ) . ( $drawn ? ' w4os-icon' : '' ) . '" title="' . esc_attr( $text ) . '">' . $mark . '</span>';
	}

	/** @return array<string,string> the links of the actions of a row (not its view and edit links), the ones that ask before last */
	private function actions( \W4OS\Views\RowView $row ): array {
		$links = array();
		foreach ( $row->actions as $action ) {
			$html = $this->actionLink( $row, $action, esc_html( Texts::t( $action->label ) ) );
			// The ways an action may be done (a restart: when the avatars have left, or now), each a link of its own after it
			foreach ( $action->choices as $choice ) {
				empty( $choice['default'] ) && $html .= ' (' . $this->actionLink( $row, $action, esc_html( Texts::t( (string) ( $choice['label'] ?? $choice['name'] ) ) ), (string) $choice['name'] ) . ')';
			}
			$links[ $action->danger ? 'delete w4os-' . $action->name : 'w4os-' . $action->name ] = $html;
		}

		return $links;
	}

	/** The link that does an action on a row: its nonce, the question it asks before. */
	private function actionLink( \W4OS\Views\RowView $row, \W4OS\Views\ActionView $action, string $html, ?string $choice = null ): string {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'w4os_action' => $action->name,
					'id'          => $row->id,
				) + ( null === $choice ? array() : array( 'w4os_choice' => $choice ) )
			),
			'w4os-list-' . $this->type
		);

		return sprintf( '<a href="%s"%s>%s</a>', esc_url( $url ), null === $action->ask ? '' : ' data-w4os-ask="' . esc_attr( Texts::t( $action->ask, array( (string) ( $row->item['name'] ?? '' ) ) ) ) . '"', $html );
	}

	protected function get_views() {
		$views = array();
		foreach ( $this->view->views ?? array() as $view ) {
			$text = null === $view['filter'] ? Texts::t( 'all' ) : ( $view['text'] ?? ( null !== $view['label'] && '' !== $view['label'] ? Texts::t( $view['label'] ) : (string) $view['value'] ) );
			$views[ ( $view['filter'] ?? 'all' ) . '-' . ( $view['value'] ?? '' ) ] = sprintf(
				'<a href="%s"%s>%s%s</a>',
				esc_url( $this->url( $view['query'] ) ),
				$view['current'] ? ' class="current" aria-current="page"' : '',
				esc_html( $text ),
				null === $view['count'] ? '' : ' <span class="count">(' . esc_html( number_format_i18n( $view['count'] ) ) . ')</span>'
			);
		}

		return $views;
	}

	/**
	 * The address of the page with a query of the list (its search, filters and sort under the names of WordPress).
	 *
	 * @param array<string,mixed> $query
	 */
	private function url( array $query ): string {
		$args = array_diff_key( $query, array_flip( array( 'search', 'sort', 'page' ) ) );
		isset( $query['search'] ) && $args['s'] = $query['search'];
		if ( isset( $query['sort'] ) && '' !== $query['sort'] ) {
			$args['orderby'] = ltrim( (string) $query['sort'], '-' );
			$args['order']   = str_starts_with( (string) $query['sort'], '-' ) ? 'desc' : 'asc';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the tab of the page is kept
		$args = ( isset( $_GET['tab'] ) ? array( 'tab' => sanitize_key( wp_unslash( $_GET['tab'] ) ) ) : array() ) + $args;

		return Routes::admin( $this->slug, array_map( static fn ( $value ) => is_array( $value ) ? implode( ',', $value ) : $value, $args ) );
	}

	/** The filters that are no view, as choices above the table. */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which || null === $this->view ) {
			return;
		}
		$shown = array_column( $this->view->views, 'filter' );
		$html  = '';
		foreach ( $this->view->filters as $filter ) {
			if ( in_array( $filter->name, $shown, true ) || array() === $filter->values ) {
				continue;
			}
			$label = Texts::t( $filter->label );
			$html .= '<label class="screen-reader-text" for="w4os-filter-' . esc_attr( $filter->name ) . '">' . esc_html( $label ) . '</label>';
			$html .= '<select id="w4os-filter-' . esc_attr( $filter->name ) . '" name="' . esc_attr( $filter->name ) . '"><option value="">' . esc_html( $label ) . '</option>';
			foreach ( $filter->values as $value ) {
				$text  = $value['text'] ?? ( null !== $value['label'] && '' !== $value['label'] ? Texts::t( $value['label'] ) : $value['value'] );
				$html .= sprintf( '<option value="%s"%s>%s%s</option>', esc_attr( $value['value'] ), $value['chosen'] ? ' selected' : '', esc_html( $text ), null === $value['count'] ? '' : ' (' . esc_html( number_format_i18n( $value['count'] ) ) . ')' );
			}
			$html .= '</select>';
		}
		if ( '' !== $html ) {
			echo '<div class="alignleft actions">' . $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
			submit_button( Texts::t( 'action_filter' ), '', 'filter_action', false );
			echo '</div>';
		}
	}

	public function no_items() {
		$empty = (string) ( $this->view->list['texts']['empty'] ?? '' );
		echo esc_html( Texts::t( '' === $empty ? 'list_empty' : $empty ) );
	}

	/**
	 * Does the action of a row the address asks (its nonce checked), then comes back to the list with what the engine said.
	 */
	public static function act( string $type, string $slug ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below
		$name = isset( $_GET['w4os_action'] ) ? sanitize_key( wp_unslash( $_GET['w4os_action'] ) ) : '';
		if ( '' === $name ) {
			return;
		}
		check_admin_referer( 'w4os-list-' . $type );
		$list   = self::described( $type );
		$engine = Connection::get()->engine();
		$id     = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		try {
			$row    = null === $list ? array() : $engine->item( $type, $id, ! empty( $list['scoped'] ) );
			$action = null;
			foreach ( null === $list ? array() : Rows::actions( $list, $row, Access::uuid(), Access::level() ) as $allowed ) {
				// The names of the contract are in camel case, the address keeps them in lower case
				strtolower( (string) $allowed['name'] ) === $name && $action = $allowed;
			}
			if ( null === $action ) {
				\W4OS\WP\Notices::add( 'error', Texts::t( 'error_invalid_request' ) );
			} else {
				// The way asked among the ones the action offers, else its default
				$choice = isset( $_GET['w4os_choice'] ) ? sanitize_key( wp_unslash( $_GET['w4os_choice'] ) ) : null;
				[ $method, $path, $data, $scoped ] = Rows::request( $action, $row, \W4OS\Views\ActionView::chosen( $action, $choice ) );
				$engine->call( $method, $path, $data, array(), $scoped );
				\W4OS\WP\Notices::add( 'success', Texts::t( \W4OS\Views\Done::key( (string) $action['name'] ), array( (string) ( $row['name'] ?? '' ) ) ) );
			}
		} catch ( EngineException $e ) {
			\W4OS\WP\Notices::add( 'error', Texts::error( $e ) );
		}
		\W4OS\WP\Notices::keep();
		wp_safe_redirect( remove_query_arg( array( 'w4os_action', 'w4os_choice', 'id', '_wpnonce' ) ) );
		exit;
	}
}
