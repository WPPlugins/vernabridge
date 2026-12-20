<?php
/**
 * Activity / history log.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Data;

use Vernabridge\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only history of translation events and errors.
 */
class Activity {

	/**
	 * Records an event.
	 *
	 * @param string $action  translated|failed|queued|edited|reset|settings.
	 * @param string $type    Object type.
	 * @param int    $id      Object ID.
	 * @param string $lang    Language.
	 * @param string $message Message.
	 * @param string $level   info|success|error.
	 */
	public static function log( $action, $type = '', $id = 0, $lang = '', $message = '', $level = 'info' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installer::table( 'activity' ),
			array(
				'object_type' => substr( (string) $type, 0, 20 ),
				'object_id'   => (int) $id,
				'language'    => substr( (string) $lang, 0, 12 ),
				'action'      => substr( (string) $action, 0, 30 ),
				'level'       => $level,
				'message'     => wp_strip_all_tags( (string) $message ),
				'user_id'     => get_current_user_id(),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Recent entries.
	 *
	 * @param array $args level, limit, offset.
	 * @return array{items: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'level'  => '',
				'limit'  => 30,
				'offset' => 0,
			)
		);
		$table = Installer::table( 'activity' );
		$level = (string) $args['level'];
		// "%s = ''" disables the level filter when none is given; no SQL is built from strings.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR level = %s )", $table, $level, $level ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR level = %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $table, $level, $level, (int) $args['limit'], (int) $args['offset'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = array(
				'id'         => (int) $row->id,
				'action'     => $row->action,
				'level'      => $row->level,
				'message'    => $row->message,
				'language'   => $row->language,
				'object'     => self::describe( $row->object_type, (int) $row->object_id ),
				'created_at' => \Vernabridge\Data\Activity::iso( $row->created_at ),
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Human label for an object.
	 *
	 * @param string $type Type.
	 * @param int    $id   ID.
	 * @return array{label: string, link: string, type: string}
	 */
	public static function describe( $type, $id ) {
		$label = '';
		$link  = '';
		// Name and link only objects the viewer may edit; others stay anonymous.
		if ( 'post' === $type && $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				$label = get_the_title( $id );
				$link  = (string) get_edit_post_link( $id, 'raw' );
			} else {
				$label = __( 'Restricted item', 'vernabridge' );
			}
		} elseif ( 'term' === $type && $id && ! current_user_can( 'edit_term', $id ) ) {
			$label = __( 'Restricted item', 'vernabridge' );
		} elseif ( 'term' === $type && $id ) {
			$term  = get_term( $id );
			$label = $term && ! is_wp_error( $term ) ? $term->name : '';
			$link  = (string) get_edit_term_link( $id );
		} elseif ( 'strings' === $type || 'string' === $type ) {
			$label = __( 'Interface strings', 'vernabridge' );
		}
		return array(
			'type'  => $type,
			'label' => html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ),
			'link'  => $link,
		);
	}

	/**
	 * UTC MySQL datetime to ISO 8601 with an explicit offset, so browsers
	 * don't read it as local time.
	 *
	 * @param string $utc_mysql UTC datetime.
	 * @return string|null
	 */
	public static function iso( $utc_mysql ) {
		if ( ! $utc_mysql || '0000-00-00 00:00:00' === $utc_mysql ) {
			return null;
		}
		return gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $utc_mysql . ' UTC' ) );
	}

	/**
	 * Removes entries older than 90 days.
	 */
	public static function prune() {
		global $wpdb;
		$table = Installer::table( 'activity' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
