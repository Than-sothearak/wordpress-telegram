<?php

namespace ElementsKit_Lite\Compatibility\Data_Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Nav Menu migration for the toggle icon defaults and the new styles.
 *
 * The Open / Close icon controls got a default icon (fa-bars / fa-times). Elementor does not save
 * a setting equal to its control default, and before this change both controls were empty by
 * default, so existing widgets have no icon keys. The widget already reads those as "no icon":
 * content without the version marker (ElementsKit_Widget_Nav_Menu::TOGGLE_ICONS_VERSION_KEY) is
 * older content, from any source. This migration makes the stored data say so explicitly, and
 * rebuilds Elementor's CSS for the changed selectors.
 *
 * Two steps, in order:
 * 1. Data: every Nav Menu widget without the version marker gets an explicit empty icon for each
 *    missing icon key, and the marker "1" (older content) — exactly what the editor stores when it
 *    saves such a widget. Icons already chosen are kept; widgets with the marker are skipped, so
 *    widgets made after the update are never touched, and the migration can run any number of times.
 * 2. CSS: once step 1 is done, Elementor's generated CSS is cleared once, if step 1 found a Nav Menu
 *    widget. A site without one (e.g. a fresh install) keeps its CSS and its page cache. Pages
 *    rebuild their CSS on the next view; clear_cache() also fires `elementor/core/files/clear_cache`,
 *    which page-cache plugins use to purge cached pages.
 *
 * Follows Elementor's widget-settings upgrades (Upgrade_Utils::_update_widget_settings: documents
 * with the widget, walked with iterate_data(), JSON saved back) and Widget_Area_Values (version
 * flag, WP-Cron batches with an admin fallback, a lock, clearing the element cache). Safety:
 * - Compare-and-swap: a document is written only if its stored value still has the MD5 of what was
 *   read, so an editor save made in between is kept. Comparing an MD5 keeps the query about the
 *   size of the document, within max_allowed_packet like Elementor's own save.
 * - Progress is saved after every document. A document a run died on (e.g. memory limit on a very
 *   large page) is skipped next time instead of stopping the migration.
 * - Each run works through several batches within a time budget: WP-Cron starts at most one run a
 *   minute, so one batch per run would take days on large sites.
 * - An atomic lock (add_option) stops two runs at once; a lock left by a dead run expires.
 * - A failed query stops the run without saving progress; the next run retries.
 * - Revisions are left as they are; the widget's version-marker rule covers them when restored.
 *
 * Runs from a stored version flag, not `upgrader_process_complete`: that hook fires with the old
 * plugin code loaded, so it cannot run code the same update delivers, and FTP updates skip it.
 *
 * When it runs: once per site, after updating to the version that ships this file (and once on a
 * fresh install, where step 1 finds nothing and step 2 is skipped). Never again after it finishes,
 * unless MIN_VERSION is raised.
 *
 * TODO: REMOVE AFTER 4.7.0 (2-3 releases, about 6 months, after 4.4.1 which ships it), once most
 * sites have updated; check the version share at https://api.wordpress.org/stats/plugin/1.0/elementskit-lite
 * Removing it is safe: the widget's version-marker rule keeps older content correct. Do NOT remove
 * that rule (ElementsKit_Widget_Nav_Menu::TOGGLE_ICONS_VERSION_KEY and the code using it); it is
 * permanent. To remove this migration:
 * 1. Delete this file.
 * 2. Delete `new Compatibility\Data_Migration\Nav_Menu();` from plugin.php, or every page load fails
 *    with a fatal error.
 * 3. Optionally clean up: delete_option( 'ekit_nav_menu_migration' );
 *    wp_clear_scheduled_hook( 'ekit_nav_menu_migration_batch' );
 *
 * @since 4.4.1
 */
class Nav_Menu {

	/**
	 * A run recorded by this plugin version or later counts, so the migration runs once rather than
	 * on every release. Must not be above the current plugin version. Raise it, along with the
	 * plugin version, to run the migration again.
	 */
	const MIN_VERSION = '4.4.0';

	const OPTION = 'ekit_nav_menu_migration';

	const CRON_HOOK = 'ekit_nav_menu_migration_batch';

	const LOCK = 'ekit_nav_menu_migration_lock';

	// Large pages can hold close to 1 MB of JSON; keep each batch short.
	const BATCH_SIZE = 20;

