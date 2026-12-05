<?php
/**
 * Tus propias visitas (desde el teléfono o el PC) no cuentan como vistas del cliente.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_request_ip' ) ) {
	function olzp_request_ip() {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$ip = trim( explode( ',', (string) wp_unslash( $_SERVER[ $h ] ) )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '';
	}
}

if ( ! function_exists( 'olzp_owner_token' ) ) {
	/** Marca que llevan tus enlaces (?yo=…) y tu cookie. */
	function olzp_owner_token() {
		return substr( olzp_hash( 'owner-device' ), 0, 12 );
	}
}

if ( ! function_exists( 'olzp_owner_url' ) ) {
	/** Enlace para abrirlo tú (desde la app o WordPress) sin que cuente como visita del cliente. */
	function olzp_owner_url( $url ) {
		return '' === (string) $url ? '' : add_query_arg( 'yo', olzp_owner_token(), $url );
	}
}

if ( ! function_exists( 'olzp_owner_seen' ) ) {
	/** Guarda la IP desde la que estás usando la app o WordPress (6 horas). */
	function olzp_owner_seen( $ip = null ) {
		$ip = null === $ip ? olzp_request_ip() : $ip;
		if ( '' === $ip ) {
			return;
		}
		$now  = strtotime( olzp_now() );
		$list = get_option( 'olzp_owner_ips', array() );
		$list = is_array( $list ) ? $list : array();
		if ( isset( $list[ $ip ] ) && $now - (int) $list[ $ip ] < 300 ) {
			return; // Ya está fresca: no escribir en cada petición.
		}
		$list[ $ip ] = $now;
		foreach ( $list as $k => $t ) {
			if ( $now - (int) $t > 6 * HOUR_IN_SECONDS ) {
				unset( $list[ $k ] );
			}
		}
		arsort( $list );
		update_option( 'olzp_owner_ips', array_slice( $list, 0, 20, true ), false );
	}
}

if ( ! function_exists( 'olzp_is_owner_visit' ) ) {
	/**
	 * ¿Eres tú? Sesión de administrador, tu cookie, un enlace con ?yo=… o la misma IP
	 * que tu teléfono o tu PC usaron en las últimas 6 horas.
	 */
	function olzp_is_owner_visit() {
		if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
			return true;
		}
		$tok = olzp_owner_token();
		if ( ( isset( $_COOKIE['olzp_yo'] ) && hash_equals( $tok, (string) $_COOKIE['olzp_yo'] ) ) || ( isset( $_GET['yo'] ) && hash_equals( $tok, (string) wp_unslash( $_GET['yo'] ) ) ) ) {
			return true;
		}
		$ip   = olzp_request_ip();
		$list = get_option( 'olzp_owner_ips', array() );
		return '' !== $ip && is_array( $list ) && isset( $list[ $ip ] ) && strtotime( olzp_now() ) - (int) $list[ $ip ] <= 6 * HOUR_IN_SECONDS;
	}
}

if ( ! function_exists( 'olzp_owner_cookie' ) ) {
	/** Si eres tú, deja una cookie de 1 año en ese navegador para no contarte nunca más. */
	function olzp_owner_cookie() {
		if ( headers_sent() || ! olzp_is_owner_visit() ) {
			return;
		}
		if ( isset( $_COOKIE['olzp_yo'] ) && hash_equals( olzp_owner_token(), (string) $_COOKIE['olzp_yo'] ) ) {
			return;
		}
		setcookie( 'olzp_yo', olzp_owner_token(), array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}
}

if ( ! function_exists( 'olzp_reset_views' ) ) {
	/** «Esas vistas fueron mías»: pone en cero las vistas del diagnóstico y la propuesta. */
	function olzp_reset_views( $id ) {
		global $wpdb;
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = %d AND type IN ('diagnostico','propuesta_vista','caliente')", $p['id'] ) );
		$wpdb->update( olzp_table( 'prospects' ), array( 'audit_views' => 0, 'audit_viewed_at' => null, 'proposal_views' => 0, 'proposal_viewed_at' => null ), array( 'id' => $p['id'] ) );
		olzp_event( $p['id'], 'nota', 'Vistas reiniciadas (eran tuyas)' );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

// Tu PC: mientras uses WordPress como administrador, esa IP queda marcada como tuya.
add_action(
	'admin_init',
	function () {
		if ( current_user_can( 'manage_options' ) && ! wp_doing_ajax() ) {
			olzp_owner_seen();
		}
	}
);
