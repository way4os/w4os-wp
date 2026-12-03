<?php

namespace W4OS\WP\Admin;

use W4OS\Views\FormView;
use W4OS\WP\Texts;

/**
 * The form of the engine (w4os-views FormView: the fields the viewer sees and changes) as rows of a WordPress form table: the label
 * and its tip beside the field, its details under it. One renderer for every settings page and item form.
 */
final class Fields {

	/** The name the fields are posted under. */
	public const POSTED = 'w4os';

	/**
	 * The rows of a form, its groups as sections with their title.
	 *
	 * @param array<string,array{reason?: mixed, file?: ?string, text?: string}> $fixed the settings this site cannot write, by field
	 *     (meta.fixed of the engine): why, and the line to add by hand
	 * @param array<string,string>                                               $bases the addresses a path field is under, by name
	 * @param string                                                             $scope `site` for the form of the site's own settings: its fields are posted and named apart
	 * @param bool                                                               $item  the form of an item: what the viewer does not change shows as its list shows it, and each group is a panel of its own
	 * @param array<string,array{reason?: mixed}>                                $locked the settings locked now, by field (meta.locked of the engine): disabled, a padlock beside them that opens them and says why once
	 */
	public static function sections( FormView $view, array $fixed = array(), array $bases = array(), string $scope = '', bool $item = false, array $locked = array() ): array {
		$changed  = array_column( $view->fields, 'name' );
		$readOnly = array_column( $view->shown, 'name' );
		$groups   = array();
		$hidden   = '';
		foreach ( (array) ( $view->form['fields'] ?? array() ) as $field ) {
			$name     = (string) $field['name'];
			$editable = in_array( $name, $changed, true ) && ! isset( $fixed[ $name ] );
			if ( ! $editable && ! in_array( $name, $readOnly, true ) && ! isset( $fixed[ $name ] ) ) {
				continue;
			}
			// A value that comes with the page (the token of a link): no row
			if ( 'hidden' === ( $field['type'] ?? '' ) ) {
				$hidden .= sprintf( '<input type="hidden" name="%s[%s]" value="%s">', esc_attr( self::POSTED . ( '' === $scope ? '' : "_$scope" ) ), esc_attr( $name ), esc_attr( (string) ( $view->item[ $name ] ?? '' ) ) );
				continue;
			}
			$groups[ (string) ( $field['group'] ?? '' ) ][] = $item && ! $editable ? self::shown( $field, $view ) : self::row( $field, $view, $editable, $fixed[ $name ] ?? null, $bases, $scope, $locked[ $name ] ?? null );
		}
		$titles   = array_column( (array) ( $view->form['groups'] ?? array() ), 'label', 'name' );
		$helps    = array_column( (array) ( $view->form['groups'] ?? array() ), 'description', 'name' );
		$sections = array();
		foreach ( $groups as $group => $rows ) {
			$sections[ (string) $group ] = array(
				'label' => isset( $titles[ $group ] ) ? Texts::t( (string) $titles[ $group ] ) : '',
				// What the fields of the group are, said once above them
				'html'  => ( isset( $helps[ $group ] ) ? '<p class="description w4os-group-help">' . esc_html( Texts::t( (string) $helps[ $group ] ) ) . '</p>' : '' )
					. '<table class="form-table w4os-form" role="presentation"><tbody>' . implode( '', $rows ) . '</tbody></table>',
			);
		}

		return array( $hidden, $sections );
	}

	/**
	 * The fields of a form as a table, its groups one under another with their titles; the groups of an item as sub-tabs.
	 *
	 * @param array<string,?array<string,mixed>> $fixed
	 * @param array<string,string>               $bases
	 */
	public static function table( FormView $view, array $fixed = array(), array $bases = array(), string $scope = '', bool $item = false ): string {
		[ $html, $sections ] = self::sections( $view, $fixed, $bases, $scope, $item );
		// On the site, the groups of an item are tabs of WordPress itself where it has them (its Tabs block); without it, each
		// group under its title
		if ( $item && count( $sections ) > 1 && ! is_admin() ) {
			$tabs = self::siteTabs( $sections );
			if ( null !== $tabs ) {
				return $html . $tabs;
			}
			$item = false;
		}
		// The groups of an item as sub-tabs, one shown at a time (all of them without the script)
		$tabbed = $item && count( $sections ) > 1;
		$tabbed && $html .= self::tabs( array_map( static fn ( array $section ): string => $section['label'], $sections ) );
		foreach ( $sections as $group => $section ) {
			$html .= $tabbed ? '<div class="w4os-group" id="w4os-group-' . esc_attr( (string) $group ) . '" data-w4os-group="' . esc_attr( (string) $group ) . '">' : '';
			if ( count( $sections ) > 1 && '' !== $section['label'] ) {
				$html .= '<h2 class="title">' . esc_html( $section['label'] ) . '</h2>';
			}
			$html .= $section['html'] . ( $tabbed ? '</div>' : '' );
		}

		return $html;
	}

