<?php
/**
 * Background job queue.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Queue;

use Vernabridge\Data\Activity;
use Vernabridge\Engine\Post_Translator;
use Vernabridge\Engine\Strings;
use Vernabridge\Engine\Term_Translator;
use Vernabridge\Installer;
use Vernabridge\Languages;
use Vernabridge\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent queue processed by WP-Cron (and on demand from the dashboard).
 * - De-duplicates: one active job per object + language.
 * - Locks: only one worker runs at a time.
 * - Retries with exponential backoff, then reports the failure.
 */
class Queue {

	const CRON_HOOK  = 'vernabridge_process_queue';
	const LOCK       = 'vernabridge_queue_lock';
	const TIME_LIMIT = 20;

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'vernabridge_daily', array( Activity::class, 'prune' ) );
	}

	/**
	 * Adds a one-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['vernabridge_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (Vernabridge)', 'vernabridge' ),
		);
		return $schedules;
	}

	/**
	 * Ensures cron events exist.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 30, 'vernabridge_minute', self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( 'vernabridge_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'vernabridge_daily' );
		}
	}

	/**
	 * Adds a job unless an equivalent one is already waiting.
	 *
	 * @param string $type     post|term|strings.
	 * @param int    $id       Object ID.
	 * @param string $lang     Language.
	 * @param int    $priority Lower runs first.
	 * @param bool   $force    Re-translate everything.
	 * @return int|false Job ID.
	 */
	public static function enqueue( $type, $id, $lang, $priority = 10, $force = false ) {
		global $wpdb;
		if ( ! Languages::is_target( $lang ) ) {
			return false;
		}
		$table  = Installer::table( 'jobs' );
		$status = $force ? 'queued_force' : 'queued';

		$existing = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT id, priority, status FROM %i WHERE object_type = %s AND object_id = %d AND language = %s AND status IN ('queued','queued_force','processing') LIMIT 1", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$type,
				$id,
				$lang
			)
		);
		if ( $existing ) {
			$update = array();
			if ( (int) $existing->priority > $priority ) {
				$update['priority'] = $priority;
			}
			if ( $force && 'queued' === $existing->status ) {
				$update['status'] = 'queued_force';
			}
			if ( $update ) {
				$wpdb->update( $table, $update, array( 'id' => $existing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			return (int) $existing->id;
		}

		$now = current_time( 'mysql', true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'object_type'  => $type,
				'object_id'    => (int) $id,
				'language'     => $lang,
				'status'       => $status,
				'priority'     => max( 0, min( 255, (int) $priority ) ),
				'attempts'     => 0,
				'user_id'      => get_current_user_id(),
				'available_at' => $now,
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Enqueues many objects × languages efficiently.
	 *
	 * @param string $type  Type.
	 * @param int[]  $ids   IDs.
	 * @param array  $langs Languages.
	 * @param bool   $force Force.
	 * @return int Jobs added or updated.
	 */
	public static function enqueue_many( $type, array $ids, array $langs, $force = false ) {
		$count = 0;
		foreach ( $ids as $id ) {
			foreach ( $langs as $lang ) {
				if ( self::enqueue( $type, (int) $id, $lang, 10, $force ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Cron/worker entry point.
	 *
	 * @param int $budget Seconds available.
	 * @return array Summary.
	 */
	public static function run( $budget = self::TIME_LIMIT ) {
		$summary = array(
			'processed' => 0,
			'failed'    => 0,
			'locked'    => false,
		);

		if ( ! self::acquire_lock() ) {
			$summary['locked'] = true;
			return $summary;
		}

		$status = \Vernabridge\AI\AI_Adapter::status();
		if ( ! $status['ready'] ) {
			self::release_lock();
			$summary['error'] = $status['message'];
			return $summary;
		}

		self::recover_stale();
		$start = microtime( true );
		$limit = (int) Settings::get( 'batch_size', 5 );

		try {
			while ( microtime( true ) - $start < $budget && $summary['processed'] + $summary['failed'] < $limit ) {
				$job = self::claim();
				if ( ! $job ) {
					break;
				}
				$ok = self::execute( $job );
				$ok ? ++$summary['processed'] : ++$summary['failed'];
			}
		} finally {
			self::release_lock();
		}

		return $summary;
	}

	/**
	 * Claims the next due job.
	 *
	 * @return object|null
	 */
	private static function claim() {
		global $wpdb;
		$table = Installer::table( 'jobs' );
		$now   = current_time( 'mysql', true );
		$job   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT * FROM %i WHERE status IN ('queued','queued_force') AND available_at <= %s ORDER BY priority ASC, id ASC LIMIT 1", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);
		if ( ! $job ) {
			return null;
		}
		$job->force = 'queued_force' === $job->status;
		$claimed    = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'status'     => 'processing',
				'updated_at' => $now,
			),
			array(
				'id'     => $job->id,
				'status' => $job->status,
			)
		);
		return $claimed ? $job : null;
	}

	/**
	 * Runs one job and records the outcome.
	 *
	 * @param object $job Job row.
	 * @return bool
	 */
	private static function execute( $job ) {
		global $wpdb;
		$table = Installer::table( 'jobs' );

		if ( ! Languages::is_target( $job->language ) ) {
			$result = new WP_Error( 'vernabridge_inactive_language', __( 'The language is no longer active.', 'vernabridge' ) );
		} else {
			switch ( $job->object_type ) {
				case 'post':
					$result = ( new Post_Translator() )->translate( (int) $job->object_id, $job->language, $job->force );
					break;
				case 'term':
					$result = ( new Term_Translator() )->translate( (int) $job->object_id, $job->language, $job->force );
					break;
				case 'strings':
					$result = Strings::process_pending( $job->language );
					break;
				default:
					$result = apply_filters( 'vernabridge_execute_job', new WP_Error( 'vernabridge_unknown_job', __( 'Unknown job type.', 'vernabridge' ) ), $job );
			}
		}

		$now = current_time( 'mysql', true );

		if ( ! is_wp_error( $result ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'status'     => 'completed',
					'error'      => null,
					'attempts'   => (int) $job->attempts + 1,
					'updated_at' => $now,
				),
				array( 'id' => $job->id )
			);

			if ( 'strings' === $job->object_type ) {
				if ( ! empty( $result['translated'] ) ) {
					/* translators: %d: number of strings */
					Activity::log( 'translated', 'strings', 0, $job->language, sprintf( _n( '%d interface string translated', '%d interface strings translated', $result['translated'], 'vernabridge' ), $result['translated'] ), 'success' );
				}
				if ( ! empty( $result['remaining'] ) ) {
					self::enqueue( 'strings', 0, $job->language, 20 );
				}
			} elseif ( ! empty( $result['fields'] ) ) {
				/* translators: %d: number of fields */
				Activity::log( 'translated', $job->object_type, (int) $job->object_id, $job->language, sprintf( _n( '%d field translated', '%d fields translated', $result['fields'], 'vernabridge' ), $result['fields'] ), 'success' );
			}
			return true;
		}

		$attempts = (int) $job->attempts + 1;
		$max      = (int) Settings::get( 'max_attempts', 3 );
		$final    = $attempts >= $max || in_array( $result->get_error_code(), array( 'vernabridge_missing_post', 'vernabridge_missing_term', 'vernabridge_inactive_language' ), true );
		$backoff  = (int) ( MINUTE_IN_SECONDS * pow( 2, $attempts - 1 ) );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'status'       => $final ? 'failed' : ( $job->force ? 'queued_force' : 'queued' ),
				'error'        => $result->get_error_message(),
				'attempts'     => $attempts,
				'available_at' => gmdate( 'Y-m-d H:i:s', time() + $backoff ),
				'updated_at'   => $now,
			),
			array( 'id' => $job->id )
		);

		if ( $final ) {
			Activity::log( 'failed', $job->object_type, (int) $job->object_id, $job->language, $result->get_error_message(), 'error' );
		}
		return false;
	}

	/**
	 * Re-queues jobs left "processing" by a crashed worker.
	 */
	private static function recover_stale() {
		global $wpdb;
		$table = Installer::table( 'jobs' );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued' WHERE status = 'processing' AND updated_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// Keep the table small: completed jobs older than a week go away (history lives in the activity log).
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'completed' AND updated_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Atomic lock using add_option (fails when the row exists).
	 *
	 * @return bool
	 */
	private static function acquire_lock() {
		$expires = time() + self::TIME_LIMIT + 40;
		if ( add_option( self::LOCK, $expires, '', false ) ) {
			return true;
		}
		$current = (int) get_option( self::LOCK );
		if ( $current < time() ) {
			delete_option( self::LOCK );
			return add_option( self::LOCK, $expires, '', false );
		}
		return false;
	}

	/**
	 * Releases the lock.
	 */
	private static function release_lock() {
		delete_option( self::LOCK );
	}

	/**
	 * Job counts by status.
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$table  = Installer::table( 'jobs' );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i GROUP BY status", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array(
			'queued'     => 0,
			'processing' => 0,
			'completed'  => 0,
			'failed'     => 0,
		);
		foreach ( (array) $rows as $row ) {
			$key             = 'queued_force' === $row->status ? 'queued' : $row->status;
			$counts[ $key ] += (int) $row->n;
		}
		return $counts;
	}

	/**
	 * Failed jobs with details.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function failed( $limit = 20 ) {
		global $wpdb;
		$table = Installer::table( 'jobs' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'failed' ORDER BY updated_at DESC LIMIT %d", $table, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'       => (int) $row->id,
				'object'   => Activity::describe( $row->object_type, (int) $row->object_id ),
				'language' => $row->language,
				'error'    => $row->error,
				'attempts' => (int) $row->attempts,
				'updated'  => \Vernabridge\Data\Activity::iso( $row->updated_at ),
			);
		}
		return $out;
	}

	/**
	 * Active (queued/processing) job states for objects, for list UIs.
	 *
	 * @param string $type Object type.
	 * @param int[]  $ids  IDs.
	 * @return array id => lang => status.
	 */
	public static function active_for( $type, array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$table        = Installer::table( 'jobs' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT object_id, language, status, error FROM %i WHERE object_type = %s AND object_id IN ({$placeholders}) AND status IN ('queued','queued_force','processing','failed')", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $table, $type ), $ids )
			)
		);
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->object_id ][ $row->language ] = array(
				'status' => 'queued_force' === $row->status ? 'queued' : $row->status,
				'error'  => $row->error,
			);
		}
		return $map;
	}

	/**
	 * Re-queues failed jobs.
	 *
	 * @return int
	 */
	public static function retry_failed() {
		global $wpdb;
		$table = Installer::table( 'jobs' );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, error = NULL, available_at = %s WHERE status = 'failed'", $table, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Removes queued and failed jobs.
	 *
	 * @return int
	 */
	public static function clear() {
		global $wpdb;
		$table = Installer::table( 'jobs' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('queued','queued_force','failed')", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
