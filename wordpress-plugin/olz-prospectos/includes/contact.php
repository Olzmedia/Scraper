<?php
/**
 * Contactar más rápido: avisos al teléfono, respuestas rápidas y propuesta en un clic.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ───────────── Avisos al teléfono ───────────── */

if ( ! function_exists( 'olzp_phone_alert' ) ) {
	/**
	 * Deja un aviso para la app: llega como notificación con botones (en menos de 30 s si la app está activa).
	 * $kind decide el mensaje de WhatsApp ya escrito: respondio | llamar | seguimiento.
	 */
	function olzp_phone_alert( $pid, $title, $text = '', $kind = 'respondio', $extra = array() ) {
		$p = olzp_get_prospect( (int) $pid );
		if ( ! $p ) {
			return 0;
		}
		$it   = olzp_today_item( $p, in_array( $kind, array( 'respondio', 'llamar', 'seguimiento' ), true ) ? $kind : 'respondio', '' );
		$seq  = (int) get_option( 'olzp_phone_alert_seq', 0 ) + 1;
		$list = get_option( 'olzp_phone_alerts', array() );
		$list = is_array( $list ) ? $list : array();
		$list[] = array(
			'seq'   => $seq,
			'id'    => (int) $p['id'],
			'title' => function_exists( 'mb_substr' ) ? mb_substr( (string) $title, 0, 90 ) : substr( (string) $title, 0, 90 ),
			'text'  => function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 240 ) : substr( (string) $text, 0, 240 ),
			'wa'    => $it['wa'],
			'tel'   => $it['tel'],
			'at'    => olzp_now(),
		) + (array) $extra;
		update_option( 'olzp_phone_alerts', array_slice( $list, -30 ), false );
		update_option( 'olzp_phone_alert_seq', $seq, false );
		delete_transient( 'olzp_today_count' );
		return $seq;
	}
}

if ( ! function_exists( 'olzp_phone_notice' ) ) {
	/** Aviso al teléfono que no es de un negocio (buzón en pausa, informe semanal…). $open: mail | report. */
	function olzp_phone_notice( $title, $text = '', $open = '' ) {
		$seq  = (int) get_option( 'olzp_phone_alert_seq', 0 ) + 1;
		$list = get_option( 'olzp_phone_alerts', array() );
		$list = is_array( $list ) ? $list : array();
		$list[] = array(
			'seq'   => $seq,
			'id'    => 0,
			'title' => (string) $title,
			'text'  => (string) $text,
			'wa'    => '',
			'tel'   => '',
			'at'    => olzp_now(),
			'open'  => (string) $open,
		);
		update_option( 'olzp_phone_alerts', array_slice( $list, -30 ), false );
		update_option( 'olzp_phone_alert_seq', $seq, false );
		return $seq;
	}
}

if ( ! function_exists( 'olzp_phone_alerts_since' ) ) {
	/**
	 * Avisos nuevos para el teléfono. Con $after = -1 (app recién instalada) no manda los viejos.
	 */
	function olzp_phone_alerts_since( $after ) {
		$after = (int) $after;
		if ( $after < 0 ) {
			return array();
		}
		$list  = get_option( 'olzp_phone_alerts', array() );
		$limit = strtotime( olzp_now() ) - 6 * HOUR_IN_SECONDS;
		$out   = array();
		foreach ( is_array( $list ) ? $list : array() as $a ) {
			if ( (int) $a['seq'] > $after && strtotime( $a['at'] ) >= $limit ) {
				$out[] = $a;
			}
		}
		return array_slice( $out, -5 );
	}
}

/* ───────────── Paquetes y respuestas rápidas ───────────── */

if ( ! function_exists( 'olzp_parse_money' ) ) {
	/** «1.500.000», «1,500,000», «350,50», «$ 2.500» → número. */
	function olzp_parse_money( $value ) {
		$raw = preg_replace( '/[^\d.,]/', '', (string) $value );
		if ( '' === $raw ) {
			return 0.0;
		}
		if ( preg_match( '/^\d+([.,]\d{1,2})?$/', $raw ) ) {
			return round( (float) str_replace( ',', '.', $raw ), 2 );
		}
		return (float) preg_replace( '/[.,]/', '', $raw );
	}
}

