<?php
/**
 * Field Type Registry
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields;

use RDCFE\Fields\FieldTypes\FieldTypeInterface;
use RDCFE\Fields\FieldTypes\TextField;
use RDCFE\Fields\FieldTypes\TextareaField;
use RDCFE\Fields\FieldTypes\NumberField;
use RDCFE\Fields\FieldTypes\EmailField;
use RDCFE\Fields\FieldTypes\UrlField;
use RDCFE\Fields\FieldTypes\DateField;
use RDCFE\Fields\FieldTypes\TimeField;
use RDCFE\Fields\FieldTypes\DateTimeField;
use RDCFE\Fields\FieldTypes\ColorField;
use RDCFE\Fields\FieldTypes\WysiwygField;
use RDCFE\Fields\FieldTypes\SelectField;
use RDCFE\Fields\FieldTypes\CheckboxField;
use RDCFE\Fields\FieldTypes\RadioField;
use RDCFE\Fields\FieldTypes\ToggleField;
use RDCFE\Fields\FieldTypes\ImageField;
use RDCFE\Fields\FieldTypes\FileField;

/**
 * Class FieldTypeRegistry
 *
 * Registry for field types.
 */
class FieldTypeRegistry {

	/**
	 * Field types the Pro plugin adds. Keep in step with PRO_FIELD_TYPES
	 * in assets/admin/src/lib/pro-features.ts.
	 *
	 * @var array<int, string>
	 */
	public const PRO_FIELD_TYPES = array( 'group', 'repeater', 'gallery', 'icon', 'relationship', 'taxonomy', 'user', 'tab', 'accordion', 'endpoint', 'html' );

	/**
	 * Registered field types.
	 *
	 * @var array<string, FieldTypeInterface>
	 */
	private array $types = array();

