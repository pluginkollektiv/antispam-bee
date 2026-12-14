<?php
/**
 * The Pattern Table field for the admin UI.
 *
 * @package AntispamBee\Admin\Fields
 */

namespace AntispamBee\Admin\Fields;

use AntispamBee\Admin\RenderElement;
use AntispamBee\Helpers\Settings;

/**
 * Lists a set of regular-expression patterns as a table, one checkbox per pattern, alongside its
 * label, description, and the field/regular-expression pairs it matches against.
 */
class PatternTable extends Field implements RenderElement {

	/**
	 * Human-readable labels for the payload fields a pattern can match against.
	 *
	 * @var array<string, string>
	 */
	private static $field_labels = [];

	/**
	 * Render the HTML.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

		$patterns = $this->option['patterns'] ?? [];
		if ( ! is_array( $patterns ) || ! $patterns ) {
			return;
		}

		printf(
			'<p class="asb-pattern-table-label"><strong>%s</strong></p>',
			$this->get_label()
		);

		echo '<table class="widefat striped asb-pattern-table"><thead><tr>';
		printf( '<th scope="col">%s</th>', esc_html__( 'Enabled', 'antispam-bee' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Pattern', 'antispam-bee' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Field and regular expression', 'antispam-bee' ) );
		echo '</tr></thead><tbody>';

		foreach ( $patterns as $slug => $pattern ) {
			if ( ! is_array( $pattern ) ) {
				continue;
			}

			$this->render_row( (string) $slug, $pattern );
		}

		echo '</tbody></table>';

		$this->maybe_show_description();
	}

	/**
	 * Render a single pattern's row.
	 *
	 * @param string                                                                       $slug    Pattern identifier.
	 * @param array{label?: string, description?: string, pattern?: array<string, string>} $pattern Pattern definition.
	 *
	 * @return void
	 */
	private function render_row( string $slug, array $pattern ): void {
		$label       = $pattern['label'] ?? $slug;
		$description = $pattern['description'] ?? '';
		$fields      = is_array( $pattern['pattern'] ?? null ) ? $pattern['pattern'] : [];

		$field_name = esc_attr( $this->get_name() . '[' . $slug . ']' );
		$stored     = $this->get_custom_value( $slug );

		echo '<tr>';

		printf(
			'<td><label><input type="checkbox" name="%1$s" %2$s /><span class="screen-reader-text">%3$s</span></label></td>',
			$field_name,
			checked( 'on', $stored, false ),
			esc_html(
				sprintf(
					/* translators: %s: Pattern name. */
					__( 'Enable "%s"', 'antispam-bee' ),
					$label
				)
			)
		);

		printf(
			'<td><strong>%1$s</strong><p class="description">%2$s</p></td>',
			esc_html( $label ),
			esc_html( $description )
		);

		echo '<td>';
		foreach ( $fields as $field => $regexp ) {
			printf(
				'<div><strong>%1$s:</strong> <code>%2$s</code></div>',
				esc_html( self::get_field_label( (string) $field ) ),
				esc_html( (string) $regexp )
			);
		}
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Get the value stored for a single pattern.
	 *
	 * @param string $key Pattern identifier.
	 *
	 * @return mixed The value stored in the database.
	 */
	protected function get_custom_value( string $key ) {
		$options = Settings::get_option( "{$this->controllable_option_name}", $this->reaction_type );

		return $options[ $key ] ?? null;
	}

	/**
	 * Get the human-readable label for a payload field.
	 *
	 * @param string $field Payload field key (e.g. `body`, `email`).
	 *
	 * @return string The field's label, or the field key itself if it is not recognized.
	 */
	private static function get_field_label( string $field ): string {
		if ( ! self::$field_labels ) {
			self::$field_labels = [
				'ip'        => __( 'IP address', 'antispam-bee' ),
				'host'      => __( 'Website', 'antispam-bee' ),
				'rawurl'    => __( 'Submitted URL', 'antispam-bee' ),
				'body'      => __( 'Comment', 'antispam-bee' ),
				'email'     => __( 'Email address', 'antispam-bee' ),
				'author'    => __( 'Author name', 'antispam-bee' ),
				'useragent' => __( 'User agent', 'antispam-bee' ),
			];
		}

		return self::$field_labels[ $field ] ?? $field;
	}
}