	/**
	 * The groups of a form as the Tabs block of WordPress draws them (its tab list, a panel for each group, its own script and
	 * styles); null where WordPress has no such block.
	 *
	 * @param array<string,array{label: string, html: string}> $sections by key
	 */
	public static function siteTabs( array $sections ): ?string {
		return class_exists( \WP_Block_Type_Registry::class ) && \WP_Block_Type_Registry::get_instance()->is_registered( 'core/tabs' ) ? do_blocks( self::tabsBlock( $sections ) ) : null;
	}

	/**
	 * The groups of a form written as a Tabs block of WordPress: a button for each in its tab list, then its panels.
	 *
	 * @param array<string,array{label: string, html: string}> $sections by key
	 */
	public static function tabsBlock( array $sections ): string {
		$tabs   = '';
		$panels = '';
		foreach ( $sections as $key => $section ) {
			$label   = '' === $section['label'] ? (string) $key : $section['label'];
			$id      = 'w4os-group-' . sanitize_html_class( (string) $key );
			$tabs   .= '<button type="button" role="tab">' . esc_html( $label ) . '</button>';
			$panels .= sprintf(
				'<!-- wp:tab-panel %s --><div class="wp-block-tab-panel" id="%s" role="tabpanel">%s</div><!-- /wp:tab-panel -->',
				(string) wp_json_encode(
					array(
						'label'  => $label,
						'anchor' => $id,
					)
				),
				esc_attr( $id ),
				$section['html']
			);
		}

		return ( '<!-- wp:tabs --><div class="wp-block-tabs"><!-- wp:tab-list --><div class="wp-block-tab-list" role="tablist">' . $tabs . '</div><!-- /wp:tab-list --><!-- wp:tab-panels --><div class="wp-block-tab-panels">' . $panels . '</div><!-- /wp:tab-panels --></div><!-- /wp:tabs -->' );
	}

	/**
	 * The sections of a form as links, each by its key, in the look WordPress gives the views of a list: one section shown at
	 * a time by the script of the forms.
	 *
	 * @param array<string,string> $labels by key
	 */
	public static function tabs( array $labels ): string {
		$links = '';
		foreach ( $labels as $key => $label ) {
			$links .= sprintf( '<li><a href="#w4os-group-%1$s" data-w4os-group-link="%1$s">%2$s</a></li>', esc_attr( (string) $key ), esc_html( '' === $label ? (string) $key : $label ) );
		}

		// The look of the views of a list of WordPress; what parts the links is drawn by the style, never written between them
		return '<ul class="subsubsub w4os-groups">' . $links . '</ul><div class="clear"></div>';
	}

	/**
	 * The conditions of the fields that the fields of the form meet, by field: what the script of the form shows or hides them by.
	 *
	 * @return array<string,array<string,list<mixed>>>
	 */
	public static function conditions( FormView $view, string $scope = '' ): array {
		$names      = array( ...array_column( $view->fields, 'name' ), ...array_column( $view->shown, 'name' ) );
		$prefix     = '' === $scope ? '' : "$scope:";
		$conditions = array();
		foreach ( array( ...$view->fields, ...$view->shown ) as $field ) {
			if ( FormView::live( $field, $names ) ) {
				foreach ( (array) $field['condition'] as $on => $values ) {
					$conditions[ $prefix . $field['name'] ][ $prefix . $on ] = array_values( (array) $values );
				}
			}
		}

		return $conditions;
	}

	/**
	 * A row of what the viewer does not change: its label, and its value as the lists show it (a date as a date, a picture as
	 * a picture, a name as its text).
	 *
	 * @param array<string,mixed> $field
	 */
	private static function shown( array $field, FormView $view ): string {
		if ( 'picture' === ( $field['type'] ?? '' ) ) {
			// A picture of the grid, or what stands for none (the silhouette of a person, nothing for a place)
			$picture = (string) ( $view->item[ (string) $field['name'] ] ?? '' );
			$value   = ListTable::options()['picture']( '' === trim( $picture, '0- ' ) ? null : $picture, isset( $field['default'] ) ? (string) $field['default'] : null, '' );
		} else {
			$value = \W4OS\Views\ListHtml::cell( $field, $view->item, ListTable::options() );
		}

		return sprintf( '<tr class="w4os-row w4os-row-shown" data-w4os-field="%s"><th scope="row">%s</th><td>%s</td></tr>', esc_attr( (string) $field['name'] ), esc_html( Texts::t( (string) $field['label'] ) ), $value );
	}

