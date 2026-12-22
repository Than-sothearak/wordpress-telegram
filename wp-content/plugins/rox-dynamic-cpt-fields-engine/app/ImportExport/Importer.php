<?php
/**
 * Importer Class
 *
 * Handles importing configurations from JSON format.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\ImportExport;

use RDCFE\Config\ConfigRepository;
use RDCFE\Fields\MetaRegistration;
use RDCFE\Registration\RegistrationManager;

/**
 * Class Importer
 *
 * Imports plugin configurations from JSON format.
 */
class Importer {

	/**
	 * Config repository.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $repository;

	/**
	 * Import validator.
	 *
	 * @var ImportValidator
	 */
	private ImportValidator $validator;

	/**
	 * Import results.
	 *
	 * @var array<string, array<mixed>>
	 */
	private array $results = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repository = new ConfigRepository();
		$this->validator  = new ImportValidator();
	}

	/**
	 * Import configurations from JSON data.
	 *
	 * @param array<string, mixed> $data    The import data.
	 * @param bool                 $dry_run If true, only validate without applying.
	 * @return array<string, mixed> Import results.
	 */
	public function import( array $data, bool $dry_run = false ): array {
		$this->reset();

		$data = self::with_own_slugs( $data );

		// Validate the import data.
		$is_valid = $this->validator->validate( $data );

		// Build initial result.
		$result = array(
			'success'     => false,
			'dry_run'     => $dry_run,
			'validation'  => $this->validator->to_array(),
			'imported'    => array(),
			'updated'     => array(),
			'skipped'     => array(),
			'failed'      => array(),
		);

		// If not valid, return early with validation errors.
		if ( ! $is_valid ) {
			$result['message'] = __( 'Validation failed. Please check the errors below.', 'rox-dynamic-cpt-fields-engine' );
			return $result;
		}

		// If dry run, return validation results only.
		if ( $dry_run ) {
			$result['success'] = true;
			$result['message'] = __( 'Validation successful. Data is ready for import.', 'rox-dynamic-cpt-fields-engine' );
			return $result;
		}

		// Process valid items.
		/**
		 * Filters the checked items before they are saved, grouped by type. They are
		 * saved in this order, so an item can be put after the ones it points to.
		 *
		 * @param array<string, array<int, array<string, mixed>>> $valid_items Items by type.
		 * @param array<string, mixed>                            $data        The whole import file.
		 */
		$valid_items = (array) apply_filters( 'rdcfe_import_items', $this->validator->get_valid_items(), $data );

		foreach ( $valid_items as $type => $items ) {
			foreach ( $items as $item ) {
				$this->import_config( $type, $item, $data );
			}
		}

		// Schedule rewrite rules flush.
		RegistrationManager::schedule_flush();

		// Build final result.
		$result['success']  = empty( $this->results['failed'] );
		$result['imported'] = $this->results['imported'] ?? array();
		$result['updated']  = $this->results['updated'] ?? array();
		$result['skipped']  = $this->results['skipped'] ?? array();
		$result['failed']   = $this->results['failed'] ?? array();
		$result['summary']  = $this->get_summary();

		if ( $result['success'] ) {
			$result['message'] = sprintf(
				/* translators: %d: number of items */
				__( 'Successfully imported %d configuration(s).', 'rox-dynamic-cpt-fields-engine' ),
				count( $result['imported'] ) + count( $result['updated'] )
			);
		} else {
			$result['message'] = __( 'Some items could not be imported. Please check the details below.', 'rox-dynamic-cpt-fields-engine' );
		}

		/**
		 * Fires after import is complete.
		 *
		 * @since 1.0.0
		 *
		 * @param array $result The import result.
		 * @param array $data   The original import data.
		 */
		do_action( 'rdcfe_import_complete', $result, $data );

		return $result;
	}

	/**
	 * Reset import state.
	 *
	 * @return void
	 */
	private function reset(): void {
		$this->results = array(
			'imported' => array(),
			'updated'  => array(),
			'skipped'  => array(),
			'failed'   => array(),
		);
	}

	/**
	 * The slug an import item is matched and saved by: its own, otherwise the one in
	 * its data or one made from its title.
	 *
	 * Older files and snapshots can hold WordPress's stored name ("event-2") for an
	 * item whose data says "event"; then the one in the data is meant.
	 *
	 * @param array<string, mixed> $item Import item.
	 * @return string
	 */
	public static function item_slug( array $item ): string {
		$slug      = (string) ( $item['slug'] ?? '' );
		$data_slug = is_array( $item['data'] ?? null ) ? (string) ( $item['data']['slug'] ?? '' ) : '';

		if ( '' !== $data_slug && ( '' === $slug || preg_match( '/^' . preg_quote( $data_slug, '/' ) . '-\d+$/', $slug ) ) ) {
			return $data_slug;
		}

		return '' !== $slug ? $slug : sanitize_title( (string) ( $item['title'] ?? '' ) );
	}

	/**
	 * An import file in which no two items of a type have the same slug.
	 *
	 * Versions up to 1.2.4 could save two of them with one slug in their data. The
	 * second would then overwrite the first, so it goes by the name WordPress gave it.
	 *
	 * @param array<string, mixed> $import_data The whole import file.
	 * @return array<string, mixed>
	 */
	public static function with_own_slugs( array $import_data ): array {
		foreach ( is_array( $import_data['configs'] ?? null ) ? $import_data['configs'] : array() as $type => $items ) {
			if ( is_array( $items ) ) {
				$import_data['configs'][ $type ] = self::separate( $items );
			}
		}

		return $import_data;
	}

	/**
	 * Items of one type, each with a slug of its own.
	 *
	 * @param array<int, mixed> $items Items: `slug` and `data`.
	 * @return array<int, mixed>
	 */
	public static function separate( array $items ): array {
		// Who keeps a shared slug: the item stored under it, otherwise the first one.
		$owners = array();
		foreach ( $items as $i => $item ) {
			$slug = is_array( $item ) ? self::item_slug( $item ) : '';
			if ( '' !== $slug && ( ! isset( $owners[ $slug ] ) || ( $slug === ( $item['slug'] ?? '' ) && $slug !== ( $items[ $owners[ $slug ] ]['slug'] ?? '' ) ) ) ) {
				$owners[ $slug ] = $i;
			}
		}

		foreach ( $items as $i => $item ) {
			$slug = is_array( $item ) ? self::item_slug( $item ) : '';
			if ( '' === $slug ) {
				continue;
			}
			if ( $owners[ $slug ] === $i ) {
				$items[ $i ]['slug'] = $slug;
				continue;
			}

			$name = (string) ( $item['slug'] ?? '' );
			for ( $n = 2; '' === $name || isset( $owners[ $name ] ); $n++ ) {
				$name = $slug . '-' . $n;
			}

			$owners[ $name ]             = $i;
			$items[ $i ]['slug']         = $name;
			$items[ $i ]['data']         = is_array( $item['data'] ?? null ) ? $item['data'] : array();
			$items[ $i ]['data']['slug'] = $name;
		}

		return $items;
	}

	/**
	 * An import item as it will be saved on this site.
	 *
	 * The diff shown before an import uses this too, so it shows what is really saved.
	 *
	 * @param string               $type        The config type.
	 * @param array<string, mixed> $item        The item from the file.
	 * @param array<string, mixed> $import_data The whole import file.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( string $type, array $item, array $import_data ): array {
		// A file from before field values could be shown in the REST API (it has no
		// `types`): a switch that is on in it is not a choice to publish.
		if ( ! isset( $import_data['types'] ) && is_array( $item['data'] ?? null ) ) {
			$item['data'] = MetaRegistration::without_rest( $item['data'] );
		}

		/**
		 * Filters one import item, for example to replace the IDs of the site it came
		 * from. Must not save anything: it also runs for the preview.
		 *
		 * @param array<string, mixed> $item        The item from the file.
		 * @param string               $type        The config type.
		 * @param array<string, mixed> $import_data The whole import file.
		 */
		return (array) apply_filters( 'rdcfe_import_item', $item, $type, $import_data );
	}

	/**
	 * Import a single config item.
	 *
	 * @param string               $type        The config type.
	 * @param array<string, mixed> $item        The config item data.
	 * @param array<string, mixed> $import_data The whole import file.
	 * @return void
	 */
	private function import_config( string $type, array $item, array $import_data ): void {
		$item   = self::prepare_item( $type, $item, $import_data );
		$title  = $item['title'] ?? '';
		$slug   = self::item_slug( $item );
		$status = $item['status'] ?? 'publish';
		$data   = $item['data'] ?? array();

		// Ensure slug is in data.
		$data['slug'] = $slug;

		// Check if config with this slug exists.
		$existing = $this->repository->get_by_slug( $type, $slug );

		if ( $existing ) {
			// Update existing config.
			$result = $this->repository->update(
				$existing['id'],
				$data,
				$title,
				$status
			);

			if ( is_wp_error( $result ) ) {
				$this->results['failed'][] = array(
					'type'    => $type,
					'slug'    => $slug,
					'title'   => $title,
					'action'  => 'update',
					'error'   => $result->get_error_message(),
				);
			} else {
				$this->results['updated'][] = array(
					'type'   => $type,
					'slug'   => $slug,
					'title'  => $title,
					'id'     => $existing['id'],
					'action' => 'updated',
				);
				$this->after_import( (int) $existing['id'], $type, $item );
			}
		} else {
			// Create new config.
			$result = $this->repository->create( $type, $title, $data, $status );

			if ( is_wp_error( $result ) ) {
				$this->results['failed'][] = array(
					'type'   => $type,
					'slug'   => $slug,
					'title'  => $title,
					'action' => 'create',
					'error'  => $result->get_error_message(),
				);
			} else {
				$this->results['imported'][] = array(
					'type'   => $type,
					'slug'   => $slug,
					'title'  => $title,
					'id'     => $result,
					'action' => 'created',
				);
				$this->after_import( (int) $result, $type, $item );
			}
		}
	}

	/**
	 * Tell the type's owner that an item was saved.
	 *
	 * @param int                  $id   Saved configuration ID.
	 * @param string               $type The config type.
	 * @param array<string, mixed> $item The item that was saved.
	 * @return void
	 */
	private function after_import( int $id, string $type, array $item ): void {
		/**
		 * Fires after one item of an import file or snapshot was saved.
		 *
		 * @param int                  $id   Saved configuration ID.
		 * @param string               $type The config type.
		 * @param array<string, mixed> $item The item that was saved.
		 */
		do_action( 'rdcfe_config_imported', $id, $type, $item );
	}

	/**
	 * Import from JSON string.
	 *
	 * @param string $json    The JSON string.
	 * @param bool   $dry_run If true, only validate.
	 * @return array<string, mixed> Import results.
	 */
	public function import_from_json( string $json, bool $dry_run = false ): array {
		$data = json_decode( $json, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid JSON format. Please check your file and try again.', 'rox-dynamic-cpt-fields-engine' ),
				'validation' => array(
					'valid'  => false,
					'errors' => array(
						array(
							'code'    => 'invalid_json',
							'message' => json_last_error_msg(),
						),
					),
				),
			);
		}

		return $this->import( $data, $dry_run );
	}

	/**
	 * Get import summary.
	 *
	 * @return array<string, int>
	 */
	private function get_summary(): array {
		return array(
			'imported' => count( $this->results['imported'] ?? array() ),
			'updated'  => count( $this->results['updated'] ?? array() ),
			'skipped'  => count( $this->results['skipped'] ?? array() ),
			'failed'   => count( $this->results['failed'] ?? array() ),
			'total'    => count( $this->results['imported'] ?? array() )
					   + count( $this->results['updated'] ?? array() )
					   + count( $this->results['skipped'] ?? array() )
					   + count( $this->results['failed'] ?? array() ),
		);
	}

	/**
	 * Get the validator instance.
	 *
	 * @return ImportValidator
	 */
	public function get_validator(): ImportValidator {
		return $this->validator;
	}
}