if ( ! function_exists( 'olzp_packages' ) ) {
	/**
	 * Paquetes de Ajustes → Contacto: «Nombre | precio | punto; punto; punto», uno por línea.
	 */
	function olzp_packages() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) olzp_setting( 'packages' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$out[] = array(
				'name'  => $parts[0],
				'price' => isset( $parts[1] ) ? olzp_parse_money( $parts[1] ) : 0.0,
				'items' => isset( $parts[2] ) ? array_values( array_filter( array_map( 'trim', explode( ';', $parts[2] ) ) ) ) : array(),
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_quick_replies' ) ) {
	/**
	 * Respuestas rápidas de Ajustes → Contacto («## Título» y debajo el texto), ya armadas para el negocio.
	 */
	function olzp_quick_replies( $p = null ) {
		$vars = array();
		if ( $p ) {
			$works = array();
			foreach ( olzp_portfolio_items( '', 4 ) as $w ) {
				$works[] = '• ' . $w['name'] . ': ' . $w['url'];
			}
			$prices = array_filter( wp_list_pluck( olzp_packages(), 'price' ) );
			$s      = olzp_get_settings();
			$vars   = array(
				'nombre'       => $p['name'],
				'diagnostico'  => ! empty( $p['id'] ) ? olzp_audit_url( $p ) : '',
				'portafolio'   => implode( "\n", $works ),
				'precio_desde' => $prices ? olzp_money( min( $prices ) ) : 'un precio cerrado',
				'remitente'    => trim( (string) $s['sig_name'] ) ? trim( (string) $s['sig_name'] ) : olzp_brand( 'name' ),
			);
		}
		$out   = array();
		$cur   = null;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) olzp_setting( 'quick_replies' ) ) as $line ) {
			if ( preg_match( '/^##\s*(.+)$/u', trim( $line ), $m ) ) {
				if ( $cur ) {
					$out[] = $cur;
				}
				$cur = array( 'label' => trim( $m[1] ), 'text' => '' );
			} elseif ( $cur ) {
				$cur['text'] .= $line . "\n";
			}
		}
		if ( $cur ) {
			$out[] = $cur;
		}
		$res = array();
		foreach ( $out as $i => $r ) {
			$text = trim( preg_replace( "/\n{3,}/", "\n\n", olzp_render_template( $r['text'], $vars ) ) );
			if ( '' === $text ) {
				continue;
			}
			$res[] = array(
				'key'   => $i,
				'label' => $r['label'],
				'text'  => $text,
				'wa'    => $p && $p['phone'] ? olzp_wa_link( $p['phone'], $text, $p['country'] ) : '',
			);
		}
		return $res;
	}
}

if ( ! function_exists( 'olzp_reply_subject' ) ) {
	/** Asunto de la respuesta: «Re:» del último correo que le enviaste, para que quede en la misma conversación. */
	function olzp_reply_subject( $p ) {
		global $wpdb;
		$subj = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT subject FROM ' . olzp_table( 'queue' ) . " WHERE prospect_id = %d AND status = 'enviado' ORDER BY id DESC LIMIT 1", $p['id'] ) );
		$subj = trim( preg_replace( '/^(re|rv|fw|fwd)\s*:\s*/i', '', $subj ) );
		return 'Re: ' . ( '' !== $subj ? $subj : ( olzp_is_web_brand() ? 'diagnóstico de ' : olzp_brand_offer( $p )['name'] . ' para ' ) . $p['name'] );
	}
}

