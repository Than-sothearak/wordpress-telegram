<?php
/**
 * Exporter Class
 *
 * Handles exporting configurations to JSON format.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\ImportExport;

use RDCFE\Config\ConfigRepository;
use RDCFE\Config\ConfigPostType;

/**
 * Class Exporter
 *
 * Exports plugin configurations to JSON format.
 */
class Exporter {

	/**
	 * Config repository.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $repository;

	/**
	 * Export format version.
	 */
	public const EXPORT_VERSION = '1.0.0';

	/**
	 * Config types that are always exported, with the key of their count in the summary.
	 */
	public const CORE_TYPES = array( 'post_type', 'taxonomy', 'field_group', 'options_page' );

	/**
	 * Key of each type's count in the export summary.
	 */
	private const SUMMARY_KEYS = array(
		'post_type'    => 'post_types',
		'taxonomy'     => 'taxonomies',
		'field_group'  => 'field_groups',
		'options_page' => 'options_pages',
		'query'        => 'queries',
		'listing'      => 'listings',
		'relation'     => 'relations',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repository = new ConfigRepository();
	}

	/**
	 * Config types that can be exported, imported and stored in a snapshot.
	 *
	 * @return array<int, string>
	 */
	public static function types(): array {
		/**
		 * Filters the config types that can be exported and imported.
		 *
		 * A type added here must also be one the repository can save. The import runs
		 * in this order, so add a type after the ones it depends on.
		 *
		 * @param array<int, string> $types Config types.
		 */
		$types = (array) apply_filters( 'rdcfe_exportable_types', self::CORE_TYPES );

		return array_values(
			array_unique(
				array_merge( self::CORE_TYPES, array_intersect( $types, ConfigPostType::CONFIG_TYPES ) )
			)
		);
	}

	/**
	 * Export configurations.
	 *
	 * @param array<string> $types Config types to export, see types(). Empty means all of them.
	 * @param array<int>    $ids   Optional specific IDs to export. Empty means all of the selected types.
	 * @return array<string, mixed> The export data.
	 */
	public function export( array $types = array(), array $ids = array() ): array {
		// Default to all exportable types if none specified.
		$exportable_types = self::types();

		if ( empty( $types ) ) {
			$types = $exportable_types;
		} else {
			// Filter to only valid types.
			$types = array_values( array_intersect( $exportable_types, $types ) );
		}

		$export_data = array(
			'version'     => self::EXPORT_VERSION,
			'plugin'      => 'rox-dynamic-cpt-fields-engine',
			'generated'   => current_time( 'c' ),
			'site_url'    => home_url(),
			// Types this export was asked for. A type without any item is not in
			// `configs`, so restoring a snapshot needs this to tell "there were none"
			// from "this type was not covered".
			'types'       => $types,
			'configs'     => array(),
		);

		foreach ( $types as $type ) {
			$configs = $this->get_configs_for_export( $type, $ids );
			
			if ( ! empty( $configs ) ) {
				$export_data['configs'][ $type ] = $configs;
			}
		}

		// Add summary.
		$export_data['summary'] = $this->generate_summary( $export_data['configs'], $types );

		/**
		 * Filter the export data before returning.
		 *
		 * @since 1.0.0
		 *
		 * @param array $export_data The export data.
		 * @param array $types       The config types being exported.
		 */
		return apply_filters( 'rdcfe_export_data', $export_data, $types );
	}

	/**
	 * Get configurations for export by type.
	 *
	 * @param string     $type The config type.
	 * @param array<int> $ids  Optional specific IDs to export.
	 * @return array<array<string, mixed>> Array of config data.
	 */
	private function get_configs_for_export( string $type, array $ids = array() ): array {
		$all_configs = $this->repository->get_all( $type, 'all' );
		$configs     = array();

		// Two items with one slug (possible up to 1.2.4) are told apart by their stored name.
		$uses = array_count_values( array_column( $all_configs, 'slug' ) );
		foreach ( $all_configs as $i => $config ) {
			if ( $uses[ $config['slug'] ] > 1 ) {
				$all_configs[ $i ]['slug'] = (string) get_post_field( 'post_name', $config['id'] );
			}
		}
		$all_configs = Importer::separate( $all_configs );

		foreach ( $all_configs as $config ) {
			// If specific IDs provided, filter by them.
			if ( ! empty( $ids ) && ! in_array( $config['id'], $ids, true ) ) {
				continue;
			}

			// Format for export (remove internal IDs, keep portable data).
			$configs[] = self::format_item( $config );
		}

		return $configs;
	}

	/**
	 * Format a single config for export.
	 *
	 * @param array<string, mixed> $config The config data.
	 * @return array<string, mixed> Formatted config for export.
	 */
	public static function format_item( array $config ): array {
		$item = array(
			'title'          => $config['title'],
			'slug'           => $config['slug'],
			'status'         => $config['status'],
			'config_type'    => $config['config_type'],
			'data'           => $config['data'],
			'schema_version' => $config['schema_version'] ?? '1.0.0',
		);

		/**
		 * Filters one exported item.
		 *
		 * @param array<string, mixed> $item   Item as it is written to the file.
		 * @param array<string, mixed> $config Saved configuration, with its id.
		 */
		return (array) apply_filters( 'rdcfe_export_item', $item, $config );
	}

	/**
	 * Generate export summary.
	 *
	 * @param array<string, array<mixed>> $configs The configs grouped by type.
	 * @param array<int, string>          $types   Types that were exported.
	 * @return array<string, int> Summary counts.
	 */
	private function generate_summary( array $configs, array $types ): array {
		$summary = array(
			'total'        => 0,
			'post_types'   => 0,
			'taxonomies'   => 0,
			'field_groups' => 0,
			'options_pages' => 0,
		);

		foreach ( $types as $type ) {
			$count = count( $configs[ $type ] ?? array() );

			$summary['total']                               += $count;
			$summary[ self::SUMMARY_KEYS[ $type ] ?? $type ] = $count;
		}

		return $summary;
	}

	/**
	 * Export to JSON string.
	 *
	 * @param array<string> $types Config types to export.
	 * @param array<int>    $ids   Optional specific IDs.
	 * @return string JSON string.
	 */
	public function export_to_json( array $types = array(), array $ids = array() ): string {
		$data = $this->export( $types, $ids );
		return wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ?: '{}';
	}

	/**
	 * Generate a filename for the export.
	 *
	 * @return string The filename.
	 */
	public function generate_filename(): string {
		$site_name = sanitize_title( get_bloginfo( 'name' ) );
		$date      = gmdate( 'Y-m-d-His' );
		
		return "rdcfe-export-{$site_name}-{$date}.json";
	}
}
