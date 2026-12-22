<?php
/**
 * MCP Content Fields
 *
 * What the content tools may touch: which post types, and which fields a post of
 * that type has. Fields come from two places, as on the edit screen: the post type
 * configuration's own `meta_fields`, and every published field group whose location
 * rules match the post. Values are checked the way the edit screen checks them.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Services;

use RDCFE\Config\ConfigPostType;
use RDCFE\Config\ConfigRepository;
use RDCFE\Fields\FieldTypeRegistry;
use RDCFE\Fields\LocationMatcher;
use RDCFE\Plugin;
use Throwable;
use WP_Error;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ContentFields
 */
class ContentFields {

	/**
	 * Statuses the content tools may set.
	 */
	public const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Post types the content tools never touch, whatever a field group says.
	 */
	private const EXCLUDED = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' );

	/**
	 * Field types that hold one value, never a list.
	 */
	private const SCALAR_TYPES = array( 'text', 'textarea', 'number', 'email', 'url', 'password', 'date', 'time', 'date_time_picker', 'datetime', 'color', 'color_picker', 'wysiwyg', 'radio', 'toggle', 'true_false' );

	/**
	 * Field config keys worth showing to the model, besides name, label, type and required.
	 */
	private const DESCRIBED_KEYS = array( 'instructions', 'placeholder', 'default_value', 'multiple', 'min', 'max', 'step', 'return_format', 'date_format', 'sub_fields', 'post_type', 'taxonomy', 'roles' );

	/**
	 * Field types whose value is one or more ids.
	 */
	private const ID_TYPES = array( 'image', 'file', 'gallery', 'relationship', 'user', 'taxonomy' );

	/**
	 * Published field groups, database and local.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $groups = null;

	/**
	 * Own fields of the post types a published DFE configuration registers, by slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>|null
	 */
	private ?array $own_fields = null;

	/**
	 * Own fields of the taxonomies a published DFE configuration registers, by slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>|null
	 */
	private ?array $own_term_fields = null;

	/**
	 * Location matcher.
	 *
	 * @var LocationMatcher|null
	 */
	private ?LocationMatcher $matcher = null;

	/**
	 * Post types the content tools may work with, slug => label.
	 *
	 * A post type counts when a published DFE post type configuration registers it,
	 * or when it has an admin screen and a published field group targets it.
	 *
	 * @return array<string, string>
	 */
	public function post_types(): array {
		$types = array();

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			$slug = (string) $slug;

			if ( ! $this->is_allowed( $slug ) ) {
				continue;
			}

			$types[ $slug ] = (string) ( $object->labels->name ?? $object->label ?? $slug );
		}

