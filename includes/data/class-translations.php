<?php
/**
 * Translation storage repository.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Data;

use Vernabridge\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes translated fields. Originals are never modified:
 * every translation lives in its own row keyed by object, field and language.
 */
class Translations {

	const CACHE_GROUP = 'vernabridge';

	/**
	 * Request memo: "type:id:lang" => [ field => row ].
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Hash used to detect source changes.
	 *
	 * @param string $text Source text.
	 * @return string
	 */
	public static function hash( $text ) {
		return md5( (string) $text );
	}

	/**
	 * All translated fields of one object in one language.
	 *
	 * @param string $type Object type (post, term, string).
	 * @param int    $id   Object ID.
	 * @param string $lang Language.
	 * @return array<string, object> Rows keyed by field.
	 */
	public static function for_object( $type, $id, $lang ) {
		global $wpdb;
		$key = $type . ':' . (int) $id . ':' . $lang;
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}

		$rows = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false === $rows ) {
			$table   = Installer::table( 'translations' );
			$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "SELECT field, translated, status, source_hash, is_manual, updated_at FROM %i WHERE object_type = %s AND object_id = %d AND language = %s", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$type,
					$id,
					$lang
				)
			);
			$rows    = array();
			foreach ( (array) $results as $row ) {
				$rows[ $row->field ] = $row;
			}
			wp_cache_set( $key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}

		self::$memo[ $key ] = $rows;
		return $rows;
	}

	/**
	 * One translated value, or null when unavailable.
	 *
	 * @param string $type  Object type.
	 * @param int    $id    Object ID.
	 * @param string $field Field.
	 * @param string $lang  Language.
	 * @return string|null
	 */
	public static function get( $type, $id, $field, $lang ) {
		$rows = self::for_object( $type, $id, $lang );
		if ( isset( $rows[ $field ] ) && null !== $rows[ $field ]->translated && 'pending' !== $rows[ $field ]->status ) {
			return $rows[ $field ]->translated;
		}
		return null;
	}

	/**
	 * Upserts a translation.
	 *
	 * @param string $type       Object type.
	 * @param int    $id         Object ID.
	 * @param string $field      Field.
	 * @param string $lang       Language.
	 * @param string $source     Source text.
	 * @param string $translated Translated text (null = pending).
	 * @param bool   $manual     Edited by a human.
	 * @return bool
	 */
	public static function save( $type, $id, $field, $lang, $source, $translated, $manual = false ) {
		global $wpdb;
		$table = Installer::table( 'translations' );

		$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "INSERT INTO %i (object_type, object_id, field, language, source_hash, source_text, translated, status, is_manual, updated_at) VALUES (%s, %d, %s, %s, %s, %s, %s, %s, %d, %s) ON DUPLICATE KEY UPDATE source_hash = VALUES(source_hash), source_text = VALUES(source_text), translated = VALUES(translated), status = VALUES(status), is_manual = VALUES(is_manual), updated_at = VALUES(updated_at)", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$type,
				$id,
				$field,
				$lang,
				self::hash( $source ),
				'string' === $type ? $source : '',
				null === $translated ? '' : $translated,
				null === $translated ? 'pending' : 'translated',
				$manual ? 1 : 0,
				current_time( 'mysql', true )
			)
		);

		self::forget( $type, $id, $lang );
		return false !== $result;
	}

	/**
	 * Marks fields whose source changed as outdated.
	 *
	 * @param string $type   Object type.
	 * @param int    $id     Object ID.
	 * @param array  $hashes field => current source hash.
	 * @return int Number of rows newly outdated.
	 */
	public static function mark_outdated( $type, $id, array $hashes ) {
		global $wpdb;
		$table   = Installer::table( 'translations' );
		$changed = 0;
		foreach ( $hashes as $field => $hash ) {
			$changed += (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "UPDATE %i SET status = 'outdated' WHERE object_type = %s AND object_id = %d AND field = %s AND source_hash <> %s AND status = 'translated'", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$type,
					$id,
					$field,
					$hash
				)
			);
		}
		if ( $changed ) {
			self::forget_object( $type, $id );
		}
		return $changed;
	}

	/**
	 * Deletes every translation of an object.
	 *
	 * @param string      $type Object type.
	 * @param int         $id   Object ID.
	 * @param string|null $lang Optional language.
	 */
	public static function delete_object( $type, $id, $lang = null ) {
		global $wpdb;
		$where = array(
			'object_type' => $type,
			'object_id'   => $id,
		);
		if ( $lang ) {
			$where['language'] = $lang;
		}
		$wpdb->delete( Installer::table( 'translations' ), $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::forget_object( $type, $id );
	}

	/**
	 * Per-language status for a set of objects (for list tables).
	 *
	 * @param string $type Object type.
	 * @param int[]  $ids  Object IDs.
	 * @return array id => lang => status (translated|outdated|partial).
	 */
	public static function statuses( $type, array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$table        = Installer::table( 'translations' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT object_id, language, SUM(status = 'outdated') AS outdated, SUM(is_manual) AS manual, COUNT(*) AS total, MAX(updated_at) AS updated FROM %i WHERE object_type = %s AND object_id IN ({$placeholders}) GROUP BY object_id, language", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $table, $type ), $ids )
			)
		);
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->object_id ][ $row->language ] = array(
				'status'  => (int) $row->outdated > 0 ? 'outdated' : 'translated',
				'manual'  => (int) $row->manual > 0,
				'updated' => $row->updated,
			);
		}
		return $map;
	}

	/**
	 * Aggregated counts per language and object type.
	 *
	 * @return array lang => [ translated => n, outdated => n ].
	 */
	public static function coverage_counts( $type = 'post' ) {
		global $wpdb;
		$table = Installer::table( 'translations' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT language, COUNT(DISTINCT object_id) AS objects, COUNT(DISTINCT CASE WHEN status = 'outdated' THEN object_id END) AS outdated FROM %i WHERE object_type = %s AND field = 'title' GROUP BY language", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$type
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->language ] = array(
				'objects'  => (int) $row->objects,
				'outdated' => (int) $row->outdated,
			);
		}
		return $out;
	}

	/**
	 * Total translated words estimate (characters / 5) — cheap aggregate.
	 *
	 * @return int
	 */
	public static function total_strings() {
		global $wpdb;
		$table = Installer::table( 'translations' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status <> 'pending'", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Pending UI strings awaiting translation for a language.
	 *
	 * @param string $lang  Language.
	 * @param int    $limit Limit.
	 * @return array field(hash) => source text.
	 */
	public static function pending_strings( $lang, $limit = 50 ) {
		global $wpdb;
		$table = Installer::table( 'translations' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT field, source_text FROM %i WHERE object_type = 'string' AND language = %s AND status IN ('pending','outdated') LIMIT %d", $table, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$lang,
				$limit
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->field ] = $row->source_text;
		}
		return $out;
	}

	/**
	 * Count of pending strings per language.
	 *
	 * @return array lang => count.
	 */
	public static function pending_string_counts() {
		global $wpdb;
		$table = Installer::table( 'translations' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT language, COUNT(*) AS n FROM %i WHERE object_type = 'string' AND status IN ('pending','outdated') GROUP BY language", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return wp_list_pluck( (array) $rows, 'n', 'language' );
	}

	/**
	 * Lists UI strings with their translation for a language.
	 *
	 * @param string $lang   Language.
	 * @param string $search Search term.
	 * @param int    $limit  Limit.
	 * @param int    $offset Offset.
	 * @return array
	 */
	public static function list_strings( $lang, $search = '', $limit = 50, $offset = 0 ) {
		global $wpdb;
		$table = Installer::table( 'translations' );
		$where = $wpdb->prepare( "object_type = 'string' AND language = %s", $lang );
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND (source_text LIKE %s OR translated LIKE %s)', $like, $like );
		}
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, field, source_text, translated, status, is_manual, updated_at FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $table, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'total' => $total,
			'items' => $rows,
		);
	}

	/**
	 * Drops request + persistent cache for one object/language.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @param string $lang Language.
	 */
	public static function forget( $type, $id, $lang ) {
		$key = $type . ':' . (int) $id . ':' . $lang;
		unset( self::$memo[ $key ] );
		wp_cache_delete( $key, self::CACHE_GROUP );
	}

	/**
	 * Drops caches for every language of an object.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 */
	public static function forget_object( $type, $id ) {
		foreach ( \Vernabridge\Languages::targets() as $lang ) {
			self::forget( $type, $id, $lang );
		}
	}
}