if ( ! function_exists( 'olzp_send_direct' ) ) {
	/**
	 * Correo uno a uno desde tu cuenta (mismo diseño y SMTP que los correos automáticos).
	 * Devuelve true o un texto de error.
	 */
	function olzp_send_direct( $p, $subject, $body, $cta = '' ) {
		if ( ! is_email( $p['email'] ) ) {
			return 'Este negocio no tiene correo.';
		}
		$s    = olzp_get_settings();
		$from = is_email( $s['from_email'] ) ? $s['from_email'] : get_option( 'admin_email' );
		$rep  = is_email( $s['reply_to'] ) ? $s['reply_to'] : $from;
		$s['mail_shot'] = 0;
		if ( $cta ) {
			$s['cta_label'] = $cta;
		}
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . wp_specialchars_decode( $s['from_name'] ) . ' <' . $from . '>',
			'Reply-To: ' . $rep,
		);
		$error = '';
		$fail  = function ( $wp_error ) use ( &$error ) {
			$error = $wp_error->get_error_message();
		};
		$plain = function_exists( 'olzp_email_plain' ) ? olzp_email_plain( $body, $p, $s ) : $body;
		$alt   = function ( $phpmailer ) use ( $plain ) {
			$phpmailer->AltBody = $plain;
			if ( function_exists( 'olzp_smtp_apply' ) ) {
				olzp_smtp_apply( $phpmailer );
			}
		};
		add_action( 'wp_mail_failed', $fail );
		add_action( 'phpmailer_init', $alt );
		$ok = wp_mail( $p['email'], $subject, olzp_render_email( $body, $p, $s ), $headers );
		remove_action( 'phpmailer_init', $alt );
		remove_action( 'wp_mail_failed', $fail );
		if ( ! $ok ) {
			olzp_log( 'No se pudo enviar el correo a ' . $p['email'] . ': ' . $error, 'error' );
			return 'No se pudo enviar el correo' . ( $error ? ': ' . $error : '.' );
		}
		if ( function_exists( 'olzp_message_add' ) ) {
			olzp_message_add( $p['id'], 'out', 'email', $subject, $body );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_today_reply' ) ) {
	/**
	 * Envía una respuesta rápida por correo y lo da por atendido. Devuelve true o un texto de error.
	 */
	function olzp_today_reply( $id, $key ) {
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$r = null;
		foreach ( olzp_quick_replies( $p ) as $q ) {
			if ( (string) $q['key'] === (string) $key ) {
				$r = $q;
			}
		}
		if ( ! $r ) {
			return 'Esa respuesta ya no existe. Recarga la página.';
		}
		$ok = olzp_send_direct( $p, olzp_reply_subject( $p ), $r['text'] );
		if ( true !== $ok ) {
			return $ok;
		}
		olzp_event( $p['id'], 'respuesta', 'Le respondiste por correo: «' . $r['label'] . '»' );
		olzp_event( $p['id'], 'atendido', 'Lo atendiste con una respuesta rápida' );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

/* ───────────── Propuesta en un clic ───────────── */

add_action( 'init', 'olzp_proposal_rewrite' );
if ( ! function_exists( 'olzp_proposal_rewrite' ) ) {
	function olzp_proposal_rewrite() {
		add_rewrite_rule( '^propuesta/([a-z0-9\-]+)/?$', 'index.php?olzp_propuesta=$matches[1]', 'top' );
	}
}

add_filter( 'query_vars', 'olzp_proposal_query_vars' );
if ( ! function_exists( 'olzp_proposal_query_vars' ) ) {
	function olzp_proposal_query_vars( $vars ) {
		$vars[] = 'olzp_propuesta';
		return $vars;
	}
}

if ( ! function_exists( 'olzp_proposal' ) ) {
	function olzp_proposal( $p ) {
		$d = json_decode( (string) ( isset( $p['proposal'] ) ? $p['proposal'] : '' ), true );
		return is_array( $d ) && ! empty( $d['package'] ) ? $d : null;
	}
}

if ( ! function_exists( 'olzp_proposal_url' ) ) {
	function olzp_proposal_url( $p ) {
		$slug = olzp_audit_slug( $p );
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/propuesta/' . $slug . '/' );
		}
		return add_query_arg( 'olzp_propuesta', $slug, home_url( '/' ) );
	}
}

if ( ! function_exists( 'olzp_proposal_wa_text' ) ) {
	function olzp_proposal_wa_text( $p, $url ) {
		return 'Hola, ' . $p['name'] . '. Como hablamos, aquí está la propuesta: qué incluye, el precio y cómo trabajamos. ' . $url . ' Si está de acuerdo, la puede aceptar desde ahí mismo.';
	}
}

if ( ! function_exists( 'olzp_proposal_create' ) ) {
	/**
	 * Crea (o reemplaza) la propuesta del negocio y lo pasa a «Propuesta» en Ventas.
	 * Devuelve [url, wa, email] o un texto de error.
	 */
	function olzp_proposal_create( $id, $package, $price = '', $note = '' ) {
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$pk = olzp_packages();
		if ( ! isset( $pk[ (int) $package ] ) ) {
			return 'Elige un paquete (se configuran en Ajustes → Contacto).';
		}
		$pkg   = $pk[ (int) $package ];
		$value = '' !== trim( (string) $price ) ? olzp_parse_money( $price ) : $pkg['price'];
		if ( $value <= 0 ) {
			return 'Escribe el precio.';
		}
		$note = trim( wp_strip_all_tags( (string) $note ) );
		$data = array(
			'package'  => $pkg['name'],
			'price'    => $value,
			'items'    => $pkg['items'],
			'note'     => function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 600 ) : substr( $note, 0, 600 ),
			'created'  => olzp_now(),
			'accepted' => '',
		);
		olzp_audit_slug( $p );
		olzp_update_prospect( $p['id'], array( 'proposal' => wp_json_encode( $data ), 'proposal_views' => 0 ) );
		if ( function_exists( 'olzp_sales_move' ) ) {
			olzp_sales_move( $p['id'], 'negociando' === $p['status'] ? '' : 'propuesta', $value );
		}
		olzp_event( $p['id'], 'propuesta', 'Propuesta «' . $pkg['name'] . '» por ' . olzp_money( $value ) );
		olzp_event( $p['id'], 'atendido', 'Le preparaste la propuesta' );
		delete_transient( 'olzp_today_count' );
		$p   = olzp_get_prospect( $p['id'] );
		$url = olzp_proposal_url( $p );
		return array(
			'url'   => $url,
			'wa'    => $p['phone'] ? olzp_wa_link( $p['phone'], olzp_proposal_wa_text( $p, $url ), $p['country'] ) : '',
			'email' => is_email( $p['email'] ) ? $p['email'] : '',
		);
	}
}

if ( ! function_exists( 'olzp_proposal_send_mail' ) ) {
	function olzp_proposal_send_mail( $id ) {
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p || ! olzp_proposal( $p ) ) {
			return 'Primero crea la propuesta.';
		}
		$vars = function_exists( 'olzp_message_vars' ) ? olzp_message_vars( $p ) : array( 'nombre' => $p['name'], 'firma' => '' );
		$body = olzp_render_template( "Hola, equipo de {nombre}:\n\nComo hablamos, aquí está la propuesta: qué incluye, el precio y cómo trabajamos.\n\n" . olzp_proposal_url( $p ) . "\n\nSi está de acuerdo, la puede aceptar desde la misma página y empezamos. Cualquier duda, me responde por aquí o por WhatsApp.\n\nSaludos,\n{firma}", $vars );
		$ok   = olzp_send_direct( $p, 'Propuesta para ' . $p['name'], trim( $body ), 'Ver la propuesta' );
		if ( true === $ok ) {
			olzp_event( $p['id'], 'propuesta', 'Le enviaste la propuesta por correo' );
		}
		return $ok;
	}
}

