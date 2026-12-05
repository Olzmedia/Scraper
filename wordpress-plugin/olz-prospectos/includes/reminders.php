<?php
/**
 * Recordatorios con fecha («llamar el martes a las 10»): salen en «Contactar hoy» y suenan en el teléfono.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_remind_when' ) ) {
	/**
	 * Convierte «1h», «manana», «3d», «7d» o «AAAA-MM-DD HH:MM» en fecha (hora local del sitio).
	 */
	function olzp_remind_when( $when ) {
		$now  = strtotime( olzp_now() );
		$when = trim( (string) $when );
		switch ( $when ) {
			case '1h':
				return gmdate( 'Y-m-d H:i:00', $now + HOUR_IN_SECONDS );
			case '3h':
				return gmdate( 'Y-m-d H:i:00', $now + 3 * HOUR_IN_SECONDS );
			case 'manana':
				return gmdate( 'Y-m-d', $now + DAY_IN_SECONDS ) . ' 09:00:00';
			case '3d':
				return gmdate( 'Y-m-d', $now + 3 * DAY_IN_SECONDS ) . ' 09:00:00';
			case '7d':
				return gmdate( 'Y-m-d', $now + 7 * DAY_IN_SECONDS ) . ' 09:00:00';
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}):(\d{2})/', $when, $m ) ) {
			$ts = strtotime( $m[1] . ' ' . sprintf( '%02d', $m[2] ) . ':' . $m[3] . ':00' );
			return $ts ? gmdate( 'Y-m-d H:i:00', $ts ) : '';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $when ) ) {
			return $when . ' 09:00:00';
		}
		return '';
	}
}

if ( ! function_exists( 'olzp_remind_label' ) ) {
	function olzp_remind_label( $at ) {
		$ts    = strtotime( $at );
		$today = current_time( 'Y-m-d' );
		$day   = gmdate( 'Y-m-d', $ts );
		$hour  = gmdate( 'H:i', $ts );
		if ( $day === $today ) {
			return 'hoy ' . $hour;
		}
		if ( gmdate( 'Y-m-d', strtotime( $today ) + DAY_IN_SECONDS ) === $day ) {
			return 'mañana ' . $hour;
		}
		return gmdate( 'd/m', $ts ) . ' ' . $hour;
	}
}

if ( ! function_exists( 'olzp_remind_set' ) ) {
	/** Pone (o cambia) el recordatorio de un negocio. Devuelve true o un texto de error. */
	function olzp_remind_set( $id, $when, $note = '' ) {
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$at = olzp_remind_when( $when );
		if ( '' === $at ) {
			return 'Elige cuándo te lo recuerdo.';
		}
		$note = trim( wp_strip_all_tags( (string) $note ) );
		$note = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 200 ) : substr( $note, 0, 200 );
		olzp_update_prospect( $p['id'], array( 'remind_at' => $at, 'remind_note' => $note, 'remind_alerted' => 0 ) );
		olzp_event( $p['id'], 'recordatorio', 'Recordatorio para ' . olzp_remind_label( $at ) . ( '' !== $note ? ': ' . $note : '' ) );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

if ( ! function_exists( 'olzp_remind_clear' ) ) {
	function olzp_remind_clear( $id ) {
		olzp_update_prospect( (int) $id, array( 'remind_at' => null, 'remind_note' => '', 'remind_alerted' => 0 ) );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

if ( ! function_exists( 'olzp_reminders_due' ) ) {
	/** Avisa al teléfono (y por Telegram o correo) de los recordatorios que ya vencieron. */
	function olzp_reminders_due() {
		global $wpdb;
		$t    = olzp_table( 'prospects' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE remind_at IS NOT NULL AND remind_at <= %s AND remind_alerted = 0 ORDER BY remind_at ASC LIMIT 20", olzp_now() ), ARRAY_A );
		foreach ( $rows as $p ) {
			$wpdb->update( $t, array( 'remind_alerted' => 1 ), array( 'id' => $p['id'] ) );
			$title = '⏰ Recordatorio: ' . $p['name'];
			$text  = '' !== $p['remind_note'] ? $p['remind_note'] : 'Te pediste recordar contactarlo.';
			if ( function_exists( 'olzp_phone_alert' ) ) {
				olzp_phone_alert( $p['id'], $title, $text, in_array( $p['status'], array( 'propuesta', 'negociando' ), true ) ? 'seguimiento' : 'llamar' );
			}
			olzp_notify( 'reply', $title, array( $text, $p['phone'] ? 'Teléfono: ' . $p['phone'] : '' ) );
		}
		if ( $rows ) {
			delete_transient( 'olzp_today_count' );
		}
		return count( $rows );
	}
}