		return $types;
	}

	/**
	 * Whether the content tools may work with this post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public function is_allowed( string $post_type ): bool {
		if ( '' === $post_type || ! post_type_exists( $post_type ) || in_array( $post_type, self::EXCLUDED, true ) || ConfigPostType::POST_TYPE === $post_type ) {
			return false;
		}

		if ( array_key_exists( $post_type, $this->own_fields() ) ) {
			return true;
		}

		$object = get_post_type_object( $post_type );

		if ( ! $object || empty( $object->show_ui ) ) {
			return false;
		}

		$context = $this->context_for_new( $post_type, 'publish' );

		foreach ( $this->groups() as $group ) {
			$data = (array) ( $group['data'] ?? array() );

			// A group naming the post type counts even when its other rules (terms,
			// author, role) only match some posts of it.
			if ( self::names_post_type( $data, $post_type ) || $this->matcher()->matches( $data, $context ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a field group has a rule "post type is <slug>" in any of its rule groups.
	 *
	 * @param array<string, mixed> $data      Field group data.
	 * @param string               $post_type Post type slug.
	 * @return bool
	 */
	private static function names_post_type( array $data, string $post_type ): bool {
		foreach ( LocationMatcher::normalize_location_groups( (array) ( $data['location'] ?? array() ) ) as $rules ) {
			foreach ( $rules as $rule ) {
				if ( 'post_type' === ( $rule['param'] ?? '' ) && '==' === ( $rule['operator'] ?? '' ) && $post_type === ( $rule['value'] ?? '' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Run the location context filter, so Pro adds its keys (post_author, the flat
	 * post_taxonomy list, current_user_role) the same way as on the edit screen.
	 *
	 * @param array<string, mixed> $context Context.
	 * @param WP_Post              $post    Post (a stand-in for a new post).
	 * @return array<string, mixed>
	 */
	private static function filter_context( array $context, WP_Post $post ): array {
		/** This filter is documented in app/Fields/LocationMatcher.php */
		return (array) apply_filters( 'rdcfe_location_post_context', $context, $post );
	}

	/**
	 * Location context for a post that does not exist yet.
	 *
	 * @param string                  $post_type Post type.
	 * @param string                  $status    Status it will get.
	 * @param array<string, int[]>    $terms     Term ids it will get, by taxonomy.
	 * @return array<string, mixed>
	 */
	public function context_for_new( string $post_type, string $status, array $terms = array() ): array {
		$context = array(
			'post_id'       => 0,
			'post_type'     => $post_type,
			'post_status'   => $status,
			'post_template' => '',
			'post_format'   => 'standard',
			'page_parent'   => 0,
			'current_user'  => get_current_user_id(),
		);

		foreach ( get_object_taxonomies( $post_type ) as $taxonomy ) {
			$context[ 'post_taxonomy_' . $taxonomy ] = array_map( 'intval', $terms[ $taxonomy ] ?? array() );
		}

		// A stand-in post, as the filter expects one: the current user will be its author.
		$stand_in = new WP_Post(
			(object) array(
				'ID'          => 0,
				'post_type'   => $post_type,
				'post_status' => $status,
				'post_author' => (string) get_current_user_id(),
				'post_parent' => 0,
			)
		);

		return self::filter_context( $context, $stand_in );
	}

	/**
	 * Location context for an existing post, with the terms it is about to get.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, int[]> $terms Term ids by taxonomy that replace the current ones.
	 * @return array<string, mixed>
	 */
	public function context_for_post( WP_Post $post, array $terms = array() ): array {
		$context = $this->matcher()->build_post_context( $post );

		if ( array() === $terms ) {
			return $context;
		}

		foreach ( $terms as $taxonomy => $ids ) {
			$context[ 'post_taxonomy_' . $taxonomy ] = array_map( 'intval', $ids );
		}

		// Again, so keys built from the terms (Pro's flat post_taxonomy) use the new ones.
		return self::filter_context( $context, $post );
	}

	/**
	 * Storable fields of a post, name => field config with `_source` added.
	 *
	 * The post type's own fields come first; a name already listed is not repeated.
	 *
	 * @param string               $post_type Post type.
	 * @param array<string, mixed> $context   Location context of the post.
	 * @return array<string, array<string, mixed>>
	 */
	public function fields( string $post_type, array $context ): array {
		return $this->collect( $this->own_fields()[ $post_type ] ?? array(), 'post type', $context );
	}

	/**
	 * Taxonomies the term tools may work with, slug => label.
	 *
	 * A taxonomy counts when a published DFE taxonomy configuration registers it, or
	 * when it has an admin screen and a published field group targets its terms.
	 *
	 * @return array<string, string>
	 */
	public function taxonomies(): array {
		$out = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			if ( $this->taxonomy_allowed( (string) $slug ) ) {
				$out[ (string) $slug ] = (string) ( $object->labels->name ?? $object->label ?? $slug );
			}
		}

		return $out;
	}

	/**
	 * Whether the term tools may work with this taxonomy.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public function taxonomy_allowed( string $taxonomy ): bool {
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		if ( array_key_exists( $taxonomy, $this->own_term_fields() ) ) {
			return true;
		}

		$object = get_taxonomy( $taxonomy );

		if ( ! $object || empty( $object->show_ui ) ) {
			return false;
		}

		$context = $this->term_context( null, $taxonomy );

		foreach ( $this->groups() as $group ) {
			if ( $this->matcher()->matches( (array) ( $group['data'] ?? array() ), $context ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Location context of a term (or of a new term of a taxonomy).
	 *
	 * @param \WP_Term|null $term     Term, or null for a new one.
	 * @param string        $taxonomy Taxonomy of a new term.
	 * @return array<string, mixed>
	 */
	public function term_context( ?\WP_Term $term, string $taxonomy ): array {
		if ( null !== $term ) {
			return $this->matcher()->build_term_context( $term );
		}

		return array(
			'term_id'      => 0,
			'taxonomy'     => $taxonomy,
			'current_user' => get_current_user_id(),
		);
	}

	/**
	 * Storable fields of a term, name => field config with `_source` added.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $context  Location context of the term.
	 * @return array<string, array<string, mixed>>
	 */
	public function term_fields( string $taxonomy, array $context ): array {
		return $this->collect( $this->own_term_fields()[ $taxonomy ] ?? array(), 'taxonomy', $context );
	}

	/**
	 * Published options pages, by menu slug.
	 *
	 * @return array<string, array<string, mixed>> Menu slug => configuration (id, title, data).
	 */
	public function options_pages(): array {
		$out = array();

		foreach ( ( new ConfigRepository() )->get_all( 'options_page', 'publish' ) as $config ) {
			$data = (array) ( $config['data'] ?? array() );
			$slug = function_exists( 'rdcfe_resolve_options_page_menu_slug' )
				? (string) rdcfe_resolve_options_page_menu_slug( $config, $data )
				: (string) ( $data['menu_slug'] ?? '' );

			if ( '' !== $slug ) {
				$out[ $slug ] = $config;
			}
		}

		return $out;
	}

	/**
	 * Storable fields of an options page, name => field config with `_source` added.
	 *
	 * @param array<string, mixed> $config    Options page configuration.
	 * @param string               $menu_slug Its menu slug.
	 * @return array<string, array<string, mixed>>
	 */
	public function options_fields( array $config, string $menu_slug ): array {
		$own = array_values( array_filter( (array) ( $config['data']['meta_fields'] ?? array() ), 'is_array' ) );

		return $this->collect( $own, 'options page', $this->matcher()->build_options_context( $menu_slug ) );
	}

	/**
	 * Save one checked value on a term, as the term screen does.
	 *
	 * @param int                  $term_id Term id.
	 * @param array<string, mixed> $field   Field config.
	 * @param mixed                $value   Checked value; empty clears it.
	 * @return void
	 */
	public static function save_term( int $term_id, array $field, mixed $value ): void {
		$meta_key = (string) $field['name'];

		if ( '' === $value || null === $value || ( is_array( $value ) && empty( $value ) ) ) {
			delete_term_meta( $term_id, $meta_key );
		} else {
			// wp_slash(): update_term_meta() unslashes, which would strip backslashes out of JSON values.
			update_term_meta( $term_id, $meta_key, wp_slash( $value ) );
		}
	}

	/**
	 * Own fields first, then the fields of every published field group matching the context.
	 *
	 * @param array<int, mixed>    $own        Own fields of the object type.
	 * @param string               $own_source Where the own fields come from.
	 * @param array<string, mixed> $context    Location context.
	 * @return array<string, array<string, mixed>>
	 */
	private function collect( array $own, string $own_source, array $context ): array {
		$fields = array();

		foreach ( $own as $field ) {
			$this->add_field( $fields, $field, $own_source );
		}

		foreach ( $this->groups() as $group ) {
			$data = (array) ( $group['data'] ?? array() );

			if ( ! $this->matcher()->matches( $data, $context ) ) {
				continue;
			}

			$title = (string) ( $data['title'] ?? $group['title'] ?? '' );

			foreach ( (array) ( $data['fields'] ?? array() ) as $field ) {
				$this->add_field( $fields, $field, sprintf( 'field group "%s"', $title ) );
			}
		}

		return $fields;
	}

	/**
	 * A field as the model sees it.
	 *
	 * @param array<string, mixed> $field Field config with `_source`.
	 * @return array<string, mixed>
	 */
	public static function describe( array $field ): array {
		$out = array(
			'name'     => (string) $field['name'],
			'label'    => (string) ( $field['label'] ?? $field['name'] ),
			'type'     => (string) ( $field['type'] ?? 'text' ),
			'required' => ! empty( $field['required'] ),
			'source'   => (string) ( $field['_source'] ?? '' ),
		);

		foreach ( self::DESCRIBED_KEYS as $key ) {
			if ( ! isset( $field[ $key ] ) || '' === $field[ $key ] || array() === $field[ $key ] ) {
				continue;
			}

			$out[ $key ] = 'sub_fields' === $key ? self::describe_sub_fields( (array) $field[ $key ] ) : $field[ $key ];
		}

		$choices = self::field_choices( $field );

		if ( array() !== $choices ) {
			$out['choices'] = $choices;
		}

		$out['value_format'] = self::value_format( $field );

		return $out;
	}

	/**
	 * Check one value the way the edit screen does, and return it as it will be saved.
	 *
	 * An empty value means "clear the field" (refused for a required field). A value the
	 * field type would silently drop (a choice that does not exist, an id that is not an
	 * image) is refused instead of being saved empty.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @param mixed                $value Value from the client.
	 * @return mixed Value to save ('' to clear), or WP_Error.
	 */
	public function check( array $field, mixed $value ): mixed {
		$name  = (string) ( $field['name'] ?? '' );
		$label = (string) ( $field['label'] ?? $name );
		$type  = (string) ( $field['type'] ?? 'text' );

		if ( self::is_empty( $value ) ) {
			if ( ! empty( $field['required'] ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s is required.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			return '';
		}

		if ( in_array( $type, array( 'repeater', 'group' ), true ) ) {
			return $this->check_structured( $field, $value );
		}

		$ids = null;

		if ( in_array( $type, self::ID_TYPES, true ) ) {
			$ids = self::ids( $value );

			if ( null === $ids ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s takes ids (a number, or a list of numbers).', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			// 0, "0", [0] or "[]" hold no id: the field is cleared, as an empty value would.
			if ( array() === $ids ) {
				if ( ! empty( $field['required'] ) ) {
					/* translators: %s: field label */
					return $this->error( $name, sprintf( __( '%s is required.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
				}

				return '';
			}

			if ( count( $ids ) > 1 && ! self::takes_many( $field ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s takes one id, not a list.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			$max = (int) ( $field['max'] ?? 0 );

			if ( $max > 0 && count( $ids ) > $max ) {
				/* translators: 1: field label, 2: maximum */
				return $this->error( $name, sprintf( __( '%1$s takes at most %2$d ids.', 'rox-dynamic-cpt-fields-engine' ), $label, $max ) );
			}

			$value = self::takes_many( $field ) || in_array( $type, array( 'relationship', 'user', 'taxonomy' ), true ) ? $ids : $ids[0];
		}

		if ( is_array( $value ) && in_array( $type, self::SCALAR_TYPES, true ) ) {
			/* translators: %s: field label */
			return $this->error( $name, sprintf( __( '%s takes a single value, not a list.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
		}

		if ( ! is_array( $value ) ) {
			$text = trim( is_bool( $value ) ? ( $value ? '1' : '' ) : (string) $value );

			if ( 'url' === $type && ! filter_var( $text, FILTER_VALIDATE_URL ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s must be a valid URL.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			if ( 'email' === $type && ! is_email( $text ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s must be a valid email address.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			if ( 'date' === $type && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $text ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s must be a date as YYYY-MM-DD.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}

			if ( 'number' === $type && ! is_numeric( $text ) ) {
				/* translators: %s: field label */
				return $this->error( $name, sprintf( __( '%s must be a number.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
			}
		}

		if ( in_array( $type, array( 'toggle', 'true_false' ), true ) && ! is_bool( $value ) ) {
			// "false" or "off" must not become true, as a plain (bool) cast would make it.
			$value = rest_sanitize_boolean( is_scalar( $value ) ? (string) $value : '' );
		}

		$registry    = FieldTypeRegistry::get_instance();
		$field_type  = $registry->get( $type ) ?? $registry->get( 'text' );
		$field['id'] = $field['id'] ?? $name;

		try {
			$clean = null !== $field_type ? $field_type->sanitize( $value, $field ) : sanitize_text_field( (string) $value );
			$valid = null !== $field_type ? $field_type->validate( $clean, $field ) : true;
		} catch ( Throwable $e ) {
			/* translators: %s: field label */
			return $this->error( $name, sprintf( __( '%s: this value has the wrong shape for the field type.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
		}

		if ( is_wp_error( $valid ) ) {
			return $this->error( $name, $valid->get_error_message() );
		}

		if ( 'number' === $type && is_numeric( $value ) && is_numeric( $clean ) && (float) $value !== (float) $clean ) {
			return $this->error(
				$name,
				sprintf(
					/* translators: 1: field label, 2: value, 3: value it would be saved as */
					__( '%1$s would save %2$s as %3$s: the field takes whole numbers only (its step is 1). Send a whole number, or change the field\'s step first.', 'rox-dynamic-cpt-fields-engine' ),
					$label,
					(string) $value,
					(string) $clean
				)
			);
		}

		if ( null !== $ids ) {
			$dropped = array_values( array_diff( $ids, (array) self::ids( $clean ) ) );

			if ( array() !== $dropped ) {
				return $this->error(
					$name,
					sprintf(
						/* translators: 1: field label, 2: ids, 3: what they must be */
						__( '%1$s: these ids are not accepted: %2$s. Each must be %3$s.', 'rox-dynamic-cpt-fields-engine' ),
						$label,
						implode( ', ', $dropped ),
						self::id_rule( $field )
					)
				);
			}

			return $clean;
		}

		if ( self::lost_something( $value, $clean ) && ! in_array( $type, array( 'toggle', 'true_false' ), true ) ) {
			return $this->error(
				$name,
				sprintf(
					/* translators: 1: field label, 2: field type */
					__( '%1$s: part or all of this value is not accepted by a %2$s field (for example a choice that does not exist, or an id that is not an image in the Media Library). Check the field with list-posts or get-post.', 'rox-dynamic-cpt-fields-engine' ),
					$label,
					$type
				)
			);
		}

		return $clean;
	}

	/**
	 * Check a repeater (list of rows) or group (one object) sub-field by sub-field.
	 *
	 * The field types would silently drop sub-field names they do not know and save a
	 * bad sub-value empty; here every sub-value goes through check() and unknown names
	 * are refused.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @param mixed                $value Rows (repeater) or object (group), or their JSON.
	 * @return mixed Value to save (JSON from the field type), or WP_Error.
	 */
	private function check_structured( array $field, mixed $value ): mixed {
		$name   = (string) ( $field['name'] ?? '' );
		$label  = (string) ( $field['label'] ?? $name );
		$repeat = 'repeater' === ( $field['type'] ?? '' );

		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}

		if ( is_object( $value ) ) {
			$value = json_decode( (string) wp_json_encode( $value ), true );
		}

		$rows = $repeat ? $value : array( $value );

		if ( ! is_array( $rows ) || ( $repeat && ! array_is_list( $rows ) ) ) {
			return $this->error(
				$name,
				$repeat
					/* translators: %s: field label */
					? sprintf( __( '%s takes a list of rows, each an object of sub-field values: [ { "sub_field": value } ].', 'rox-dynamic-cpt-fields-engine' ), $label )
					/* translators: %s: field label */
					: sprintf( __( '%s takes an object of sub-field values: { "sub_field": value }.', 'rox-dynamic-cpt-fields-engine' ), $label )
			);
		}

		$subs = array();

		foreach ( (array) ( $field['sub_fields'] ?? array() ) as $sub ) {
			if ( is_array( $sub ) && ! empty( $sub['name'] ) && FieldTypeRegistry::get_instance()->is_field_storable( $sub ) ) {
				$subs[ (string) $sub['name'] ] = $sub;
			}
		}

		$errors = array();
		$clean  = array();

		foreach ( array_values( $rows ) as $i => $row ) {
			$where = $repeat ? sprintf( '%s, row %d', $label, $i + 1 ) : $label;

			if ( ! is_array( $row ) || ( array() !== $row && array_is_list( $row ) ) ) {
				/* translators: %s: where */
				$errors[] = sprintf( __( '%s: must be an object of sub-field values.', 'rox-dynamic-cpt-fields-engine' ), $where );
				continue;
			}

			foreach ( array_keys( $row ) as $key ) {
				if ( ! isset( $subs[ (string) $key ] ) ) {
					$guess    = self::closest( (string) $key, array_keys( $subs ) );
					$errors[] = null === $guess
						/* translators: 1: where, 2: sub-field name, 3: list of sub-fields */
						? sprintf( __( '%1$s: "%2$s" is not a sub-field (sub-fields: %3$s).', 'rox-dynamic-cpt-fields-engine' ), $where, (string) $key, implode( ', ', array_keys( $subs ) ) )
						/* translators: 1: where, 2: sub-field name, 3: suggestion */
						: sprintf( __( '%1$s: "%2$s" is not a sub-field (did you mean "%3$s"?).', 'rox-dynamic-cpt-fields-engine' ), $where, (string) $key, $guess );
				}
			}

			$clean_row = array();

			foreach ( $subs as $sub_name => $sub ) {
				$checked = $this->check( $sub, $row[ $sub_name ] ?? null );

				if ( is_wp_error( $checked ) ) {
					$errors[] = $where . ': ' . $checked->get_error_message();
					continue;
				}

				$clean_row[ $sub_name ] = $checked;
			}

			$clean[] = $clean_row;
		}

		if ( $repeat ) {
			$min = (int) ( $field['min'] ?? 0 );
			$max = (int) ( $field['max'] ?? 0 );

			if ( $min > 0 && count( $rows ) < $min ) {
				/* translators: 1: field label, 2: minimum */
				$errors[] = sprintf( __( '%1$s needs at least %2$d rows.', 'rox-dynamic-cpt-fields-engine' ), $label, $min );
			}

			if ( $max > 0 && count( $rows ) > $max ) {
				/* translators: 1: field label, 2: maximum */
				$errors[] = sprintf( __( '%1$s takes at most %2$d rows.', 'rox-dynamic-cpt-fields-engine' ), $label, $max );
			}
		}

		if ( array() !== $errors ) {
			return $this->error( $name, implode( ' ', $errors ) );
		}

		$field_type = FieldTypeRegistry::get_instance()->get( (string) $field['type'] );

		if ( null === $field_type ) {
			/* translators: %s: field label */
			return $this->error( $name, sprintf( __( '%s needs the Pro plugin, which is not active.', 'rox-dynamic-cpt-fields-engine' ), $label ) );
		}

		$value = $repeat ? $clean : ( $clean[0] ?? array() );
		$saved = $field_type->sanitize( $value, $field );
		$valid = $field_type->validate( $saved, $field );

		if ( is_wp_error( $valid ) ) {
			return $this->error( $name, $valid->get_error_message() );
		}

		return $saved;
	}

	/**
	 * Ids from a number, a list, a comma-separated string or a JSON list; null when it is none of these.
	 *
	 * @param mixed $value Value.
	 * @return array<int, int>|null
	 */
	private static function ids( mixed $value ): ?array {
		// 0 clears the field; a negative number is no id, so it is refused (null).
		if ( is_int( $value ) ) {
			return $value > 0 ? array( $value ) : ( 0 === $value ? array() : null );
		}

		if ( is_string( $value ) && ctype_digit( trim( $value ) ) ) {
			return (int) $value > 0 ? array( (int) $value ) : array();
		}

		if ( is_string( $value ) ) {
			$trim = trim( $value );

			if ( '' === $trim ) {
				return array();
			}

			$decoded = str_starts_with( $trim, '[' ) ? json_decode( $trim, true ) : explode( ',', $trim );
			$value   = is_array( $decoded ) ? $decoded : null;
		}

		if ( ! is_array( $value ) ) {
			return null;
		}

		$out = array();

		foreach ( $value as $item ) {
			if ( is_int( $item ) || ( is_string( $item ) && ctype_digit( trim( $item ) ) ) ) {
				$out[] = (int) $item;
			} elseif ( is_array( $item ) && isset( $item['id'] ) && is_numeric( $item['id'] ) ) {
				$out[] = (int) $item['id'];
			} else {
				return null;
			}
		}

		if ( array() !== array_filter( $out, static fn( int $id ) => $id < 0 ) ) {
			return null;
		}

		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Whether an id field takes several ids.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return bool
	 */
	private static function takes_many( array $field ): bool {
		return 'gallery' === ( $field['type'] ?? '' ) || ! empty( $field['multiple'] );
	}

	/**
	 * What an id of this field must be, for messages.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return string
	 */
	private static function id_rule( array $field ): string {
		switch ( $field['type'] ?? '' ) {
			case 'image':
			case 'gallery':
				return __( 'an image in the Media Library (import-media can add one)', 'rox-dynamic-cpt-fields-engine' );
			case 'file':
				return __( 'a file in the Media Library, of an allowed type', 'rox-dynamic-cpt-fields-engine' );
			case 'relationship':
				/* translators: %s: post types */
				return sprintf( __( 'a post of: %s', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', (array) ( $field['post_type'] ?? array( 'post' ) ) ) );
			case 'user':
				$roles = (array) ( $field['roles'] ?? array() );
				/* translators: %s: roles */
				return array() === array_filter( $roles ) ? __( 'an existing user', 'rox-dynamic-cpt-fields-engine' ) : sprintf( __( 'a user with one of the roles: %s', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $roles ) );
			case 'taxonomy':
				/* translators: %s: taxonomy */
				return sprintf( __( 'a term of the taxonomy "%s"', 'rox-dynamic-cpt-fields-engine' ), (string) ( $field['taxonomy'] ?? 'category' ) );
		}

		return __( 'a valid id', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * How a value of this field type is sent, for the model.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return string
	 */
	private static function value_format( array $field ): string {
		$many = self::takes_many( $field );

		switch ( $field['type'] ?? '' ) {
			case 'repeater':
				return 'A list of rows, each an object of sub-field values: [ { "sub_field": value, ... } ]. Each sub-value follows its own type.';
			case 'group':
				return 'An object of sub-field values: { "sub_field": value, ... }.';
			case 'gallery':
				return 'A list of Media Library image ids: [12, 15].';
			case 'image':
				return $many ? 'A list of Media Library image ids: [12, 15].' : 'One Media Library image id: 12.';
			case 'file':
				return 'One Media Library attachment id: 12.';
			case 'icon':
				return 'A Lucide icon name: "map-pin", or a Media Library image id: "12".';
			case 'relationship':
				return $many ? 'A list of post ids: [5, 9].' : 'One post id: 5.';
			case 'user':
				return $many ? 'A list of user ids: [1, 3].' : 'One user id: 1.';
			case 'taxonomy':
				return $many ? 'A list of term ids: [4, 7].' : 'One term id: 4.';
			case 'checkbox':
				return 'A list of choice keys: ["a", "b"].';
			case 'select':
				return $many ? 'A list of choice keys: ["a", "b"].' : 'One choice key: "a".';
			case 'radio':
				return 'One choice key: "a".';
			case 'toggle':
			case 'true_false':
				return 'true or false.';
			case 'number':
				return 'A number.';
			case 'date':
				return 'A date as "YYYY-MM-DD".';
		}

		return 'Text.';
	}

	/**
	 * A saved value in the form the tools take it (lists and objects decoded).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @param mixed                $value Saved value.
	 * @return mixed
	 */
	public static function display( array $field, mixed $value ): mixed {
		$type = (string) ( $field['type'] ?? 'text' );

		if ( in_array( $type, array( 'repeater', 'group' ), true ) ) {
			$data = is_string( $value ) ? json_decode( $value, true ) : $value;

			if ( ! is_array( $data ) ) {
				return 'repeater' === $type ? array() : (object) array();
			}

			$subs = array();

			foreach ( (array) ( $field['sub_fields'] ?? array() ) as $sub ) {
				if ( is_array( $sub ) && ! empty( $sub['name'] ) ) {
					$subs[ (string) $sub['name'] ] = $sub;
				}
			}

			$rows = 'repeater' === $type ? $data : array( $data );

			foreach ( $rows as $i => $row ) {
				foreach ( (array) $row as $key => $sub_value ) {
					if ( isset( $subs[ $key ] ) && is_array( $rows[ $i ] ) ) {
						$rows[ $i ][ $key ] = self::display( $subs[ $key ], $sub_value );
					}
				}
			}

			return 'repeater' === $type ? array_values( $rows ) : (object) ( $rows[0] ?? array() );
		}

		if ( in_array( $type, self::ID_TYPES, true ) ) {
			$ids = self::ids( $value ) ?? array();

			return self::takes_many( $field ) || in_array( $type, array( 'relationship', 'user', 'taxonomy' ), true ) && count( $ids ) > 1 ? $ids : ( $ids[0] ?? null );
		}

		return $value;
	}

	/**
	 * Closest name, for "did you mean".
	 *
	 * @param string             $name    Name sent.
	 * @param array<int, string> $choices Known names.
	 * @return string|null
	 */
	private static function closest( string $name, array $choices ): ?string {
		$best  = null;
		$score = PHP_INT_MAX;

		foreach ( $choices as $choice ) {
			$distance = levenshtein( strtolower( $name ), strtolower( (string) $choice ) );

			if ( $distance < $score ) {
				$score = $distance;
				$best  = (string) $choice;
			}
		}

		return null !== $best && $score <= max( 2, (int) floor( strlen( $name ) / 3 ) ) ? $best : null;
	}

	/**
	 * Whether a value counts as empty.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_empty( mixed $value ): bool {
		if ( null === $value || '' === $value ) {
			return true;
		}

		if ( is_string( $value ) ) {
			return '' === trim( $value );
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( ! self::is_empty( $item ) ) {
					return false;
				}
			}

			return true;
		}

		return false;
	}

	/**
	 * Whether a saved value equals a new one, with types as WordPress stores them.
	 *
	 * @param mixed $before Saved value.
	 * @param mixed $after  New value.
	 * @return bool
	 */
	public static function same( mixed $before, mixed $after ): bool {
		if ( self::is_empty( $before ) && self::is_empty( $after ) ) {
			return true;
		}

		if ( is_scalar( $before ) && is_scalar( $after ) ) {
			// Meta functions store true as "1" and false as "".
			return (string) $before === ( is_bool( $after ) ? ( $after ? '1' : '' ) : (string) $after );
		}

		return wp_json_encode( $before ) === wp_json_encode( $after );
	}

	/**
	 * Save one checked value, as the edit screen does.
	 *
	 * @param int                  $post_id Post id.
	 * @param array<string, mixed> $field   Field config.
	 * @param mixed                $value   Checked value; empty clears it.
	 * @return void
	 */
	public static function save( int $post_id, array $field, mixed $value ): void {
		$meta_key = (string) $field['name'];

		if ( '' === $value || null === $value || ( is_array( $value ) && empty( $value ) ) ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			// wp_slash(): update_post_meta() unslashes, which would strip backslashes out of JSON values.
			update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
		}

		$config = $field;
		unset( $config['_source'] );

		/** This action is documented in app/Fields/MetaBoxRenderer.php */
		do_action( 'rdcfe_field_saved', $meta_key, $value, $post_id, $config );
	}

	/**
	 * Add a storable field to the list unless its name is already there.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields so far.
	 * @param mixed                               $field  Field config.
	 * @param string                              $source Where it comes from.
	 * @return void
	 */
	private function add_field( array &$fields, mixed $field, string $source ): void {
		if ( ! is_array( $field ) ) {
			return;
		}

		$name = (string) ( $field['name'] ?? '' );

		if ( '' === $name || isset( $fields[ $name ] ) || ! FieldTypeRegistry::get_instance()->is_field_storable( $field ) ) {
			return;
		}

		$field['_source'] = $source;
		$fields[ $name ]  = $field;
	}

	/**
	 * A choice field's choices as key => label, read the way the field types read
	 * them (AbstractFieldType::get_field_choices): `options` first (admin and schema
	 * save them there), then `choices`; a list of {value, label} or of plain strings
	 * becomes key => label.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return array<string, string>
	 */
	private static function field_choices( array $field ): array {
		$source = $field['options'] ?? $field['choices'] ?? array();

		if ( ! is_array( $source ) || array() === $source ) {
			return array();
		}

		$out = array();

		foreach ( $source as $key => $item ) {
			if ( is_array( $item ) && isset( $item['value'] ) ) {
				$out[ (string) $item['value'] ] = (string) ( $item['label'] ?? $item['value'] );
			} elseif ( is_string( $key ) && is_scalar( $item ) ) {
				$out[ $key ] = (string) $item;
			} elseif ( is_scalar( $item ) ) {
				$out[ (string) $item ] = (string) $item;
			}
		}

		return $out;
	}

	/**
	 * Sub-fields as the model sees them (name, label, type, choices, value format, nested sub-fields).
	 *
	 * @param array<int, mixed> $sub_fields Sub-field configs.
	 * @return array<int, array<string, string>>
	 */
	private static function describe_sub_fields( array $sub_fields ): array {
		$out = array();

		foreach ( $sub_fields as $sub ) {
			if ( is_array( $sub ) && ! empty( $sub['name'] ) && FieldTypeRegistry::get_instance()->is_field_storable( $sub ) ) {
				$item = self::describe( $sub );
				unset( $item['source'] );
				$out[] = $item;
			}
		}

		return $out;
	}

	/**
	 * Whether sanitizing dropped part of a non-empty value.
	 *
	 * @param mixed $raw   Value from the client.
	 * @param mixed $clean Sanitized value.
	 * @return bool
	 */
	private static function lost_something( mixed $raw, mixed $clean ): bool {
		if ( self::is_empty( $clean ) || 0 === $clean || '0' === $clean ) {
			return ! self::is_empty( $raw ) && 0 !== $raw && '0' !== $raw;
		}

		if ( is_array( $raw ) && is_array( $clean ) ) {
			return count( array_filter( $raw, static fn( $item ) => ! self::is_empty( $item ) ) ) > count( $clean );
		}

		if ( is_array( $raw ) && is_string( $clean ) && str_contains( $clean, ',' ) ) {
			return count( array_filter( $raw, static fn( $item ) => ! self::is_empty( $item ) ) ) > count( explode( ',', $clean ) );
		}

		return false;
	}

	/**
	 * Field error.
	 *
	 * @param string $name    Field name.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private function error( string $name, string $message ): WP_Error {
		return new WP_Error( 'rdcfe_mcp_invalid_field', $message, array( 'field' => $name ) );
	}

	/**
	 * Published field groups, database and local.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(): array {
		if ( null === $this->groups ) {
			$manager      = class_exists( Plugin::class ) ? Plugin::get_instance()->get_field_group_manager() : null;
			$this->groups = null !== $manager ? $manager->get_all_field_groups() : ( new ConfigRepository() )->get_all( 'field_group', 'publish' );
		}

		return $this->groups;
	}

	/**
	 * Own fields of the post types published DFE configurations register.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function own_fields(): array {
		if ( null === $this->own_fields ) {
			$this->own_fields = array();

			foreach ( ( new ConfigRepository() )->get_all( 'post_type', 'publish' ) as $config ) {
				$data = (array) ( $config['data'] ?? array() );
				$slug = (string) ( $data['slug'] ?? '' );

				if ( '' !== $slug ) {
					$this->own_fields[ $slug ] = array_values( array_filter( (array) ( $data['meta_fields'] ?? array() ), 'is_array' ) );
				}
			}
		}

		return $this->own_fields;
	}

	/**
	 * Own fields of the taxonomies published DFE configurations register.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function own_term_fields(): array {
		if ( null === $this->own_term_fields ) {
			$this->own_term_fields = array();

			foreach ( ( new ConfigRepository() )->get_all( 'taxonomy', 'publish' ) as $config ) {
				$data = (array) ( $config['data'] ?? array() );
				$slug = (string) ( $data['slug'] ?? '' );

				if ( '' !== $slug ) {
					$this->own_term_fields[ $slug ] = array_values( array_filter( (array) ( $data['meta_fields'] ?? array() ), 'is_array' ) );
				}
			}
		}

		return $this->own_term_fields;
	}

	/**
	 * Location matcher.
	 *
	 * @return LocationMatcher
	 */
	private function matcher(): LocationMatcher {
		if ( null === $this->matcher ) {
			$this->matcher = new LocationMatcher();
		}

		return $this->matcher;
	}
}