	// Seconds of work per WP-Cron run, and per admin page load when WP-Cron is late.
	const CRON_TIME_LIMIT = 20;

	const ADMIN_TIME_LIMIT = 2;

	// Seconds after which a lock left by a dead run is taken over (longer than any run).
	const LOCK_TTL = 120;

	/**
	 * Seconds a queued batch may wait before an admin page runs it instead of WP-Cron.
	 */
	const CRON_GRACE = 300;

	const WIDGET = 'ekit-nav-menu';

	const VERSION_KEY = 'ekit_toggle_icons_version';

	const ICON_KEYS = array( 'elementskit_hamburger_icon', 'elementskit_close_icon' );

	/**
	 * Register the hooks that drive the migration.
	 */
	public function __construct() {
		// Done on this site: no hooks at all, so every later request costs only this one autoloaded option read.
		if ( self::is_complete() ) {
			return;
		}

		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_cron' ) );

		// Keeps the migration moving on sites where WP-Cron does not run.
		add_action( 'admin_init', array( $this, 'run_overdue_batch' ) );
	}

	/**
	 * Whether both steps are done.
	 *
	 * @return bool
	 */
	public static function is_complete() {
		$state = self::get_state();

		return ! empty( $state['complete'] );
	}

	/**
	 * Queue the next run while the migration is unfinished.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if ( self::is_complete() || wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		wp_schedule_single_event( time(), self::CRON_HOOK );
	}

	/**
	 * WP-Cron run.
	 *
	 * @return void
	 */
	public function run_cron() {
		$this->run( self::CRON_TIME_LIMIT );
	}

	/**
	 * Run from an admin page, only when WP-Cron has not picked the run up in time.
	 *
	 * Admin pages must not normally wait for the migration. admin_init also fires for admin-ajax,
	 * which includes the Elementor editor saving a document, so that is left out as well.
	 *
	 * @return void
	 */
	public function run_overdue_batch() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$next = wp_next_scheduled( self::CRON_HOOK );

