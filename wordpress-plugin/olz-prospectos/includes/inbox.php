<?php
/**
 * Bandeja de respuestas: cada respuesta de un cliente completa, con la conversación
 * (tus correos, sus respuestas y lo que le contestaste) para verla y responder desde la app.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_reply_body' ) ) {
	/** Texto de la respuesta sin lo citado (« El … escribió: », líneas con >). Conserva los saltos de línea. */
	function olzp_reply_body( $text, $max = 6000 ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$out  = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$t = rtrim( $line );
			if ( preg_match( '/^(El|On|Le|Am)\s.+(escribió|wrote|a écrit|schrieb)\s*:?$/iu', trim( $t ) ) || preg_match( '/^-{2,}\s*(Original Message|Mensaje original)/i', trim( $t ) ) || preg_match( '/^(De|From):\s/i', trim( $t ) ) ) {
				break;
			}
			if ( 0 === strpos( ltrim( $t ), '>' ) ) {
				continue;
			}
			$out[] = $t;
		}
		$clean = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $clean ) > $max ) {
			$clean = rtrim( mb_substr( $clean, 0, $max ) ) . '…';
		}
		return $clean;
	}
}

if ( ! function_exists( 'olzp_message_add' ) ) {
	/**
	 * Guarda un mensaje de la conversación. $dir: in (te escribió) | out (le escribiste).
	 * $channel: email | form | whatsapp. Con $msg_id no se guarda dos veces.
	 */
	function olzp_message_add( $pid, $dir, $channel, $subject, $body, $msg_id = '' ) {
		global $wpdb;
		$t = olzp_table( 'messages' );
		if ( '' !== $msg_id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE msg_id = %s", $msg_id ) ) ) {
			return 0;
		}
		$wpdb->insert(
			$t,
			array(
				'prospect_id' => (int) $pid,
				'dir'         => 'out' === $dir ? 'out' : 'in',
				'channel'     => in_array( $channel, array( 'email', 'form', 'whatsapp' ), true ) ? $channel : 'email',
				'subject'     => function_exists( 'mb_substr' ) ? mb_substr( (string) $subject, 0, 250 ) : substr( (string) $subject, 0, 250 ),
				'body'        => (string) $body,
				'msg_id'      => (string) $msg_id,
				'created_at'  => olzp_now(),
				'read_at'     => 'out' === $dir ? olzp_now() : null,
			)
		);
		return (int) $wpdb->insert_id;
	}
}

if ( ! function_exists( 'olzp_inbox_unread' ) ) {
	function olzp_inbox_unread() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT prospect_id) FROM ' . olzp_table( 'messages' ) . " WHERE dir = 'in' AND read_at IS NULL" );
	}
}

if ( ! function_exists( 'olzp_inbox_list' ) ) {
	/** Conversaciones con respuestas del cliente, la más reciente primero. $filter: all | unread. */
	function olzp_inbox_list( $filter = 'all' ) {
		global $wpdb;
		$m      = olzp_table( 'messages' );
		$t      = olzp_table( 'prospects' );
		$labels = olzp_status_labels();
		$rows   = $wpdb->get_results(
			"SELECT p.*, x.last_at, x.unread, x.total,
				( SELECT m2.body FROM $m m2 WHERE m2.prospect_id = p.id ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1 ) AS last_body,
				( SELECT m3.dir FROM $m m3 WHERE m3.prospect_id = p.id ORDER BY m3.created_at DESC, m3.id DESC LIMIT 1 ) AS last_dir
			FROM ( SELECT prospect_id, MAX(created_at) AS last_at, SUM(CASE WHEN dir = 'in' AND read_at IS NULL THEN 1 ELSE 0 END) AS unread, COUNT(*) AS total
				FROM $m GROUP BY prospect_id HAVING SUM(CASE WHEN dir = 'in' THEN 1 ELSE 0 END) > 0 ) x
			JOIN $t p ON p.id = x.prospect_id " . ( 'unread' === $filter ? 'WHERE x.unread > 0 ' : '' ) . 'ORDER BY x.last_at DESC LIMIT 100',
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $r ) {
			$ts    = strtotime( $r['last_at'] );
			$text  = trim( preg_replace( '/\s+/u', ' ', (string) $r['last_body'] ) );
			$text  = function_exists( 'mb_substr' ) && mb_strlen( $text ) > 120 ? mb_substr( $text, 0, 120 ) . '…' : $text;
			$out[] = array(
				'id'     => (int) $r['id'],
				'name'   => (string) $r['name'],
				'text'   => ( 'out' === $r['last_dir'] ? 'Tú: ' : '' ) . $text,
				'when'   => gmdate( 'Y-m-d', $ts ) === current_time( 'Y-m-d' ) ? gmdate( 'H:i', $ts ) : gmdate( 'd/m', $ts ),
				'unread' => (int) $r['unread'],
				'status' => isset( $labels[ $r['status'] ] ) ? $labels[ $r['status'] ] : $r['status'],
				'key'    => (string) $r['status'],
			);
		}
		return array(
			'items'  => $out,
			'unread' => olzp_inbox_unread(),
			'filter' => 'unread' === $filter ? 'unread' : 'all',
		);
	}
}

