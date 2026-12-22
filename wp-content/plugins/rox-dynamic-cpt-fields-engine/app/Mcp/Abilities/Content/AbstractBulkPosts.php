<?php
/**
 * MCP: base for the bulk post tools.
 *
 * A bulk call takes a list of items, each the same shape as the single tool takes.
 * The preview checks every item with the single tool's own checks; if any item is
 * wrong nothing goes ahead. One token covers the whole list; the apply saves the
 * items one by one and reports each result.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AbstractBulkPosts
 */
abstract class AbstractBulkPosts extends AbstractWriteAbility {

	/**
	 * Most items in one call.
	 */
	public const MAX_ITEMS = 25;

	/**
	 * Needs the Content switch (on top of Edit).
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * The single tool whose checks and saving each item goes through.
	 *
	 * @return CreatePost|UpdatePost
	 */
	abstract protected function single(): CreatePost|UpdatePost;

	/**
	 * Input properties: the list of items.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		$item = $this->single()->input_schema();
		unset( $item['properties']['confirm_token'] );

		return array(
			'items' => array(
				'type'        => 'array',
				'minItems'    => 1,
				'maxItems'    => self::MAX_ITEMS,
				'items'       => $item,
				'description' => sprintf( 'Up to %d items, each with the same arguments as %s takes (without confirm_token).', self::MAX_ITEMS, $this->single()->name() ),
			),
		) + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'items' );
	}

	/**
	 * Check every item.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$single = $this->single();
		$items  = array_values( (array) $input['items'] );
		$errors = array();
		$plans  = array();
		$ids    = array();

		foreach ( $items as $i => $item ) {
			$item = is_array( $item ) ? $item : (array) $item;

			if ( isset( $item['id'] ) ) {
				if ( in_array( (int) $item['id'], $ids, true ) ) {
					/* translators: 1: item number, 2: post id */
					$errors[] = sprintf( __( 'items[%1$d]: post %2$d is already in this list; send each post once.', 'rox-dynamic-cpt-fields-engine' ), $i, (int) $item['id'] );
					continue;
				}

				$ids[] = (int) $item['id'];
			}

			$plan = $single->plan_item( $item );

			if ( is_wp_error( $plan ) ) {
				$errors[] = 'items[' . $i . ']: ' . $plan->get_error_message();
				continue;
			}

			$plans[ $i ] = $plan;
		}

		if ( array() !== $errors ) {
			return new WP_Error( 'rdcfe_mcp_invalid_items', __( 'Nothing was saved; fix these items and preview again:', 'rox-dynamic-cpt-fields-engine' ) . ' ' . implode( ' ', $errors ) );
		}

		$preview  = array();
		$impact   = array();
		$warnings = array();
		$prints   = array();

		foreach ( $plans as $i => $plan ) {
			$preview[] = array(
				'item'    => $i,
				'summary' => (string) ( $plan['summary'] ?? '' ),
				'preview' => $plan['preview'] ?? array(),
			);

			foreach ( (array) ( $plan['warnings'] ?? array() ) as $warning ) {
				$warnings[] = 'items[' . $i . ']: ' . $warning;
			}

			$impact   = array_merge( $impact, (array) ( $plan['impact'] ?? array() ) );
			$prints[] = (string) ( $plan['fingerprint'] ?? '' );
		}

		return array(
			'summary'     => $this->bulk_summary( count( $plans ) ),
			'preview'     => array( 'items' => $preview ),
			'impact'      => array_values( array_unique( $impact ) ),
			'warnings'    => $warnings,
			'fingerprint' => md5( implode( '|', $prints ) ),
			'plans'       => $plans,
			'items'       => $items,
		);
	}

	/**
	 * Save the items one by one.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$single  = $this->single();
		$results = array();
		$failed  = 0;

		foreach ( (array) $plan['plans'] as $i => $item_plan ) {
			$item   = (array) $plan['items'][ $i ];
			$result = $single->apply_item( $item, $item_plan );

			if ( is_wp_error( $result ) ) {
				++$failed;
				$results[] = array(
					'item'  => $i,
					'error' => $result->get_error_message(),
				);
				continue;
			}

			$results[] = array(
				'item'   => $i,
				'result' => $result,
			);
		}

		if ( $failed > 0 ) {
			// Never report a partly failed batch as saved: say what was saved and what was not.
			$lines = array();

			foreach ( $results as $row ) {
				$lines[] = isset( $row['error'] )
					? 'items[' . $row['item'] . ']: NOT saved: ' . $row['error']
					: 'items[' . $row['item'] . ']: saved (id ' . (int) ( $row['result']['id'] ?? 0 ) . ')';
			}

			return new WP_Error(
				'rdcfe_mcp_partial',
				sprintf(
					/* translators: 1: saved count, 2: total, 3: details */
					__( 'Only %1$d of %2$d items were saved. %3$s', 'rox-dynamic-cpt-fields-engine' ),
					count( $results ) - $failed,
					count( $results ),
					implode( ' ', $lines )
				)
			);
		}

		return array(
			'done'    => count( $results ),
			'failed'  => 0,
			'results' => $results,
		);
	}

	/**
	 * Summary line of the whole list.
	 *
	 * @param int $count Items.
	 * @return string
	 */
	abstract protected function bulk_summary( int $count ): string;
}