		if ( $next && $next < time() - self::CRON_GRACE ) {
			$this->run( self::ADMIN_TIME_LIMIT );
		}
	}

	/**
	 * Run batches until done or the time budget is used, then queue the next run if needed.
	 *
	 * @param int $time_limit Seconds of work.
	 * @return void
	 */
	public function run( $time_limit ) {
		if ( self::is_complete() || ! $this->acquire_lock() ) {
			return;
		}

		$started = microtime( true );

		do {
			$more = $this->run_batch();
		} while ( $more && ( microtime( true ) - $started ) < $time_limit );

		$this->release_lock();

		if ( $more && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Migrate one batch of documents; when none are left, clear the CSS once and finish.
	 *
	 * Call through run(), which holds the lock.
	 *
	 * @return bool True when there is more to do.
	 */
	public function run_batch() {
		if ( self::is_complete() ) {
			return false;
		}

		$state = self::get_state();

		if ( empty( $state ) ) {
			$state = array(
				'version' => \ElementsKit_Lite::version(),
				'cursor'  => 0,
				'found'   => false,
			);
		}

		// The previous run died on this document (e.g. memory limit): skip it, keep going.
		if ( ! empty( $state['processing'] ) ) {
			$state['cursor'] = max( (int) $state['cursor'], (int) $state['processing'] );
			unset( $state['processing'] );
			$this->save_state( $state );
		}

		$ids = $this->get_document_ids( (int) $state['cursor'] );

		// A failed query returns an empty list, which would otherwise look like "nothing left".
		if ( null === $ids ) {
			return false;
		}

		if ( empty( $ids ) ) {
			$this->complete( $state );
			return false;
		}

		foreach ( $ids as $id ) {
			$id = (int) $id;

			$state['processing'] = $id;
			$this->save_state( $state );

			if ( $this->migrate_document( $id ) ) {
				$state['found'] = true;
			}

			$state['cursor'] = $id;
			unset( $state['processing'] );
			$this->save_state( $state );
		}

		return true;
	}

	/**
	 * Finish: record completion, then clear Elementor's generated CSS once if there was a Nav Menu.
	 *
	 * @param array $state Current state.
	 * @return void
	 */
	private function complete( array $state ) {
		// Record first, so a failure below can never make it run again.
		$this->save_state(
			array(
				'version'  => \ElementsKit_Lite::version(),
				'complete' => true,
			)
		);

		if ( ! empty( $state['found'] ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * Store the migration state (autoloaded, so reading it costs no extra query).
	 *
	 * @param array $state State to store.
	 * @return void
	 */
	private function save_state( array $state ) {
		update_option( self::OPTION, $state, true );
	}

	/**
	 * Get the stored state, ignoring anything stored by a version older than MIN_VERSION.
	 *
	 * @return array
	 */
	private static function get_state() {
		$state = get_option( self::OPTION, array() );

		if ( ! is_array( $state ) || ! isset( $state['version'] ) || version_compare( $state['version'], self::MIN_VERSION, '<' ) ) {
			return array();
		}

		return $state;
	}

	/**
	 * Get the next Elementor documents. Revisions keep their history.
	 *
	 * Searching the JSON here would read every document on each batch, which is slow on a site
	 * with many of them, so this only pages through IDs. migrate_document() skips documents
	 * without a Nav Menu.
	 *
	 * @param int $cursor Last processed post ID.
	 * @return array|null Null when the query failed.
	 */
	private function get_document_ids( $cursor ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
				WHERE p.ID > %d AND p.post_type <> 'revision'
				ORDER BY p.ID ASC LIMIT %d",
				$cursor,
				self::BATCH_SIZE
			)
		);

		if ( '' !== $wpdb->last_error ) {
			return null;
		}

		return $ids;
	}

	/**
	 * Migrate and save one document. Documents that need no change are never written.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the document has a Nav Menu widget.
	 */
	private function migrate_document( $post_id ) {
		global $wpdb;

		// Read the stored value directly, so the compare-and-swap below checks the exact bytes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$raw = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_data' LIMIT 1",
				$post_id
			)
		);

		if ( ! is_string( $raw ) || false === strpos( $raw, '"widgetType":"' . self::WIDGET . '"' ) ) {
			return false;
		}

		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return true;
		}

		$do_update = false;

		$data = \Elementor\Plugin::$instance->db->iterate_data(
			$data,
			function ( $element ) use ( &$do_update ) {
				if ( empty( $element['widgetType'] ) || self::WIDGET !== $element['widgetType'] ) {
					return $element;
				}

				if ( ! isset( $element['settings'] ) || ! is_array( $element['settings'] ) ) {
					$element['settings'] = array();
				}

				// Already marked: made after the update, saved by the editor, or migrated before.
				if ( isset( $element['settings'][ self::VERSION_KEY ] ) ) {
					return $element;
				}

				foreach ( self::ICON_KEYS as $key ) {
					if ( ! array_key_exists( $key, $element['settings'] ) ) {
						$element['settings'][ $key ] = array(
							'value'   => '',
							'library' => '',
						);
					}
				}

				$element['settings'][ self::VERSION_KEY ] = '1';
				$do_update                                = true;

				return $element;
			}
		);

		if ( ! $do_update ) {
			return true;
		}

		$json = wp_json_encode( $data );

		// Never write anything that would not decode back.
		if ( ! is_string( $json ) || ! is_array( json_decode( $json, true ) ) ) {
			return true;
		}

		// Compare-and-swap on the MD5 of the stored bytes: an editor save made in between is kept.
		// Direct SQL with prepare() stores the value exactly as given, so no wp_slash() is involved.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = %s
				WHERE post_id = %d AND meta_key = '_elementor_data' AND MD5(meta_value) = %s",
				$json,
				$post_id,
				md5( $raw )
			)
		);

		if ( $updated ) {
			wp_cache_delete( $post_id, 'post_meta' );

			// Drop Elementor's cached widget output so the stored values take effect.
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}

		return true;
	}

	/**
	 * Take the lock. add_option() is atomic (the option name is unique), so only one run wins.
	 * A lock left behind by a run that died is taken over after LOCK_TTL seconds.
	 *
	 * @return bool
	 */
	private function acquire_lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}

		$since = (int) get_option( self::LOCK );

		if ( $since && ( time() - $since ) < self::LOCK_TTL ) {
			return false;
		}

		// Stale: replace it, but only if no other run replaced it first.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$taken = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				(string) time(),
				self::LOCK,
				(string) $since
			)
		);

		wp_cache_delete( self::LOCK, 'options' );

		return (bool) $taken;
	}

	/**
	 * Release the lock taken by acquire_lock().
	 *
	 * @return void
	 */
	private function release_lock() {
		delete_option( self::LOCK );
	}
}