	/**
	 * Singleton instance.
	 *
	 * @var FieldTypeRegistry|null
	 */
	private static ?FieldTypeRegistry $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return FieldTypeRegistry
	 */
	public static function get_instance(): FieldTypeRegistry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->register_default_types();
	}

	/**
	 * Register default field types.
	 *
	 * @return void
	 */
	private function register_default_types(): void {
		// Basic fields.
		$this->register( new TextField() );
		$this->register( new TextareaField() );
		$this->register( new NumberField() );
		$this->register( new EmailField() );
		$this->register( new UrlField() );
		$this->register( new DateField() );
		$this->register( new TimeField() );
		$this->register( new DateTimeField() );
		$this->register( new ColorField() );

		// Content fields.
		$this->register( new WysiwygField() );

		// Choice fields.
		$this->register( new SelectField() );
		$this->register( new CheckboxField() );
		$this->register( new RadioField() );
		$this->register( new ToggleField() );

		// Media fields.
		$this->register( new ImageField() );
		$this->register( new FileField() );

		/**
		 * Fires after default field types are registered.
		 *
		 * Pro field types (Group, Repeater, Gallery, etc.) are registered
		 * by the Pro plugin via this hook.
		 *
		 * @since 1.0.0
		 *
		 * @param FieldTypeRegistry $registry The field type registry.
		 */
		do_action( 'rdcfe_register_field_types', $this );
	}

	/**
	 * Register a field type.
	 *
	 * @param FieldTypeInterface $field_type The field type instance.
	 * @return void
	 */
	public function register( FieldTypeInterface $field_type ): void {
		$this->types[ $field_type->get_type() ] = $field_type;
	}

	/**
	 * Get a field type by identifier.
	 *
	 * @param string $type The field type identifier.
	 * @return FieldTypeInterface|null
	 */
	public function get( string $type ): ?FieldTypeInterface {
		return $this->types[ self::normalize_type( $type ) ] ?? null;
	}

	/**
	 * A field saved with an empty type is a text field (the default).
	 *
	 * @param string $type Stored field type.
	 * @return string
	 */
	private static function normalize_type( string $type ): string {
		return '' === $type ? 'text' : $type;
	}

	/**
	 * Check if a field type is registered.
	 *
	 * @param string $type The field type identifier.
	 * @return bool
	 */
	public function has( string $type ): bool {
		return isset( $this->types[ self::normalize_type( $type ) ] );
	}

	/**
	 * Get all registered field types.
	 *
	 * @return array<string, FieldTypeInterface>
	 */
	public function get_all(): array {
		return $this->types;
	}

	/**
	 * Get field types by category.
	 *
	 * @param string $category The category name.
	 * @return array<string, FieldTypeInterface>
	 */
	public function get_by_category( string $category ): array {
		return array_filter(
			$this->types,
			fn( FieldTypeInterface $type ) => $type->get_category() === $category
		);
	}

	/**
	 * Determine whether a given field config should be persisted to the
	 * database by the meta-saving / meta-registration loops.
	 *
	 * Returns false for layout markers (`object_type !== 'field'`) and
	 * for storable=false field types like `html`. Used by every renderer
	 * (`MetaBoxRenderer`, `CPTMetaFieldsManager`, `TaxonomyMetaFieldsManager`,
	 * `OptionsPageRegistrar`) to keep the skip rules in one place.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @return bool
	 */
	public function is_field_storable( array $field ): bool {
		$object_type = $field['object_type'] ?? 'field';
		if ( 'field' !== $object_type ) {
			return false;
		}

		$type       = (string) ( $field['type'] ?? 'text' );
		$field_type = $this->get( $type );

		if ( null === $field_type ) {
			return true;
		}

		if ( method_exists( $field_type, 'is_storable' ) ) {
			return (bool) $field_type->is_storable();
		}

		return true;
	}

	/**
	 * Whether a field's type is not registered right now.
	 *
	 * Happens when a field was made with a Pro type (repeater, group, gallery,
	 * relationship…) and Pro is inactive, or stopped itself. Such a field gets
	 * no input and is never saved, so its stored value stays untouched until
	 * the type is back.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @return bool
	 */
	public function is_field_type_missing( array $field ): bool {
		if ( 'field' !== ( $field['object_type'] ?? 'field' ) ) {
			return false;
		}

		return ! $this->has( (string) ( $field['type'] ?? 'text' ) );
	}

	/**
	 * Whether an admin form save may write this field's value.
	 *
	 * Stricter than {@see is_field_storable()}: a field whose type is missing
	 * is skipped too, because it was not rendered as an input and has no
	 * sanitizer, so writing it would replace the saved data.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @return bool
	 */
	public function can_save_field( array $field ): bool {
		return $this->is_field_storable( $field ) && ! $this->is_field_type_missing( $field );
	}

	/**
	 * Print the note shown in place of a field whose type is missing.
	 *
	 * @param array<string, mixed> $field The field configuration.
	 * @param string               $mode  'div' (default) or 'row' for a two-column form table.
	 * @return void
	 */
	public function render_missing_type_notice( array $field, string $mode = 'div' ): void {
		$label   = (string) ( $field['label'] ?? $field['name'] ?? '' );
		$type    = (string) ( $field['type'] ?? '' );
		$message = in_array( $type, self::PRO_FIELD_TYPES, true )
			? sprintf(
				/* translators: %s: field type, e.g. repeater */
				__( 'This field uses the "%s" field type, which needs Dynamic Fields Engine Pro. Activate Pro to edit it. The saved value is kept.', 'rox-dynamic-cpt-fields-engine' ),
				$type
			)
			: sprintf(
				/* translators: %s: field type */
				__( 'This field uses the "%s" field type, which is not available. The plugin that adds it may be inactive, or the type was mistyped. Change the field\'s type to edit it. The saved value is kept.', 'rox-dynamic-cpt-fields-engine' ),
				$type
			);

		if ( 'row' === $mode ) {
			?>
			<tr class="form-field rdcfe-field--type-missing">
				<th scope="row"><?php echo esc_html( $label ); ?></th>
				<td><p class="description"><?php echo esc_html( $message ); ?></p></td>
			</tr>
			<?php
			return;
		}
		?>
		<div class="rdcfe-field rdcfe-field--type-missing" style="width: 100%;">
			<div class="rdcfe-field__label"><?php echo esc_html( $label ); ?></div>
			<div class="rdcfe-field__input"><p class="description"><?php echo esc_html( $message ); ?></p></div>
		</div>
		<?php
	}

	/**
	 * Get all categories with their field types.
	 *
	 * @return array<string, array<string, FieldTypeInterface>>
	 */
	public function get_categorized(): array {
		$categorized = array();

		foreach ( $this->types as $type => $field_type ) {
			$category = $field_type->get_category();

			if ( ! isset( $categorized[ $category ] ) ) {
				$categorized[ $category ] = array();
			}

			$categorized[ $category ][ $type ] = $field_type;
		}

		return $categorized;
	}
}