	/**
	 * A row: the label and its tip, the input, its details; a setting this site cannot write shown with the reason and the line to
	 * add by hand.
	 *
	 * @param array<string,mixed>  $field
	 * @param ?array<string,mixed> $line
	 * @param array<string,string> $bases
	 */
	private static function row( array $field, FormView $view, bool $editable, ?array $line, array $bases, string $scope = '', ?array $lock = null ): string {
		$name   = (string) $field['name'];
		$id     = 'w4os-' . ( '' === $scope ? '' : "$scope-" ) . 'field-' . $name;
		$key    = ( '' === $scope ? '' : "$scope:" ) . $name;
		$posted = '' === $scope ? null : self::POSTED . "_$scope" . '[' . $name . ']';
		$hidden = FormView::met( $field, $view->item ) ? '' : ' hidden';
		// A label the site completes itself (a link in it) comes ready
		$label  = isset( $field['labelHtml'] ) ? (string) $field['labelHtml'] : esc_html( Texts::t( (string) $field['label'] ) );
		$tip    = isset( $field['tip'] ) ? '<p class="description w4os-tip">' . esc_html( Texts::t( (string) $field['tip'] ) ) . '</p>' : '';
		if ( 'note' === $field['type'] ) {
			return sprintf( '<tr class="w4os-row" data-w4os-field="%s"%s><th scope="row">%s</th><td>%s</td></tr>', esc_attr( $key ), $hidden, $label, self::help( $field ) );
		}
		// The values of the site are its own, its secrets too
		$value = $editable && '' === $scope ? ( $view->values[ $name ] ?? null ) : ( $view->item[ $name ] ?? null );
		// A value set on another page: what it is, nothing to fill
		if ( 'value' === $field['type'] ) {
			$said = is_array( $value ) ? FormView::finalUrl( $field, $value ) : trim( (string) ( $value ?? '' ) );

			$help = self::help( $field );
			// Where it is set: named in its text when the text has a place for it, else linked under its label
			$under = str_contains( $help, 'w4os-place-link' ) ? '' : self::places( $field );
			$shown = preg_match( '#^https?://#', $said ) ? sprintf( '<a class="w4os-value" href="%s">%s</a>', esc_url( $said ), esc_html( $said ) ) : '<span class="w4os-value">' . esc_html( $said ) . '</span>';

			return sprintf( '<tr class="w4os-row w4os-row-shown" data-w4os-field="%s"%s><th scope="row">%s%s</th><td>%s%s</td></tr>', esc_attr( $key ), $hidden, $label, $under, '' === $said ? '<span class="w4os-value w4os-placeholder">' . esc_html( Texts::t( 'value_none' ) ) . '</span>' : $shown, $help );
		}
		// What the grid really has of it, beside what the form offers: the address shown under it until something is chosen
		'web-address' === $field['type'] && $field['read'] = $view->item[ $name ] ?? null;
		// One that must stay on now: shown on and disabled, why said under it
		$forced = $editable && FormView::forced( $field, $view->item );
		// Locked: disabled, so never posted until its padlock opens it; why, said when it is opened
		$closed = $editable && ! $forced && null !== $lock;
		$input  = self::input( $field, $forced ? true : $value, $id, $editable && ! $closed && ! $forced, $bases, $posted );
		$forced && $input .= '<p class="description w4os-forced">' . esc_html( Texts::t( (string) ( $field['forcedOn']['reason'] ?? '' ) ) ) . '</p>';
		if ( $closed ) {
			$input = sprintf(
				'<span class="w4os-locked">%s <button type="button" class="button w4os-unlock" title="%2$s" aria-label="%2$s">' . Icons::tag( Icons::action( 'unlock' ) ) . '</button></span><p class="description w4os-locked-reason" hidden>%3$s</p>',
				$input,
				esc_attr( Texts::t( 'action_edit' ) ),
				esc_html( Texts::notice( is_array( $lock['reason'] ?? null ) ? $lock['reason'] : (string) ( $lock['reason'] ?? '' ) ) )
			);
		}
		$input .= self::override( $field, $editable );
		// Set by hand in the files of the grid: why and the lines are said once for the page (SettingsPage)
		$more = self::help( $field );

		$tip .= self::places( $field );

		return sprintf(
			'<tr class="w4os-row" data-w4os-field="%s"%s><th scope="row"><label for="%s">%s</label>%s</th><td>%s%s</td></tr>',
			esc_attr( $key ),
			$hidden,
			esc_attr( $id ),
			$label,
			$tip,
			$input,
			$more
		);
	}

	/** Lines of a file of the grid, its name before them. */
	public static function snippet( string $file, string $text ): string {
		return '<div class="w4os-snippet">' . ( '' === $file ? '' : '<p class="w4os-file">' . Icons::tag( 'file-text' ) . ' ' . esc_html( $file ) . '</p>' ) . '<pre>' . esc_html( rtrim( $text ) ) . '</pre></div>';
	}

	/**
	 * The details of a field under it: its points, each a sentence of the catalog, a command on its own line as code.
	 *
	 * @param array<string,mixed> $field
	 */
	private static function help( array $field ): string {
		$keys = array_values( array_filter( array_map( 'strval', (array) ( $field['description'] ?? array() ) ), static fn ( string $key ) => '' !== $key ) );

		// A text that names the page a value is set on takes a link to it, named by its title
		$to    = $field['place'] ?? null;
		$named = is_array( $to ) && is_array( $to['part'] ?? null ) && isset( $to['title'] )
			? sprintf( '<a class="w4os-place-link" href="%s">%s</a>', esc_url( Layout::url( (array) $to['part'] ) . ( isset( $to['field'] ) ? '#w4os-field-' . rawurlencode( (string) $to['field'] ) : '' ) ), esc_html( Texts::t( (string) $to['title'] ) ) )
			: '';
		$said  = static function ( string $key ) use ( $named ): string {
			$text = \W4OS\Views\Notice::html( Texts::t( $key ) );

			return '' !== $named && str_contains( $text, '%s' ) ? str_replace( '%s', $named, $text ) : $text;
		};

		return array() === $keys ? '' : '<p class="description">' . implode( ' ', array_map( $said, $keys ) ) . '</p>';
	}

