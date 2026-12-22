<?php
/**
 * MCP Tool: list-configs
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Config\ConfigPostType;
use RDCFE\Config\ConfigRepository;
use RDCFE\Mcp\Services\ConfigTypes;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListConfigs
 */
class ListConfigs extends AbstractConfigAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-configs';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'List configurations', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Lists the saved configurations of one type (' . ConfigTypes::label_list() . '), newest first. Each row has the id, slug, title, label, status (publish or draft) and last update; field groups and post types also show how many fields they hold. Use get-config for the full data of one. Filter by status or by a search text that matches title, slug or label.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'type'     => $this->type_property(),
			'status'   => array(
				'type'        => 'string',
				'enum'        => array( 'all', 'publish', 'draft' ),
				'default'     => 'all',
				'description' => 'Only configurations with this status. Draft means disabled.',
			),
			'search'   => array(
				'type'        => 'string',
				'description' => 'Text to look for in the title, slug or label.',
			),
			'page'     => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'default'     => 1,
				'description' => 'Page number, starting at 1.',
			),
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 100,
				'default'     => 20,
				'description' => 'Rows per page (up to 100).',
			),
		);
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type' );
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		// Refuses an unknown type with the list of known ones.
		$base = $this->rest_base( $input );

		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$status   = in_array( $input['status'] ?? 'all', array( 'all', 'publish', 'draft' ), true ) ? (string) ( $input['status'] ?? 'all' ) : 'all';
		$search   = trim( (string) ( $input['search'] ?? '' ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $input['per_page'] ?? 20 ) ) );

		$index = $this->index( (string) $input['type'], $status );

		if ( '' === $search ) {
			// Only the rows on this page need their data read and decoded.
			$total = count( $index );
			$slice = array_slice( $index, ( $page - 1 ) * $per_page, $per_page );

			$this->prime( $slice );

			$rows = array_map( array( $this, 'summarize' ), $slice );

			return $this->page_of( (string) $input['type'], $rows, $total, $page, $per_page, false );
		}

		// The label lives in the data, so a search reads every row.
		$this->prime( $index );

		$rows = array_values(
			array_filter(
				array_map( array( $this, 'summarize' ), $index ),
				fn( array $row ): bool => $this->contains( implode( ' ', array( $row['title'], $row['slug'], $row['label'] ) ), $search )
			)
		);

		return $this->page_of( (string) $input['type'], $rows, count( $rows ), $page, $per_page, true );
	}

	/**
	 * The answer for one page.
	 *
	 * @param string                           $type     Config type.
	 * @param array<int, array<string, mixed>> $rows     Rows: the page itself, or every match when $slice is true.
	 * @param int                              $total    Rows in all pages.
	 * @param int                              $page     Page number.
	 * @param int                              $per_page Rows per page.
	 * @param bool                             $slice    Whether $rows still has to be cut to the page.
	 * @return array<string, mixed>
	 */
	private function page_of( string $type, array $rows, int $total, int $page, int $per_page, bool $slice ): array {
		return array(
			'type'        => $type,
			'items'       => $slice ? array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ) : $rows,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Every configuration of a type, newest first (the order of the REST list route),
	 * without its data: id, title, stored name, status and last change.
	 *
	 * Read directly instead of through the list route, which decodes the full data of
	 * every configuration. The tool's own permission check (manage_options) still applies,
	 * and a Pro type is only registered while Pro is active.
	 *
	 * @param string $type   Config type.
	 * @param string $status `all`, `publish` or `draft`.
	 * @return array<int, array<string, mixed>>
	 */
	protected function index( string $type, string $status ): array {
		$posts = get_posts(
			array(
				'post_type'              => ConfigPostType::POST_TYPE,
				'meta_key'               => ConfigPostType::META_CONFIG_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'             => $type, // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts'            => -1,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'post_status'            => 'all' === $status ? array( 'publish', 'draft' ) : $status,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();

		foreach ( $posts as $post ) {
			$rows[] = array(
				'id'         => (int) $post->ID,
				'title'      => (string) $post->post_title,
				'slug'       => (string) $post->post_name,
				'status'     => (string) $post->post_status,
				'updated_at' => (string) $post->post_modified,
			);
		}

		return $rows;
	}

	/**
	 * Load the saved data of these rows in one query, so summarizing them does not run
	 * one meta query per configuration.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of index().
	 * @return void
	 */
	protected function prime( array $rows ): void {
		$ids = array_map( static fn( array $row ): int => (int) $row['id'], $rows );

		if ( array() !== $ids && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $ids );
		}
	}

	/**
	 * Saved data of one configuration.
	 *
	 * @param int $id Configuration id.
	 * @return array<string, mixed>
	 */
	protected function data_of( int $id ): array {
		return ( new ConfigRepository() )->get_config_data( $id );
	}

	/**
	 * One row of the list.
	 *
	 * @param array<string, mixed> $item Row of index(): id, title, slug (post_name), status, updated_at.
	 * @return array<string, mixed>
	 */
	private function summarize( array $item ): array {
		$data  = $this->data_of( (int) $item['id'] );
		$title = (string) ( $item['title'] ?? '' );
		$slug  = self::registered_slug( $item + array( 'data' => $data ) );

		$row = array(
			'id'         => (int) $item['id'],
			'slug'       => $slug,
			'title'      => $title,
			'label'      => (string) ( $data['label'] ?? $data['page_title'] ?? $data['title'] ?? $title ),
			'status'     => (string) ( $item['status'] ?? '' ),
			'updated_at' => (string) ( $item['updated_at'] ?? '' ),
		);

		foreach ( array( 'fields', 'meta_fields' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$row['field_count'] = count( $data[ $key ] );
				break;
			}
		}

		return $row;
	}

	/**
	 * Case-insensitive "contains".
	 *
	 * @param string $haystack Text to search in.
	 * @param string $needle   Text to look for.
	 * @return bool
	 */
	private function contains( string $haystack, string $needle ): bool {
		return function_exists( 'mb_stripos' )
			? false !== mb_stripos( $haystack, $needle )
			: false !== stripos( $haystack, $needle );
	}
}
