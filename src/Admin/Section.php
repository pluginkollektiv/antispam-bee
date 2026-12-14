<?php
/**
 * The admin UI section.
 *
 * @package AntispamBee\Admin
 */

namespace AntispamBee\Admin;

use AntispamBee\Admin\Fields\Checkbox;
use AntispamBee\Admin\Fields\CheckboxGroup;
use AntispamBee\Admin\Fields\Field;
use AntispamBee\Admin\Fields\Inline;
use AntispamBee\Admin\Fields\PatternTable;
use AntispamBee\Admin\Fields\Select;
use AntispamBee\Admin\Fields\Text;
use AntispamBee\Admin\Fields\Textarea;
use AntispamBee\Interfaces\Controllable;

/**
 * Sections for admin.
 */
class Section {
	/**
	 * Name.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Title.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * Description.
	 *
	 * @var string
	 */
	private $description;

	/**
	 * Fields.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $rows = [];

	/**
	 * Reaction type.
	 *
	 * @var string
	 */
	private $reaction_type;


	/**
	 * Initialize the tab.
	 *
	 * @param string $slug          The slug of the tab.
	 * @param string $title         Title for the tab.
	 * @param string $description   Description of the tab.
	 * @param string $reaction_type Reaction type (e.g. comment, trackback).
	 */
	public function __construct( string $slug, string $title, string $description = '', string $reaction_type = '' ) {
		$this->slug          = $slug;
		$this->title         = $title;
		$this->description   = $description;
		$this->reaction_type = $reaction_type;
	}

	/**
	 * Add controllable items to section.
	 *
	 * @param class-string<Controllable>[]|null $controllables A list of controllable items to add.
	 *
	 * @return void
	 */
	public function add_controllables( ?array $controllables ): void {
		if ( ! empty( $controllables ) ) {
			$this->generate_fields( $controllables );
		}
	}

	/**
	 * Generate settings fields for a list of controllable items.
	 *
	 * @param class-string<Controllable>[] $controllables A list of controllable items to add.
	 *
	 * @return void
	 */
	private function generate_fields( array $controllables ): void {
		foreach ( $controllables as $controllable ) {
			$label       = $controllable::get_label();
			$description = $controllable::get_description();
			$fields      = [];
			if ( ! $controllable::only_print_custom_options() ) {
				$fields[] = $this->generate_field(
					[
						'type'        => 'checkbox',
						'option_name' => 'active',
						'label'       => $label,
						'description' => $description,
					],
					$controllable
				);
			}

			$options = $controllable::get_options();
			if ( ! empty( $options ) ) {
				foreach ( $options as $option ) {
					$valid_for = $option['valid_for'] ?? null;
					if ( null !== $valid_for && $this->reaction_type !== $valid_for ) {
						continue;
					}
					$fields[] = $this->generate_field( $option, $controllable );
				}
			}

			$this->rows[] = [
				'label'  => $controllable::get_name(),
				'fields' => array_filter( $fields ),
			];
		}
	}

	/**
	 * Get the description.
	 *
	 * @return string The section description.
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Generate field for a controllable item's option.
	 *
	 * @param array  $option       Option name.
	 * @param string $controllable Controllable item (class name).
	 *
	 * @phpstan-param array<string, mixed>       $option
	 * @phpstan-param class-string<Controllable> $controllable
	 *
	 * @return Checkbox|CheckboxGroup|Inline|PatternTable|Select|Text|Textarea|null The generated field, or null if the type is missing or invalid.
	 */
	private function generate_field( array $option, string $controllable ): ?Field {
		switch ( $option['type'] ) {
			case 'input':
				return new Text( $this->reaction_type, $option, $controllable );
			case 'select':
				return new Select( $this->reaction_type, $option, $controllable );
			case 'textarea':
				return new Textarea( $this->reaction_type, $option, $controllable );
			case 'checkbox':
				return new Checkbox( $this->reaction_type, $option, $controllable );
			case 'checkbox-group':
				return new CheckboxGroup( $this->reaction_type, $option, $controllable );
			case 'pattern-table':
				return new PatternTable( $this->reaction_type, $option, $controllable );
			case 'inline':
				return new Inline( $this->reaction_type, $option, $controllable );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( 'Missing or invalid `type` for field' );

		return null;
	}

	/**
	 * Print the UI element.
	 *
	 * @return void
	 */
	public function get_callback(): void {
		if ( ! empty( $this->description ) ) {
			printf(
				'<p>%s</p>',
				wp_kses_post( $this->get_description() )
			);
		}
	}

	/**
	 * Render the settings section.
	 */
	public function render(): void {
		$page = SettingsPage::SETTINGS_PAGE_SLUG . '_' . $this->reaction_type;

		add_settings_section(
			$this->get_slug(),
			$this->get_title(),
			[
				$this,
				'get_callback',
			],
			$page
		);

		foreach ( $this->get_rows() as $row ) {
			add_settings_field(
				'asb-row-' . wp_generate_uuid4(),
				$row['label'],
				function () use ( $row ): void {
					$this->render_row_fields( $row );
				},
				$page,
				$this->get_slug()
			);
		}
	}

	/**
	 * Get the slug.
	 *
	 * @return string The section slug.
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Get the title.
	 *
	 * @return string The section title.
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Get the rows.
	 *
	 * @return array<int, array<string, mixed>> The rows of the section.
	 */
	public function get_rows(): array {
		return $this->rows;
	}

	/**
	 * Render the fields for a row.
	 *
	 * @param array<string, mixed> $row Row of fields.
	 */
	protected function render_row_fields( array $row ): void {
		foreach ( $row['fields'] as $key => $field ) {
			$field->render();

			// Add linebreak after field if not (last and not checkbox without label).
			if ( ( count( $row['fields'] ) - 1 ) !== $key ) {
				if ( $field instanceof Checkbox && empty( $field->get_label() ) ) {
					continue;
				}
				echo '<br>';
			}
		}
	}
}