	/**
	 * The input of a field, by its type.
	 *
	 * @param array<string,mixed>  $field
	 * @param array<string,string> $bases
	 */
	private static function input( array $field, mixed $value, string $id, bool $editable, array $bases, ?string $posted = null ): string {
		$name     = $posted ?? self::POSTED . '[' . $field['name'] . ']';
		$type     = (string) ( $field['type'] ?? 'string' );
		$disabled = $editable ? '' : ' disabled';
		// A page of the site, chosen among its pages: its address; left empty, the default the field names
		if ( 'page' === $type ) {
			return self::pages( (string) ( $value ?? '' ), $name, $id, $disabled, isset( $bases[ (string) ( $field['default'] ?? '' ) ] ) ? (string) $bases[ (string) $field['default'] ] : '', true, '', self::native( $field ) );
		}
		// The address of a page for people: a page of the site, the helpers and their path, or another address
		if ( 'web-address' === $type ) {
			return self::webAddress( $field, is_array( $value ) ? $value : array( 'url' => (string) ( $value ?? '' ) ), $name, $id, $disabled );
		}
		// A database: its parts, each its input, after its Use default
		if ( 'connection-string' === $type ) {
			$value = is_array( $value ) ? $value : array();
			$html  = isset( $field['fallback'] ) ? self::useDefault( $field, ! empty( $value['useDefault'] ), $name, $id, $editable ) : '';
			$html .= '<div class="w4os-parts" data-w4os-fallback-of="' . esc_attr( (string) $field['name'] ) . '"' . ( ! empty( $value['useDefault'] ) ? ' hidden' : '' ) . '>';
			foreach ( (array) ( $field['fields'] ?? array() ) as $part ) {
				$part += array( 'type' => 'string' );
				$html .= sprintf(
					'<p><label for="%1$s">%2$s</label><br>%3$s</p>',
					esc_attr( "$id-" . $part['name'] ),
					esc_html( Texts::t( (string) ( $part['label'] ?? 'field_' . $part['name'] ) ) ),
					self::input( $part, $value[ $part['name'] ] ?? null, "$id-" . $part['name'], $editable, $bases, $name . '[' . $part['name'] . ']' )
				);
			}

			return $html . '</div>';
		}
		// Another field with a default the grid takes without it (an address): its Use default, then its value
		if ( isset( $field['fallback'] ) ) {
			$value = is_array( $value ) ? $value : array(
				'useDefault' => null === $value,
				'value'      => (string) ( $value ?? '' ),
			);
			$plain = array_diff_key( $field, array( 'fallback' => 1 ) );

			return self::useDefault( $field, ! empty( $value['useDefault'] ), $name, $id, $editable )
				. '<div data-w4os-fallback-of="' . esc_attr( (string) $field['name'] ) . '"' . ( ! empty( $value['useDefault'] ) ? ' hidden' : '' ) . '>'
				. self::input( $plain, $value['value'] ?? '', $id, $editable, $bases, $name . '[value]' ) . '</div>';
		}
		$placeholder = self::placeholder( $field );
		$common      = sprintf( ' id="%s" name="%s"%s%s', esc_attr( $id ), esc_attr( $name ), $disabled, ! empty( $field['required'] ) && $editable ? ' required' : '' )
			. ( null === $placeholder ? '' : ' placeholder="' . esc_attr( $placeholder ) . '"' )
			. ( isset( $field['maxLength'] ) ? ' maxlength="' . (int) $field['maxLength'] . '"' : '' )
			. ( isset( $field['autocomplete'] ) ? ' autocomplete="' . esc_attr( (string) $field['autocomplete'] ) . '"' : '' );
		$options     = array();
		foreach ( (array) ( $field['options'] ?? array() ) as $option => $key ) {
			$options[ (string) $option ] = Texts::t( (string) $key );
		}
		// Several addresses or words: one by line
		if ( ! empty( $field['multiple'] ) && in_array( $type, array( 'url', 'string', 'avatar' ), true ) ) {
			// A list never set shows the one the field has without it
			$lines = null === $value && is_array( $field['default'] ?? null ) ? $field['default'] : (array) $value;

			return sprintf( '<textarea class="large-text code" rows="%d"%s data-w4os-lines>%s</textarea>', max( 4, min( 12, count( $lines ) ) ), $common, esc_textarea( implode( "\n", array_map( 'strval', $lines ) ) ) );
		}
		switch ( $type ) {
			case 'boolean':
				return sprintf( '<input type="hidden" name="%s" value=""><input type="checkbox" value="1"%s%s>', esc_attr( $name ), $common, $value ? ' checked' : '' );
			case 'text':
				return sprintf( '<textarea class="large-text" rows="4"%s>%s</textarea>', $common, esc_textarea( (string) ( $value ?? '' ) ) );
			case 'select':
			case 'status':
			case 'role':
				$chosen = null === $value || '' === $value ? (string) ( is_scalar( $field['default'] ?? null ) ? $field['default'] : '' ) : (string) $value;
				// The grid's own choices without pictures (its regions, meta.choices): a list by name, what none is first
				if ( is_array( $field['choices'] ?? null ) && array() === array_filter( array_column( $field['choices'], 'picture' ) ) && ! isset( $field['source'] ) ) {
					$html = '<select' . $common . '>' . ( isset( $field['placeholder'] ) ? sprintf( '<option value="">%s</option>', esc_html( Texts::t( (string) $field['placeholder'] ) ) ) : '' );
					foreach ( $field['choices'] as $choice ) {
						$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $choice['value'] ), (string) $choice['value'] === $chosen ? ' selected' : '', esc_html( (string) $choice['label'] ) );
					}

					return $html . '</select>';
				}
				// The choices of a list of the grid (its `source`), as the site read them: each its text and its picture
				if ( isset( $field['choices'] ) ) {
					$html = '<ul class="w4os-choices">';
					foreach ( (array) $field['choices'] as $choice ) {
						$html .= sprintf(
							'<li><label><input type="radio" name="%s" value="%s"%s%s><figure>%s<figcaption>%s</figcaption></figure></label></li>',
							esc_attr( $name ),
							esc_attr( (string) $choice['value'] ),
							$disabled,
							(string) $choice['value'] === $chosen ? ' checked' : '',
							'' === (string) ( $choice['picture'] ?? '' ) ? '' : '<img src="' . esc_url( (string) $choice['picture'] ) . '" alt="" loading="lazy" width="256" height="256">',
							esc_html( (string) $choice['label'] )
						);
					}

					return array() === (array) $field['choices'] && isset( $field['source']['empty'] ) ? '<p class="description">' . esc_html( Texts::t( (string) $field['source']['empty'] ) ) . '</p>' : $html . '</ul>';
				}
				// A few choices as a group of buttons of WordPress, what the one chosen does said under them
				if ( 'buttons' === ( $field['widget'] ?? '' ) ) {
					$html = '<span class="button-group w4os-buttons">';
					$said = '';
					foreach ( $options as $option => $text ) {
						$on    = (string) $option === (string) $chosen;
						$html .= sprintf( '<label class="button%s"><input type="radio" class="screen-reader-text" name="%s" value="%s"%s%s>%s</label>', $on ? ' active' : '', esc_attr( $name ), esc_attr( $option ), $on ? ' checked' : '', $disabled, esc_html( $text ) );
						isset( $field['optionDescriptions'][ $option ] ) && $said .= sprintf( '<p class="description" data-w4os-choice="%s"%s>%s</p>', esc_attr( $option ), $on ? '' : ' hidden', esc_html( Texts::t( (string) $field['optionDescriptions'][ $option ] ) ) );
					}

					return '<div class="w4os-chosen">' . $html . '</span>' . $said . '</div>';
				}
				if ( 'radio' === ( $field['widget'] ?? '' ) ) {
					$html = '<fieldset>';
					foreach ( $options as $option => $text ) {
						$more  = isset( $field['optionDescriptions'][ $option ] ) ? '<br><span class="description">' . esc_html( Texts::t( (string) $field['optionDescriptions'][ $option ] ) ) . '</span>' : '';
						$html .= sprintf( '<p><label><input type="radio" name="%s" value="%s"%s%s> %s</label>%s</p>', esc_attr( $name ), esc_attr( $option ), $disabled, (string) $option === (string) $chosen ? ' checked' : '', esc_html( $text ), $more );
					}

					return $html . '</fieldset>';
				}
				$html = '<select' . $common . '>';
				$said = '';
				foreach ( $options as $option => $text ) {
					$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $option ), (string) $option === (string) $chosen ? ' selected' : '', esc_html( $text ) );
					// What each choice means, a choice a line
					isset( $field['optionDescriptions'][ $option ] ) && $said .= '<li><strong>' . esc_html( $text ) . '</strong>: ' . esc_html( Texts::t( (string) $field['optionDescriptions'][ $option ] ) ) . '</li>';
				}

				return $html . '</select>' . ( '' === $said ? '' : '<ul class="w4os-options">' . $said . '</ul>' );
			case 'checkboxes':
				$checked = FormView::checked( $value ?? array() );
				$html    = '<fieldset>';
				foreach ( $options as $option => $text ) {
					$html .= sprintf( '<label><input type="checkbox" name="%s[]" value="%s"%s%s> %s</label><br>', esc_attr( $name ), esc_attr( $option ), $disabled, in_array( $option, $checked, true ) ? ' checked' : '', esc_html( $text ) );
				}

				return $html . '</fieldset>';
			case 'path':
				$base = rtrim( (string) ( $bases[ (string) ( $field['base'] ?? 'site' ) ] ?? '' ), '/' ) . '/';

				return '<code>' . esc_html( $base ) . '</code>' . sprintf( '<input type="text" class="regular-text" value="%s"%s>', esc_attr( (string) ( $value ?? '' ) ), $common );
			case 'secret':
				// A secret the site keeps itself is there, masked, with its Show button; one of the engine is typed again to change it
				if ( is_string( $value ) && '' !== $value && '********' !== $value ) {
					return sprintf( '<span class="w4os-secret"><input type="password" class="regular-text code" autocomplete="off" spellcheck="false" value="%s"%s> <button type="button" class="button" data-w4os-reveal="%s" data-show="%s" data-hide="%s">%s</button></span>', esc_attr( $value ), $common, esc_attr( $id ), esc_attr( Texts::t( 'action_show' ) ), esc_attr( Texts::t( 'action_hide' ) ), esc_html( Texts::t( 'action_show' ) ) );
				}

				return sprintf( '<input type="password" class="regular-text"%s value=""%s>', isset( $field['autocomplete'] ) ? '' : ' autocomplete="new-password"', $common );
			case 'integer':
			case 'number':
				return sprintf( '<input type="number" class="small-text" value="%s"%s>', esc_attr( (string) ( $value ?? '' ) ), $common );
			case 'url':
				if ( 'status_feed' === ( $field['purpose'] ?? '' ) ) {
					// The feeds of the site offered as it is typed, any other address still taken
					$feeds = '';
					foreach ( \W4OS\WP\Feeds::offered() as $address => $title ) {
						$feeds .= sprintf( '<option value="%s" label="%s">', esc_attr( $address ), esc_attr( $title ) );
					}

					return sprintf( '<input type="url" class="regular-text code" value="%s" list="%s-feeds"%s><datalist id="%s-feeds">%s</datalist>', esc_attr( (string) ( $value ?? '' ) ), esc_attr( $id ), $common, esc_attr( $id ), $feeds );
				}
				// no break
			case 'email':
				return sprintf( '<input type="%s" class="regular-text code" value="%s"%s>', esc_attr( $type ), esc_attr( (string) ( $value ?? '' ) ), $common );
			default:
				return sprintf(
					'<input type="text" class="regular-text" value="%s"%s%s>',
					esc_attr( is_scalar( $value ) || null === $value ? (string) $value : implode( ', ', array_map( 'strval', (array) $value ) ) ),
					$common,
					isset( $field['pattern'] ) ? ' pattern="' . esc_attr( (string) $field['pattern'] ) . '"' : ''
				);
		}
	}

	/**
	 * A field `web-address`: its ways as choices, and under them what the way chosen takes: a page of the site among its pages
	 * (its address is what is posted), the path under the base of the helpers, or an address typed.
	 *
	 * @param array<string,mixed> $field
	 * @param array<string,mixed> $value its way, url, path and the base of the helpers
	 */
	private static function webAddress( array $field, array $value, string $name, string $id, string $disabled ): string {
		$ways = (array) ( $field['ways'] ?? array() );
		$base = (string) ( $value['base'] ?? '' );
		// Without helpers, no way through them
		if ( '' === $base ) {
			unset( $ways['helpers'] );
		}
		$way   = (string) ( $value['way'] ?? '' );
		$way   = isset( $ways[ $way ] ) ? $way : (string) array_key_first( $ways );
		$url   = (string) ( $value['url'] ?? '' );
		$parts = array();
		// Not set, what is used all the same: shown in place of nothing
		$default = '' === (string) ( $value['way'] ?? '' ) ? trim( (string) ( $value['default'] ?? '' ) ) : '';
		if ( isset( $ways['page'] ) ) {
			$parts['page'] = self::pages( 'page' === ( $value['way'] ?? '' ) ? $url : '', $name . '[page]', $id . '-page', $disabled, '', true, '' === $default ? Texts::t( (string) ( $field['empty'] ?? $ways['page'] ) ) : self::named( $default ), self::native( $field ) );
		}
		if ( isset( $ways['helpers'] ) ) {
			// The path under the helpers; the whole address shows under the field
			$parts['helpers'] = sprintf( '<input type="text" class="regular-text" id="%s-path" name="%s[path]" value="%s" placeholder="%s" data-w4os-base="%s" data-w4os-default="%s"%s>', esc_attr( $id ), esc_attr( $name ), esc_attr( 'helpers' === ( $value['way'] ?? '' ) ? (string) ( $value['path'] ?? '' ) : '' ), esc_attr( (string) ( $field['helpersPath'] ?? '' ) ), esc_attr( $base ), esc_attr( (string) ( $field['helpersPath'] ?? '' ) ), $disabled );
		}
		if ( isset( $ways['url'] ) ) {
			$example      = self::placeholder( $field );
			$parts['url'] = sprintf( '<input type="url" class="regular-text code" id="%s-url" name="%s[url]" value="%s"%s%s>', esc_attr( $id ), esc_attr( $name ), esc_attr( 'url' === ( $value['way'] ?? '' ) ? $url : '' ), null === $example ? '' : ' placeholder="' . esc_attr( $example ) . '"', $disabled );
		}
		// One line: the ways as a group of buttons, then what the way chosen takes
		$html = '<span class="w4os-web-address"><span class="button-group w4os-ways">';
		foreach ( $ways as $key => $label ) {
			$html .= sprintf(
				'<label class="button%s"><input type="radio" class="screen-reader-text" name="%s[way]" value="%s"%s%s>%s</label>',
				$key === $way ? ' active' : '',
				esc_attr( $name ),
				esc_attr( (string) $key ),
				$key === $way ? ' checked' : '',
				$disabled,
				esc_html( Texts::t( (string) $label ) )
			);
		}
		$html .= '</span>';
		foreach ( $ways as $key => $label ) {
			$html .= sprintf( ' <span class="w4os-way" data-w4os-way="%s"%s>%s</span>', esc_attr( (string) $key ), $key === $way ? '' : ' hidden', $parts[ $key ] ?? '' );
		}
		// The whole address as the grid has it, as the views work it out, not as the way the form offers would make it: an
		// address not set shows none (its default when one is used all the same); the script of the forms keeps it as it is chosen
		$final = FormView::finalUrl( $field, is_array( $field['read'] ?? null ) ? $field['read'] : array( 'way' => $way ) + $value );

		'' === $final && $final = $default;

		return $html . sprintf( '<span class="description w4os-final-url"%s%s>%s</span>', '' === $default ? '' : ' data-w4os-default="' . esc_attr( $default ) . '"', '' === $final ? ' hidden' : '', esc_html( $final ) ) . '</span>';
	}

	/**
	 * Under the label of a field: the link to where a value shown here is set (its `place`), and the link to the page that holds
	 * the other settings of its service (`settings`), each named by its title.
	 *
	 * @param array<string,mixed> $field
	 */
	private static function places( array $field ): string {
		$html = '';
		foreach ( array( 'place', 'settings' ) as $linked ) {
			$to = $field[ $linked ] ?? null;
			if ( is_array( $to ) && is_array( $to['part'] ?? null ) && isset( $to['title'] ) ) {
				$html .= sprintf( '<p class="description w4os-place"><a href="%s">%s</a></p>', esc_url( Layout::url( (array) $to['part'] ) . ( isset( $to['field'] ) ? '#w4os-field-' . rawurlencode( (string) $to['field'] ) : '' ) ), esc_html( Texts::t( (string) $to['title'] ) ) );
			}
		}

		return $html;
	}

	/**
	 * The page WordPress has of its own for what a field is for, '' when it has none.
	 *
	 * @param array<string,mixed> $field
	 */
	private static function native( array $field ): string {
		return (string) \W4OS\WP\Front\SitePages::native( (string) ( $field['purpose'] ?? '' ) );
	}

	/** An address as a chooser names it: the title of the page of the site it is, else the address itself. */
	private static function named( string $address ): string {
		$page = \W4OS\WP\Languages::page( $address );

		return $page > 0 && untrailingslashit( (string) get_permalink( $page ) ) === untrailingslashit( $address ) ? get_the_title( $page ) : $address;
	}

	/**
	 * The box that puts the page of a field in place of the one of WordPress, kept by the site; '' for a field that has none.
	 *
	 * @param array<string,mixed> $field
	 */
	private static function override( array $field, bool $editable ): string {
		$purpose = (string) ( $field['purpose'] ?? '' );
		if ( ! is_array( $field['override'] ?? null ) || ! in_array( $purpose, \W4OS\WP\Front\SitePages::PURPOSES, true ) ) {
			return '';
		}
		$posted = \W4OS\WP\Front\SitePages::OVERRIDES . '[' . $purpose . ']';

		return sprintf(
			'<p class="w4os-override"><label><input type="hidden" name="%1$s" value=""%4$s><input type="checkbox" name="%1$s" value="1"%2$s%4$s> %3$s</label></p>',
			esc_attr( $posted ),
			\W4OS\WP\Front\SitePages::overrides( $purpose ) ? ' checked' : '',
			esc_html( sprintf( Texts::t( (string) ( $field['override']['label'] ?? 'web_address_override' ) ), 'WordPress' ) ),
			$editable ? '' : ' disabled'
		);
	}

	/**
	 * The pages of the site as a menu, each by its address: the one chosen selected; an address that is no page of the list
	 * stays what it is; what an empty choice means shown as its text.
	 */
	private static function pages( string $chosen, string $name, string $id, string $disabled, string $empty = '', bool $searchable = true, string $placeholder = '', string $native = '' ): string {
		$options = '<option value="">' . esc_html( $empty ) . '</option>';
		$found   = false;
		// The page WordPress has of its own for it, first of the choices
		if ( '' !== $native ) {
			$found    = $chosen === $native;
			$options .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $native ), $found ? ' selected' : '', esc_html( sprintf( Texts::t( 'web_address_native' ), 'WordPress' ) ) );
		}
		// A page and its translations are one choice: the original page, in the language of the site by default (else the first
		// language that has it); what is kept is that page, each visitor is shown its own language
		$language = \W4OS\WP\Languages::original();
		$pages    = \W4OS\WP\Languages::grouped( array_map( static fn ( $page ): int => (int) $page->ID, get_pages() ), $language );
		$picked   = '' === $chosen ? 0 : \W4OS\WP\Languages::page( $chosen );
		$picked   = $picked > 0 ? \W4OS\WP\Languages::standing( $picked, $language ) : 0;
		foreach ( $pages as $page ) {
			$address  = (string) get_permalink( $page );
			$selected = '' !== $chosen && $chosen !== $native && ( $page === $picked || untrailingslashit( $address ) === untrailingslashit( $chosen ) );
			$found    = $found || $selected;
			$other    = \W4OS\WP\Languages::of( $page );
			// Its language said when it is not the one of the list
			$title    = str_repeat( '— ', count( get_post_ancestors( $page ) ) ) . get_the_title( $page ) . ( '' !== $other && $other !== $language ? " ($other)" : '' );
			$options .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $address ), $selected ? ' selected' : '', esc_html( $title ) );
		}
		$found || '' === $chosen || $options .= sprintf( '<option value="%1$s" selected>%1$s</option>', esc_attr( $chosen ) );

		// Chosen by typing a part of its name, each shown with its address by the script of the forms (two pages may have one name)
		return sprintf( '<select id="%s" name="%s"%s%s>%s</select>', esc_attr( $id ), esc_attr( $name ), $searchable ? ' data-w4os-searchable' . ( '' === $placeholder ? '' : ' data-w4os-placeholder="' . esc_attr( $placeholder ) . '"' ) : '', $disabled, $options );
	}

	/**
	 * The box that keeps the default of a field (a database the grid has without it, an address).
	 *
	 * @param array<string,mixed> $field
	 */
	private static function useDefault( array $field, bool $checked, string $name, string $id, bool $editable ): string {
		return sprintf(
			'<p><input type="hidden" name="%1$s[useDefault]" value=""><label><input type="checkbox" id="%2$s-default" name="%1$s[useDefault]" value="1" data-w4os-default="%3$s"%4$s%5$s> %6$s</label></p>',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( (string) $field['name'] ),
			$checked ? ' checked' : '',
			$editable ? '' : ' disabled',
			esc_html( Texts::t( (string) $field['fallback'] ) )
		);
	}

	/**
	 * A form whose fields choose among the grid's own (`choices`, a kind: the regions) given the ones the engine read with its
	 * page (`meta.choices`, by field): none where it read none.
	 *
	 * @param array<string,mixed> $form
	 * @param array<string,mixed> $choices by field, each `value` and `label`
	 * @return array<string,mixed>
	 */
	public static function withChoices( array $form, array $choices ): array {
		foreach ( (array) ( $form['fields'] ?? array() ) as $i => $field ) {
			is_string( $field['choices'] ?? null ) && $form['fields'][ $i ]['choices'] = array_values( (array) ( $choices[ (string) $field['name'] ] ?? array() ) );
		}

		return $form;
	}

	/**
	 * A form whose fields show, when left empty, what the engine says they are for this grid (`meta.placeholders` of its page: the
	 * login URI for the addresses of the login).
	 *
	 * @param array<string,mixed>  $form
	 * @param array<string,string> $placeholders by field
	 * @return array<string,mixed>
	 */
	public static function withPlaceholders( array $form, array $placeholders ): array {
		foreach ( (array) ( $form['fields'] ?? array() ) as $i => $field ) {
			$name = (string) ( $field['name'] ?? '' );
			isset( $placeholders[ $name ] ) && is_scalar( $placeholders[ $name ] ) && $form['fields'][ $i ]['placeholderValue'] = (string) $placeholders[ $name ];
		}

		return $form;
	}

	/**
	 * What an empty field shows: what the engine says it is for this grid, its default as it is, an example said as one, else a
	 * text of the catalog.
	 *
	 * @param array<string,mixed> $field
	 */
	private static function placeholder( array $field ): ?string {
		if ( isset( $field['placeholderValue'] ) ) {
			return (string) $field['placeholderValue'];
		}
		if ( isset( $field['default'] ) && is_scalar( $field['default'] ) && ! is_bool( $field['default'] ) ) {
			return (string) $field['default'];
		}
		if ( isset( $field['example'] ) && is_scalar( $field['example'] ) ) {
			return Texts::t( 'example_value', array( (string) $field['example'] ) );
		}

		return isset( $field['placeholder'] ) ? Texts::t( (string) $field['placeholder'] ) : null;
	}

	/**
	 * What a form posted, as FormView::changes() takes it: the lists written one by line as lists.
	 *
	 * @param array<string,mixed> $posted
	 * @return array<string,mixed>
	 */
	public static function posted( FormView $view, array $posted ): array {
		$posted = wp_unslash( $posted );
		foreach ( $view->fields as $field ) {
			$name = (string) $field['name'];
			if ( ! empty( $field['multiple'] ) && in_array( $field['type'] ?? '', array( 'url', 'string', 'avatar' ), true ) && is_string( $posted[ $name ] ?? null ) ) {
				$posted[ $name ] = array_values( array_filter( array_map( 'trim', (array) preg_split( '/\R/', $posted[ $name ] ) ), static fn ( $line ) => '' !== $line ) );
			}
		}

		return $posted;
	}
}