if ( ! function_exists( 'olzp_proposal_view' ) ) {
	/** Cuenta una visita real a la propuesta (desde JS) y te avisa. */
	function olzp_proposal_view( $slug, $key ) {
		global $wpdb;
		$slug = sanitize_title( (string) $slug );
		if ( ! hash_equals( olzp_hash( 'pview' . $slug ), (string) $key ) ) {
			return false;
		}
		if ( function_exists( 'olzp_is_owner_visit' ) ? olzp_is_owner_visit() : ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) ) {
			return false; // Eres tú: no cuenta.
		}
		$t = olzp_table( 'prospects' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE audit_slug = %s", $slug ), ARRAY_A );
		if ( ! $p || ! olzp_proposal( $p ) ) {
			return false;
		}
		$last = $p['proposal_viewed_at'] ? strtotime( $p['proposal_viewed_at'] ) : 0;
		if ( $last && strtotime( olzp_now() ) - $last < 10 * MINUTE_IN_SECONDS ) {
			return true;
		}
		$views = (int) $p['proposal_views'] + 1;
		$wpdb->update( $t, array( 'proposal_views' => $views, 'proposal_viewed_at' => olzp_now() ), array( 'id' => $p['id'] ) );
		olzp_event( $p['id'], 'propuesta_vista', 1 === $views ? 'Abrió tu propuesta' : 'Volvió a ver tu propuesta (' . $views . '.ª vez)' );
		if ( $views <= 2 ) {
			$title = ( 1 === $views ? '👀 Abrió tu propuesta: ' : '🔥 Volvió a ver tu propuesta: ' ) . $p['name'];
			$text  = 1 === $views ? 'Buen momento para escribirle.' : 'La vio 2 veces: llámalo ahora.';
			olzp_phone_alert( $p['id'], $title, $text, 'seguimiento' );
			olzp_notify( 'view', $title, array( $text, $p['phone'] ? 'Teléfono: ' . $p['phone'] : '' ), olzp_proposal_url( $p ) );
		}
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

if ( ! function_exists( 'olzp_proposal_accept' ) ) {
	/** El cliente tocó «Acepto». Devuelve true o un texto de error para el visitante. */
	function olzp_proposal_accept( $slug, $key ) {
		global $wpdb;
		$slug = sanitize_title( (string) $slug );
		if ( ! hash_equals( olzp_hash( 'paccept' . $slug ), (string) $key ) ) {
			return 'El enlace no es válido. Recargue la página.';
		}
		$t = olzp_table( 'prospects' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE audit_slug = %s", $slug ), ARRAY_A );
		$d = $p ? olzp_proposal( $p ) : null;
		if ( ! $d ) {
			return 'No encontramos esta propuesta.';
		}
		if ( ! empty( $d['accepted'] ) ) {
			return true;
		}
		$d['accepted'] = olzp_now();
		$wpdb->update( $t, array( 'proposal' => wp_json_encode( $d ) ), array( 'id' => $p['id'] ) );
		if ( 'cliente' !== $p['status'] && function_exists( 'olzp_sales_move' ) ) {
			olzp_sales_move( $p['id'], 'negociando' );
		}
		olzp_event( $p['id'], 'acepto', 'Aceptó la propuesta «' . $d['package'] . '» por ' . olzp_money( $d['price'] ) );
		olzp_log( '🎉 ' . $p['name'] . ' aceptó tu propuesta.' );
		$title = '🎉 Aceptó tu propuesta: ' . $p['name'];
		olzp_phone_alert( $p['id'], $title, $d['package'] . ' · ' . olzp_money( $d['price'] ) . '. Escríbele para empezar.', 'respondio' );
		olzp_notify( 'test', $title, array( $d['package'] . ' · ' . olzp_money( $d['price'] ), $p['phone'] ? 'Teléfono: ' . $p['phone'] : '', $p['email'] ? 'Correo: ' . $p['email'] : '' ), olzp_proposal_url( $p ) );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

add_action( 'init', 'olzp_proposal_endpoints', 2 );
if ( ! function_exists( 'olzp_proposal_endpoints' ) ) {
	function olzp_proposal_endpoints() {
		if ( isset( $_GET['olzp_prop_view'], $_GET['k'] ) ) {
			olzp_proposal_view( wp_unslash( $_GET['olzp_prop_view'] ), wp_unslash( $_GET['k'] ) );
			nocache_headers();
			status_header( 204 );
			exit;
		}
		if ( isset( $_GET['olzp_prop_accept'], $_GET['k'] ) && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$r = olzp_proposal_accept( wp_unslash( $_GET['olzp_prop_accept'] ), wp_unslash( $_GET['k'] ) );
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( true === $r ? array( 'ok' => true ) : array( 'ok' => false, 'error' => (string) $r ) );
			exit;
		}
	}
}

add_action( 'template_redirect', 'olzp_proposal_template', 1 );
if ( ! function_exists( 'olzp_proposal_template' ) ) {
	function olzp_proposal_template() {
		$slug = get_query_var( 'olzp_propuesta' );
		if ( ! $slug && isset( $_GET['olzp_propuesta'] ) ) {
			$slug = wp_unslash( $_GET['olzp_propuesta'] );
		}
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return;
		}
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', $slug ), ARRAY_A );
		if ( ! $p || 'baja' === $p['status'] || ! olzp_proposal( $p ) ) {
			status_header( 404 );
			nocache_headers();
			wp_die( 'Esta propuesta no está disponible.', 'Propuesta', array( 'response' => 404 ) );
		}
		status_header( 200 );
		nocache_headers();
		if ( function_exists( 'olzp_owner_cookie' ) ) {
			olzp_owner_cookie();
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo olzp_render_proposal_page( $p ); // phpcs:ignore
		exit;
	}
}

if ( ! function_exists( 'olzp_render_proposal_page' ) ) {
	function olzp_render_proposal_page( $p ) {
		$s     = function_exists( 'olzp_settings_for' ) ? olzp_settings_for( $p ) : olzp_get_settings();
		$d     = olzp_proposal( $p );
		$slug  = olzp_audit_slug( $p );
		$e     = function ( $t ) {
			return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$cat    = olzp_issue_catalog();
		$found  = array();
		foreach ( olzp_decode_issues( $p['issues'] ) as $i ) {
			if ( isset( $cat[ $i['code'] ] ) && count( $found ) < 3 ) {
				$found[] = array( $cat[ $i['code'] ][3], $cat[ $i['code'] ][4] );
			}
		}
		$beacon = add_query_arg( array( 'olzp_prop_view' => $slug, 'k' => olzp_hash( 'pview' . $slug ) ), home_url( '/' ) );
		$accept = add_query_arg( array( 'olzp_prop_accept' => $slug, 'k' => olzp_hash( 'paccept' . $slug ) ), home_url( '/' ) );
		$wa_num = preg_replace( '/\D/', '', (string) $s['cta_whatsapp'] );
		$ask    = $wa_num ? 'https://wa.me/' . $wa_num . '?text=' . rawurlencode( 'Hola, tengo una pregunta sobre la propuesta para ' . $p['name'] . '.' ) : '';
		$yes    = $wa_num ? 'https://wa.me/' . $wa_num . '?text=' . rawurlencode( 'Hola, acepto la propuesta «' . $d['package'] . '» para ' . $p['name'] . '. ¿Cómo empezamos?' ) : '';
		$mail   = is_email( $s['reply_to'] ) ? $s['reply_to'] : ( is_email( $s['from_email'] ) ? $s['from_email'] : '' );
		$by     = trim( (string) $s['sig_name'] ) ? trim( (string) $s['sig_name'] ) : olzp_brand( 'name' );
		$brand  = trim( (string) $s['brand_name'] ) ? trim( (string) $s['brand_name'] ) : olzp_brand( 'name' );
		$date   = date_i18n( 'j \d\e F \d\e Y', strtotime( $d['created'] ) );
		$until  = date_i18n( 'j \d\e F', strtotime( $d['created'] ) + 15 * DAY_IN_SECONDS );
		$pal    = function_exists( 'olzp_sector_palette' ) ? olzp_sector_palette( $p ) : array( 'niche' => '' );
		// Los trabajos de páginas web solo tienen sentido en OLZ Media.
		$works  = olzp_is_web_brand() ? olzp_portfolio_items( isset( $pal['niche'] ) ? $pal['niche'] : '', 3 ) : array();
		$done   = ! empty( $d['accepted'] );
		$audit  = ! empty( $p['audit_at'] ) ? olzp_audit_url( $p ) : '';
		ob_start();
		?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Propuesta · <?php echo $e( $p['name'] ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@500;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#0A0B0F;--card:#11131A;--line:rgba(255,255,255,.08);--ink:#E8ECEF;--muted:rgba(232,236,239,.6);--muted2:rgba(232,236,239,.32);--yellow:#F6C200;--cyan:#00D4D4;--mono:'JetBrains Mono',Consolas,monospace;--sans:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 var(--sans);-webkit-font-smoothing:antialiased}
.strip{height:4px;background:linear-gradient(90deg,#F6C200 0%,#F07820 30%,#E84040 55%,#2B59C3 78%,#00D4D4 100%)}
.wrap{max-width:720px;margin:0 auto;padding:22px 16px 48px}
.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:28px}
.logo{display:inline-flex;align-items:center;gap:9px;font-family:var(--mono);font-weight:800;font-size:17px;color:#fff;text-decoration:none}
.dots{display:inline-flex;gap:1px}.dots i{width:7px;height:7px;border-radius:2px;display:block}
.dots i:nth-child(1){background:#F6C200}.dots i:nth-child(2){background:#F07820}.dots i:nth-child(3){background:#E84040}.dots i:nth-child(4){background:#2B59C3}.dots i:nth-child(5){background:#00D4D4}
.badge{font-family:var(--mono);font-size:11px;color:var(--muted);border:1px solid var(--line);border-radius:99px;padding:4px 10px;white-space:nowrap}
.eyebrow{font-family:var(--mono);font-size:12px;color:var(--cyan)}.eyebrow::before{content:'// ';color:var(--muted2)}
h1{font-family:var(--mono);font-size:30px;line-height:1.15;letter-spacing:-.02em;margin:8px 0 6px}.sub{color:var(--muted);margin:0}
h2{font-family:var(--mono);font-size:17px;margin:0 0 14px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:22px;margin-top:16px}
.pkg{border-color:rgba(246,194,0,.45)}
.pkg-h{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;padding-bottom:16px;border-bottom:1px solid var(--line)}
.pkg-h small{display:block;font-family:var(--mono);font-size:11px;color:var(--cyan);text-transform:uppercase;letter-spacing:.06em}
.pkg-h b{display:block;font-family:var(--mono);font-size:22px}
.price{font-family:var(--mono);font-size:32px;font-weight:800;color:var(--yellow);line-height:1}
.inc{list-style:none;margin:16px 0 0;padding:0}.inc li{position:relative;padding:7px 0 7px 30px;border-top:1px solid var(--line)}.inc li:first-child{border-top:0}
.inc li::before{content:'✓';position:absolute;left:0;top:7px;width:20px;height:20px;border-radius:6px;background:rgba(63,212,143,.15);color:#3FD48F;font-size:12px;font-weight:800;display:flex;align-items:center;justify-content:center}
.note{margin:16px 0 0;padding:12px 14px;border-radius:10px;background:#0A0B0F;color:var(--muted);font-size:14px;white-space:pre-line}
.found{list-style:none;margin:0;padding:0}.found li{padding:10px 0;border-top:1px solid var(--line)}.found li:first-child{border-top:0}.found b{display:block}.found span{color:var(--muted);font-size:14px}
.steps{list-style:none;counter-reset:st;margin:0;padding:0}.steps li{counter-increment:st;position:relative;padding:0 0 14px 44px}.steps li::before{content:counter(st);position:absolute;left:0;top:0;width:30px;height:30px;border-radius:8px;border:1px solid var(--yellow);color:var(--yellow);font-family:var(--mono);font-weight:800;display:flex;align-items:center;justify-content:center}
.steps b{display:block}.steps span{color:var(--muted);font-size:14px}
.works{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.work{display:block;text-decoration:none;color:var(--ink);background:#0A0B0F;border:1px solid var(--line);border-radius:10px;overflow:hidden}
.work img,.work .noimg{display:block;width:100%;height:110px;object-fit:cover;object-position:top;background:#1A1D26}.work .noimg{display:flex;align-items:center;justify-content:center;font:normal 700 12px var(--mono);color:var(--muted);padding:8px;text-align:center}.work b{display:block;padding:8px 10px 0;font-size:14px}.work span{display:block;padding:0 10px 10px;font-family:var(--mono);font-size:11px;color:var(--cyan)}
.cta{text-align:center}.cta p{color:var(--muted);margin:0 0 16px}
.yes{display:block;width:100%;border:0;cursor:pointer;padding:18px;border-radius:10px;background:var(--yellow);color:#0A0B0F;font:800 17px var(--mono)}
.alt{display:flex;gap:10px;margin-top:10px}.alt a{flex:1;display:block;padding:13px;border-radius:10px;border:1px solid rgba(255,255,255,.14);color:var(--ink);text-decoration:none;font:700 14px var(--mono)}
.alt a.wa{border-color:rgba(37,211,102,.55);color:#25D366}
.thanks{display:none;padding:16px;border-radius:10px;background:rgba(63,212,143,.12);color:#3FD48F;font-weight:600}
.is-done .yes{display:none}.is-done .thanks{display:block}
.msg{color:#FF8A8A;font-size:14px;margin:10px 0 0;min-height:1em}
.foot{text-align:center;color:var(--muted2);font-size:13px;margin-top:26px}.foot a{color:var(--muted)}
@media(max-width:560px){h1{font-size:24px}.works{grid-template-columns:1fr 1fr}.price{font-size:28px}.alt{flex-direction:column}}
</style>
<?php echo function_exists( 'olzp_brand_page_css' ) ? olzp_brand_page_css( $s ) : ''; ?>
</head>
<body>
<div class="strip"></div>
<div class="wrap">
	<div class="top">
		<span class="logo"><span class="dots"><i></i><i></i><i></i><i></i><i></i></span><?php echo $e( $brand ); ?></span>
		<span class="badge">Válida hasta el <?php echo $e( $until ); ?></span>
	</div>
	<div class="eyebrow">propuesta para</div>
	<h1><?php echo $e( $p['name'] ); ?></h1>
	<p class="sub">Preparada por <?php echo $e( $by ); ?> · <?php echo $e( $date ); ?></p>

	<section class="card pkg">
		<div class="pkg-h">
			<div><small>Lo que le proponemos</small><b><?php echo $e( $d['package'] ); ?></b></div>
			<div class="price"><?php echo $e( olzp_money( $d['price'] ) ); ?></div>
		</div>
		<?php if ( $d['items'] ) : ?>
		<ul class="inc">
			<?php foreach ( $d['items'] as $it ) : ?><li><?php echo $e( $it ); ?></li><?php endforeach; ?>
		</ul>
		<?php endif; ?>
		<?php if ( '' !== $d['note'] ) : ?><div class="note"><?php echo $e( $d['note'] ); ?></div><?php endif; ?>
	</section>

	<?php if ( $found ) : ?>
	<section class="card">
		<h2>Lo que resolvemos</h2>
		<ul class="found">
			<?php foreach ( $found as $f ) : ?><li><b><?php echo $e( $f[0] ); ?></b><span><?php echo $e( $f[1] ); ?></span></li><?php endforeach; ?>
		</ul>
		<?php if ( $audit ) : ?><p class="sub" style="margin-top:12px;font-size:14px"><a href="<?php echo $e( $audit ); ?>" style="color:var(--cyan)">Ver el diagnóstico completo</a></p><?php endif; ?>
	</section>
	<?php endif; ?>

	<section class="card">
		<h2>Cómo trabajamos</h2>
		<ol class="steps">
			<?php foreach ( olzp_brand_steps( $p ) as $st ) : ?>
			<li><b><?php echo $e( $st[0] ); ?></b><span><?php echo $e( $st[1] ); ?></span></li>
			<?php endforeach; ?>
		</ol>
	</section>

	<?php if ( $works ) : ?>
	<section class="card">
		<h2>Trabajos recientes</h2>
		<div class="works">
			<?php foreach ( $works as $w ) : ?>
				<a class="work" href="<?php echo $e( $w['url'] ); ?>" target="_blank" rel="noopener"><?php if ( $w['img'] ) : ?><img src="<?php echo $e( $w['img'] ); ?>" alt="" loading="lazy"><?php else : ?><i class="noimg"><?php echo $e( $w['name'] ); ?></i><?php endif; ?><b><?php echo $e( $w['name'] ); ?></b><span><?php echo $e( olzp_normalize_domain( $w['url'] ) ); ?></span></a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="card cta<?php echo $done ? ' is-done' : ''; ?>" id="ok" data-accept="<?php echo $e( $accept ); ?>" data-wa="<?php echo $e( $yes ); ?>">
		<h2>¿Empezamos?</h2>
		<p>Toque el botón y le escribimos hoy mismo para coordinar el inicio. No se cobra nada hasta que hablemos.</p>
		<button type="button" class="yes">Acepto, empecemos</button>
		<div class="thanks">¡Gracias! Le escribimos hoy mismo para empezar.</div>
		<p class="msg" role="status"></p>
		<div class="alt">
			<?php if ( $ask ) : ?><a class="wa" href="<?php echo $e( $ask ); ?>" target="_blank" rel="noopener">Tengo una pregunta</a><?php endif; ?>
			<?php if ( $mail ) : ?><a href="mailto:<?php echo $e( $mail ); ?>?subject=<?php echo rawurlencode( 'Propuesta para ' . $p['name'] ); ?>">Escribir por correo</a><?php endif; ?>
			<?php if ( olzp_setting( 'book_enabled' ) && function_exists( 'olzp_book_url' ) ) : ?><a href="<?php echo $e( olzp_book_url( $p ) ); ?>">📅 Agendar llamada</a><?php endif; ?>
		</div>
	</section>
	<p class="foot"><?php echo $e( $s['legal_footer'] ); ?></p>
</div>
<script>
(function(){
	var b='<?php echo esc_js( $beacon ); ?>';
	try{ if(navigator.sendBeacon){navigator.sendBeacon(b);}else{fetch(b,{method:'POST',keepalive:true});} }catch(e){}
	var box=document.getElementById('ok'); if(!box){return;}
	var btn=box.querySelector('.yes'), msg=box.querySelector('.msg');
	btn.addEventListener('click',function(){
		btn.disabled=true; btn.textContent='Enviando…'; msg.textContent='';
		fetch(box.getAttribute('data-accept'),{method:'POST',credentials:'omit'}).then(function(r){return r.json();}).then(function(j){
			if(j&&j.ok){ box.classList.add('is-done'); var wa=box.getAttribute('data-wa'); if(wa){ window.open(wa,'_blank'); } }
			else{ btn.disabled=false; btn.textContent='Acepto, empecemos'; msg.textContent=(j&&j.error)||'No se pudo enviar. Intente de nuevo.'; }
		}).catch(function(){ btn.disabled=false; btn.textContent='Acepto, empecemos'; msg.textContent='Sin conexión. Intente de nuevo.'; });
	});
})();
</script>
</body>
</html>
		<?php
		return ob_get_clean();
	}
}

/* ───────────── Endpoints para «Hoy» (WordPress y app) ───────────── */

if ( ! function_exists( 'olzp_contact_do' ) ) {
	/**
	 * Acciones de contacto compartidas por la página «Hoy» y la app.
	 * $op: reply | proposal | proposal_mail. Devuelve array con datos o texto de error.
	 */
	function olzp_contact_do( $op, $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( 'reply' === $op ) {
			$r = olzp_today_reply( $id, isset( $args['reply'] ) ? (string) $args['reply'] : '' );
			return true === $r ? array( 'sent' => true ) : $r;
		}
		if ( 'proposal' === $op ) {
			return olzp_proposal_create( $id, isset( $args['package'] ) ? (int) $args['package'] : -1, isset( $args['price'] ) ? (string) $args['price'] : '', isset( $args['note'] ) ? (string) $args['note'] : '' );
		}
		if ( 'wa_log' === $op ) {
			$r = olzp_wa_log( $id, isset( $args['why'] ) ? (string) $args['why'] : '' );
			return true === $r ? array( 'ok' => true ) : $r;
		}
		if ( 'wa_undo' === $op ) {
			$r = olzp_wa_undo( $id );
			return true === $r ? array( 'ok' => true ) : $r;
		}
		if ( 'proposal_mail' === $op ) {
			$r = olzp_proposal_send_mail( $id );
			return true === $r ? array( 'sent' => true ) : $r;
		}
		return 'Acción inválida.';
	}
}

add_action(
	'wp_ajax_olzp_contact',
	function () {
		check_ajax_referer( 'olzp_today', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Sin permiso.' );
		}
		$r = olzp_contact_do( isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '', wp_unslash( $_POST ) );
		if ( is_array( $r ) ) {
			$r['left'] = olzp_today_count( true );
			wp_send_json_success( $r );
		}
		wp_send_json_error( $r );
	}
);

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/mobile/contact',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => function ( $request ) {
					$b = (array) $request->get_json_params();
					$r = olzp_contact_do( isset( $b['op'] ) ? (string) $b['op'] : '', $b );
					if ( is_array( $r ) ) {
						$r['left'] = olzp_today_count( true );
						return rest_ensure_response( $r );
					}
					return new WP_Error( 'olzp_contact', $r, array( 'status' => 400 ) );
				},
			)
		);
	}
);