if ( ! function_exists( 'olzp_inbox_thread' ) ) {
	/** Conversación completa con un negocio (y la marca como leída). */
	function olzp_inbox_thread( $pid, $mark_read = true ) {
		global $wpdb;
		$p = olzp_get_prospect( (int) $pid );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$m    = olzp_table( 'messages' );
		$msgs = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT subject, body, sent_at, open_count, step FROM ' . olzp_table( 'queue' ) . " WHERE prospect_id = %d AND status = 'enviado' AND sent_at IS NOT NULL", $p['id'] ), ARRAY_A ) as $q ) {
			$msgs[] = array(
				'dir'     => 'out',
				'channel' => 'email',
				'auto'    => true,
				'subject' => (string) $q['subject'],
				'body'    => trim( wp_strip_all_tags( (string) $q['body'] ) ),
				'at'      => (string) $q['sent_at'],
				'opens'   => (int) $q['open_count'],
			);
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $m WHERE prospect_id = %d", $p['id'] ), ARRAY_A ) as $r ) {
			$msgs[] = array(
				'dir'     => $r['dir'],
				'channel' => $r['channel'],
				'auto'    => false,
				'subject' => (string) $r['subject'],
				'body'    => (string) $r['body'],
				'at'      => (string) $r['created_at'],
				'opens'   => 0,
			);
		}
		usort(
			$msgs,
			function ( $a, $b ) {
				return strcmp( $a['at'], $b['at'] );
			}
		);
		foreach ( $msgs as &$x ) {
			$ts      = strtotime( $x['at'] );
			$x['when'] = gmdate( 'Y-m-d', $ts ) === current_time( 'Y-m-d' ) ? 'Hoy ' . gmdate( 'H:i', $ts ) : gmdate( 'd/m H:i', $ts );
			unset( $x['at'] );
		}
		unset( $x );
		if ( $mark_read ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $m SET read_at = %s WHERE prospect_id = %d AND dir = 'in' AND read_at IS NULL", olzp_now(), $p['id'] ) );
		}
		$labels = olzp_status_labels();
		$it     = function_exists( 'olzp_today_item' ) ? olzp_today_item( $p, 'respondio', '' ) : array( 'wa' => '', 'tel' => '' );
		return array(
			'id'       => (int) $p['id'],
			'name'     => (string) $p['name'],
			'email'    => (string) $p['email'],
			'status'   => isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'],
			'key'      => (string) $p['status'],
			'wa'       => $it['wa'],
			'tel'      => $it['tel'],
			'subject'  => function_exists( 'olzp_reply_subject' ) ? olzp_reply_subject( $p ) : '',
			'messages' => $msgs,
			'replies'  => function_exists( 'olzp_quick_replies' ) ? olzp_quick_replies( $p ) : array(),
			'packages' => function_exists( 'olzp_packages' ) ? olzp_packages() : array(),
			'unread'   => olzp_inbox_unread(),
		);
	}
}

if ( ! function_exists( 'olzp_inbox_send' ) ) {
	/** Le respondes por correo (escrito por ti) desde la conversación. */
	function olzp_inbox_send( $pid, $text ) {
		$p    = olzp_get_prospect( (int) $pid );
		$text = trim( sanitize_textarea_field( (string) $text ) );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		if ( '' === $text ) {
			return 'Escribe tu respuesta.';
		}
		$ok = olzp_send_direct( $p, olzp_reply_subject( $p ), $text );
		if ( true !== $ok ) {
			return $ok;
		}
		olzp_event( $p['id'], 'respuesta', 'Le respondiste por correo' );
		olzp_event( $p['id'], 'atendido', 'Le respondiste desde la bandeja' );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

if ( ! function_exists( 'olzp_inbox_incoming' ) ) {
	/**
	 * Llegó un correo de un cliente que ya está en conversación (respondió antes, propuesta, cliente…):
	 * se guarda en la bandeja y te avisa al teléfono.
	 */
	function olzp_inbox_incoming( $pid, $subject, $body, $msg_id ) {
		$p = olzp_get_prospect( (int) $pid );
		if ( ! $p || ! olzp_message_add( $p['id'], 'in', 'email', $subject, $body, $msg_id ) ) {
			return false;
		}
		$snip = function_exists( 'olzp_clean_reply' ) ? olzp_clean_reply( $body, 160 ) : $body;
		olzp_event( $p['id'], 'respondio', 'Te escribió de nuevo: «' . $snip . '»' );
		if ( 'respondio' === $p['status'] ) {
			delete_transient( 'olzp_today_count' );
		}
		if ( function_exists( 'olzp_phone_alert' ) ) {
			olzp_phone_alert( $p['id'], '✉️ ' . $p['name'] . ' te escribió', '«' . $snip . '»', 'respondio', array( 'thread' => true ) );
		}
		olzp_notify( 'reply', '✉️ ' . $p['name'] . ' te escribió de nuevo', array( $subject ? 'Asunto: ' . $subject : '', '«' . $snip . '»' ) );
		return true;
	}
}

add_action(
	'rest_api_init',
	function () {
		$routes = array(
			'inbox'  => function ( $b ) {
				return olzp_inbox_list( isset( $b['filter'] ) ? (string) $b['filter'] : 'all' );
			},
			'thread' => function ( $b ) {
				$id = isset( $b['id'] ) ? (int) $b['id'] : 0;
				if ( isset( $b['op'] ) && 'send' === $b['op'] ) {
					$r = olzp_inbox_send( $id, isset( $b['text'] ) ? (string) $b['text'] : '' );
					if ( true !== $r ) {
						return $r;
					}
				}
				return olzp_inbox_thread( $id );
			},
		);
		foreach ( $routes as $path => $fn ) {
			register_rest_route(
				'olzp/v1',
				'/mobile/' . $path,
				array(
					'methods'             => 'POST',
					'permission_callback' => 'olzp_mobile_permission',
					'callback'            => function ( $request ) use ( $fn ) {
						$r = $fn( (array) $request->get_json_params() );
						return is_array( $r ) ? rest_ensure_response( $r ) : new WP_Error( 'olzp_inbox', (string) $r, array( 'status' => 400 ) );
					},
				)
			);
		}
	}
);
