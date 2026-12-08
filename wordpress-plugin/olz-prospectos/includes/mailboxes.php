<?php
/**
 * Varios buzones de envío que se turnan (como Instantly o Smartlead) y correos adivinados (info@, contacto@…).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ───────────── Buzones que se turnan ───────────── */

if ( ! function_exists( 'olzp_mailboxes' ) ) {
	/**
	 * Buzones extra de Ajustes → Envío, uno por línea:
	 * correo | contraseña | límite por día | servidor | puerto
	 * Sin contraseña se envía por el SMTP principal (Brevo, SES…) solo cambiando el remitente.
	 */
	function olzp_mailboxes() {
		$out  = array();
		$seen = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) olzp_setting( 'mailboxes' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$email = strtolower( $parts[0] );
			if ( ! is_email( $email ) || isset( $seen[ $email ] ) ) {
				continue;
			}
			$seen[ $email ] = 1;
			$port           = isset( $parts[4] ) ? (int) $parts[4] : 0;
			$out[]          = array(
				'email' => $email,
				'pass'  => isset( $parts[1] ) ? $parts[1] : '',
				'limit' => isset( $parts[2] ) && (int) $parts[2] > 0 ? min( 200, (int) $parts[2] ) : 40,
				'host'  => isset( $parts[3] ) ? $parts[3] : '',
				'port'  => $port,
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_mailboxes_masked' ) ) {
	/** Para mostrar en Ajustes: las contraseñas salen como ******** (no se ven en pantalla). */
	function olzp_mailboxes_masked( $raw ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( isset( $parts[1] ) && '' !== $parts[1] ) {
				$parts[1] = '********';
			}
			$out[] = implode( ' | ', $parts );
		}
		return trim( implode( "\n", $out ) );
	}
}

if ( ! function_exists( 'olzp_mailboxes_unmask' ) ) {
	/** Al guardar: donde dice ******** se conserva la contraseña que ya estaba guardada para ese correo. */
	function olzp_mailboxes_unmask( $raw, $old ) {
		$prev = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $old ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( isset( $parts[1] ) ) {
				$prev[ strtolower( $parts[0] ) ] = $parts[1];
			}
		}
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( isset( $parts[1] ) && '********' === $parts[1] ) {
				$parts[1] = isset( $prev[ strtolower( $parts[0] ) ] ) ? $prev[ strtolower( $parts[0] ) ] : '';
			}
			$out[] = implode( ' | ', $parts );
		}
		return trim( implode( "\n", $out ) );
	}
}

if ( ! function_exists( 'olzp_mailbox_counts' ) ) {
	/** Correos enviados hoy por cada buzón («main» = el principal). */
	function olzp_mailbox_counts( $add = '' ) {
		$today = current_time( 'Y-m-d' );
		$c     = get_option( 'olzp_mbox_sent', array() );
		if ( ! is_array( $c ) || ! isset( $c['date'] ) || $c['date'] !== $today ) {
			$c = array( 'date' => $today, 'n' => array() );
		}
		if ( '' !== $add ) {
			$c['n'][ $add ] = ( isset( $c['n'][ $add ] ) ? (int) $c['n'][ $add ] : 0 ) + 1;
			update_option( 'olzp_mbox_sent', $c, false );
			// Historial de 8 días por buzón (para el freno de rebotes).
			$h = get_option( 'olzp_mbox_hist', array() );
			$h = is_array( $h ) ? $h : array();
			$h[ $today ][ $add ] = ( isset( $h[ $today ][ $add ] ) ? (int) $h[ $today ][ $add ] : 0 ) + 1;
			krsort( $h );
			update_option( 'olzp_mbox_hist', array_slice( $h, 0, 8, true ), false );
		}
		return $c['n'];
	}
}

if ( ! function_exists( 'olzp_mailbox_cap' ) ) {
	/** Límite de hoy de un buzón extra: calienta solo, 20 el primer día y +10 cada día hasta su límite. */
	function olzp_mailbox_cap( $mb ) {
		$today = current_time( 'Y-m-d' );
		$start = get_option( 'olzp_mbox_start', array() );
		$start = is_array( $start ) ? $start : array();
		if ( empty( $start[ $mb['email'] ] ) ) {
			$start[ $mb['email'] ] = $today;
			update_option( 'olzp_mbox_start', $start, false );
		}
		$days = max( 0, (int) floor( ( strtotime( $today ) - strtotime( $start[ $mb['email'] ] ) ) / DAY_IN_SECONDS ) );
		return min( (int) $mb['limit'], 20 + 10 * $days );
	}
}

if ( ! function_exists( 'olzp_mailbox_status' ) ) {
	/** Para mostrar: cada buzón con lo enviado hoy y su límite de hoy. */
	function olzp_mailbox_status() {
		$n    = olzp_mailbox_counts();
		$out  = array();
		$main = olzp_setting( 'from_email' );
		$row  = function ( $key, $email, $cap ) use ( $n ) {
			$pz = olzp_mbox_paused( $key );
			return array(
				'key'     => $key,
				'email'   => $email,
				'sent'    => isset( $n[ $key ] ) ? (int) $n[ $key ] : 0,
				'cap'     => $cap,
				'paused'  => (bool) $pz,
				'reason'  => $pz ? (string) $pz['reason'] : '',
				'bounces' => olzp_mbox_bounce_rate( $key ),
			);
		};
		$out[] = $row( 'main', is_email( $main ) ? $main : 'Principal', function_exists( 'olzp_daily_limit_main' ) ? olzp_daily_limit_main() : 0 );
		foreach ( olzp_mailboxes() as $mb ) {
			$out[] = $row( $mb['email'], $mb['email'], olzp_mailbox_cap( $mb ) );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_mailbox_extra_capacity' ) ) {
	/** Cuántos correos más se pueden enviar hoy gracias a los buzones extra. */
	function olzp_mailbox_extra_capacity() {
		$sum = 0;
		foreach ( olzp_mailboxes() as $mb ) {
			if ( ! olzp_mbox_paused( $mb['email'] ) ) {
				$sum += olzp_mailbox_cap( $mb );
			}
		}
		return $sum;
	}
}

if ( ! function_exists( 'olzp_mailbox_pick' ) ) {
	/**
	 * Buzón para este correo. Los seguimientos salen del mismo buzón que el primero (misma conversación).
	 * Devuelve null para usar el principal.
	 */
	function olzp_mailbox_pick( $item ) {
		global $wpdb;
		$boxes = olzp_mailboxes();
		if ( ! $boxes ) {
			return null;
		}
		$by = array();
		foreach ( $boxes as $mb ) {
			$by[ $mb['email'] ] = $mb;
		}
		$main_ok = ! olzp_mbox_paused( 'main' );
		if ( (int) $item['step'] > 1 ) {
			$prev = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT sender FROM ' . olzp_table( 'queue' ) . " WHERE prospect_id = %d AND status = 'enviado' ORDER BY id ASC LIMIT 1", $item['prospect_id'] ) );
			if ( '' === $prev && $main_ok ) {
				return null;
			}
			if ( isset( $by[ $prev ] ) && ! olzp_mbox_paused( $prev ) ) {
				return $by[ $prev ];
			}
		}
		$n     = olzp_mailbox_counts();
		$best  = null;
		$ratio = 2.0;
		$cap   = function_exists( 'olzp_daily_limit_main' ) ? olzp_daily_limit_main() : 40;
		$sent  = isset( $n['main'] ) ? (int) $n['main'] : 0;
		if ( $main_ok && $cap > 0 && $sent < $cap ) {
			$ratio = $sent / $cap;
		}
		foreach ( $boxes as $mb ) {
			if ( olzp_mbox_paused( $mb['email'] ) ) {
				continue;
			}
			$c = olzp_mailbox_cap( $mb );
			$s = isset( $n[ $mb['email'] ] ) ? (int) $n[ $mb['email'] ] : 0;
			if ( $c > 0 && $s < $c && $s / $c < $ratio ) {
				$ratio = $s / $c;
				$best  = $mb;
			}
		}
		return $best;
	}
}

/* ───────────── Freno automático por buzón ───────────── */

if ( ! function_exists( 'olzp_mbox_paused' ) ) {
	/** ¿Está en pausa este buzón («main» = el principal)? Devuelve [at, reason] o null. */
	function olzp_mbox_paused( $key ) {
		$p = get_option( 'olzp_mbox_paused', array() );
		return is_array( $p ) && isset( $p[ $key ] ) ? $p[ $key ] : null;
	}
}

if ( ! function_exists( 'olzp_mbox_pause' ) ) {
	function olzp_mbox_pause( $key, $reason ) {
		if ( olzp_mbox_paused( $key ) ) {
			return false;
		}
		$p         = get_option( 'olzp_mbox_paused', array() );
		$p         = is_array( $p ) ? $p : array();
		$p[ $key ] = array( 'at' => olzp_now(), 'reason' => (string) $reason );
		update_option( 'olzp_mbox_paused', $p, false );
		$name = 'main' === $key ? ( is_email( olzp_setting( 'from_email' ) ) ? olzp_setting( 'from_email' ) : 'el buzón principal' ) : $key;
		olzp_log( '⛔ Se pausó ' . $name . ': ' . $reason . ' Los demás buzones siguen enviando.', 'error' );
		if ( function_exists( 'olzp_phone_notice' ) ) {
			olzp_phone_notice( '⛔ Buzón en pausa: ' . $name, $reason . ' Revísalo y reanúdalo en Envíos.', 'mail' );
		}
		olzp_notify( 'test', '⛔ Buzón en pausa: ' . $name, array( $reason, 'Los demás buzones siguen enviando. Cuando lo revises, reanúdalo en Ajustes → Envío o en la app (Envíos).' ) );
		return true;
	}
}

if ( ! function_exists( 'olzp_mbox_resume' ) ) {
	function olzp_mbox_resume( $key ) {
		foreach ( array( 'olzp_mbox_paused', 'olzp_mbox_fails', 'olzp_mbox_bounces' ) as $opt ) {
			$p = get_option( $opt, array() );
			if ( is_array( $p ) && isset( $p[ $key ] ) ) {
				unset( $p[ $key ] );
				update_option( $opt, $p, false );
			}
		}
		olzp_log( 'Reanudaste el buzón ' . ( 'main' === $key ? 'principal' : $key ) . '.' );
		return true;
	}
}

if ( ! function_exists( 'olzp_mbox_sent7' ) ) {
	function olzp_mbox_sent7( $key ) {
		$h     = get_option( 'olzp_mbox_hist', array() );
		$limit = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - 6 * DAY_IN_SECONDS );
		$sum   = 0;
		foreach ( is_array( $h ) ? $h : array() as $day => $n ) {
			if ( $day >= $limit && isset( $n[ $key ] ) ) {
				$sum += (int) $n[ $key ];
			}
		}
		return $sum;
	}
}

if ( ! function_exists( 'olzp_mbox_bounces7' ) ) {
	function olzp_mbox_bounces7( $key ) {
		$b     = get_option( 'olzp_mbox_bounces', array() );
		$limit = strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS;
		return is_array( $b ) && isset( $b[ $key ] ) ? count( array_filter( (array) $b[ $key ], function ( $t ) use ( $limit ) { return (int) $t >= $limit; } ) ) : 0;
	}
}

if ( ! function_exists( 'olzp_mbox_bounce_rate' ) ) {
	/** % de rebotes del buzón en 7 días (sin contar los correos adivinados, que tienen su propio freno). */
	function olzp_mbox_bounce_rate( $key ) {
		$sent = olzp_mbox_sent7( $key );
		return $sent ? round( 100 * olzp_mbox_bounces7( $key ) / $sent, 1 ) : 0;
	}
}

if ( ! function_exists( 'olzp_mbox_bounce' ) ) {
	/** Rebotó un correo real: se le anota al buzón que lo envió y, si pasa del 3 % (con 20+ enviados), se pausa. */
	function olzp_mbox_bounce( $pid ) {
		global $wpdb;
		$sender = $wpdb->get_var( $wpdb->prepare( 'SELECT sender FROM ' . olzp_table( 'queue' ) . " WHERE prospect_id = %d AND status = 'enviado' ORDER BY id DESC LIMIT 1", (int) $pid ) );
		if ( null === $sender ) {
			return '';
		}
		$key = '' === (string) $sender ? 'main' : (string) $sender;
		$b   = get_option( 'olzp_mbox_bounces', array() );
		$b   = is_array( $b ) ? $b : array();
		$lim = strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS;
		$b[ $key ]   = array_values( array_filter( isset( $b[ $key ] ) ? (array) $b[ $key ] : array(), function ( $t ) use ( $lim ) { return (int) $t >= $lim; } ) );
		$b[ $key ][] = strtotime( olzp_now() );
		update_option( 'olzp_mbox_bounces', $b, false );
		$sent = olzp_mbox_sent7( $key );
		$bad  = count( $b[ $key ] );
		if ( $sent >= 20 && $bad / $sent > 0.03 ) {
			olzp_mbox_pause( $key, 'Rebotaron ' . $bad . ' de ' . $sent . ' correos en 7 días (' . number_format( 100 * $bad / $sent, 1, ',', '' ) . ' %; lo seguro es menos de 3 %).' );
		}
		return $key;
	}
}

if ( ! function_exists( 'olzp_mbox_result' ) ) {
	/** Resultado de un envío: 3 fallos seguidos (clave mala, servidor caído…) pausan el buzón. */
	function olzp_mbox_result( $key, $ok, $error = '' ) {
		$f = get_option( 'olzp_mbox_fails', array() );
		$f = is_array( $f ) ? $f : array();
		if ( $ok ) {
			if ( ! empty( $f[ $key ] ) ) {
				unset( $f[ $key ] );
				update_option( 'olzp_mbox_fails', $f, false );
			}
			return 0;
		}
		$f[ $key ] = ( isset( $f[ $key ] ) ? (int) $f[ $key ] : 0 ) + 1;
		update_option( 'olzp_mbox_fails', $f, false );
		if ( $f[ $key ] >= 3 ) {
			olzp_mbox_pause( $key, 'Falló el envío 3 veces seguidas' . ( '' !== $error ? ': ' . $error : '' ) . '. Revisa la contraseña y el servidor.' );
		}
		return $f[ $key ];
	}
}

if ( ! function_exists( 'olzp_mailbox_smtp' ) ) {
	/** Configura PHPMailer para el buzón elegido (si tiene contraseña, entra con su propia cuenta). */
	function olzp_mailbox_smtp( $phpmailer, $mb ) {
		if ( '' === (string) $mb['pass'] ) {
			return false;
		}
		$domain = substr( strrchr( $mb['email'], '@' ), 1 );
		// El servidor del hosting (mail_host) vale para buzones del mismo dominio que el remitente.
		$fdom   = strtolower( (string) substr( strrchr( (string) olzp_setting( 'from_email' ), '@' ), 1 ) );
		$mhost  = strtolower( $domain ) === $fdom ? trim( (string) olzp_setting( 'mail_host' ) ) : '';
		$host   = '' !== $mb['host'] ? $mb['host'] : ( '' !== $mhost ? $mhost : ( '' !== trim( (string) olzp_setting( 'smtp_host' ) ) && 'brevo' !== olzp_setting( 'smtp_preset' ) && 'ses' !== olzp_setting( 'smtp_preset' ) && 'hosting' !== olzp_setting( 'smtp_preset' ) ? trim( (string) olzp_setting( 'smtp_host' ) ) : 'mail.' . $domain ) );
		$port   = (int) $mb['port'] ? (int) $mb['port'] : ( '' === $mb['host'] && '' !== $mhost ? (int) olzp_setting( 'mail_port' ) : 587 );
		$phpmailer->isSMTP();
		$phpmailer->Host       = $host;
		$phpmailer->Port       = $port;
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = $mb['email'];
		$phpmailer->Password   = (string) $mb['pass'];
		$phpmailer->SMTPSecure = 465 === $port ? 'ssl' : 'tls';
		$phpmailer->Timeout    = 20;
		return true;
	}
}

if ( ! function_exists( 'olzp_mailbox_test' ) ) {
	/** Envía una prueba desde cada buzón a tu correo de respuestas. Devuelve [correo => true|error]. */
	function olzp_mailbox_test() {
		$s   = olzp_get_settings();
		$to  = is_email( $s['reply_to'] ) ? $s['reply_to'] : get_option( 'admin_email' );
		$out = array();
		foreach ( olzp_mailboxes() as $mb ) {
			$error = '';
			$fail  = function ( $e ) use ( &$error ) {
				$error = $e->get_error_message();
			};
			$GLOBALS['olzp_mbox'] = $mb;
			add_action( 'wp_mail_failed', $fail );
			add_action( 'phpmailer_init', 'olzp_smtp_apply' );
			$ok = wp_mail( $to, 'Prueba del buzón ' . $mb['email'], "Si te llegó este correo, el buzón {$mb['email']} ya puede enviar desde " . olzp_brand( 'product' ) . '.', array( 'From: ' . wp_specialchars_decode( $s['from_name'] ) . ' <' . $mb['email'] . '>', 'Reply-To: ' . $to ) );
			remove_action( 'phpmailer_init', 'olzp_smtp_apply' );
			remove_action( 'wp_mail_failed', $fail );
			unset( $GLOBALS['olzp_mbox'] );
			$out[ $mb['email'] ] = $ok ? true : ( $error ? $error : 'No se pudo enviar.' );
		}
		return $out;
	}
}

/* ───────────── Correos adivinados ───────────── */

if ( ! function_exists( 'olzp_guess_locals' ) ) {
	function olzp_guess_locals() {
		return array( 'info', 'contacto', 'ventas' );
	}
}

if ( ! function_exists( 'olzp_domain_has_mx' ) ) {
	/** ¿El dominio tiene servidor de correo (registro MX)? Guardado 7 días. */
	function olzp_domain_has_mx( $domain ) {
		$ck = 'olzp_hasmx_' . md5( $domain );
		$v  = get_transient( $ck );
		if ( false === $v ) {
			$v = function_exists( 'checkdnsrr' ) ? ( checkdnsrr( $domain, 'MX' ) ? 1 : 0 ) : 0;
			set_transient( $ck, $v, 7 * DAY_IN_SECONDS );
		}
		return (bool) $v;
	}
}

if ( ! function_exists( 'olzp_guess_domain_ok' ) ) {
	/** Dominios propios del negocio (no redes, constructores gratuitos ni directorios). */
	function olzp_guess_domain_ok( $domain ) {
		$domain = strtolower( trim( (string) $domain ) );
		if ( '' === $domain || false === strpos( $domain, '.' ) ) {
			return false;
		}
		$bad = '/(^|\.)(facebook|instagram|fb|tiktok|twitter|x|linktr|linkedin|youtube|google|goo|wa|whatsapp|wixsite|wix|blogspot|wordpress|weebly|jimdo|jimdosite|site123|webnode|godaddysites|business\.site|negocio\.site|square|ueniweb|mercadolibre|rappi|ubereats|tripadvisor|booking|paginasamarillas|cylex|doctoralia|yelp)\./';
		return ! preg_match( $bad, $domain . '.' ) && ! preg_match( '/\.(business|negocio)\.site$/', $domain );
	}
}

if ( ! function_exists( 'olzp_guess_paused' ) ) {
	/** Si rebotan más del 15 % de los adivinados en 7 días, se deja de adivinar para cuidar tu dominio. */
	function olzp_guess_paused() {
		global $wpdb;
		$ev    = olzp_table( 'events' );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS );
		$tries = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE type = 'correo_adivinado' AND created_at >= %s", $since ) );
		$bad   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE type = 'adivinado_rebote' AND created_at >= %s", $since ) );
		return $tries >= 20 && $bad / $tries > 0.15;
	}
}

if ( ! function_exists( 'olzp_guess_due' ) ) {
	/**
	 * Negocios con web propia a los que no se les encontró correo: prueba info@su-dominio
	 * (si rebota, contacto@ y luego ventas@). Devuelve cuántos se adivinaron.
	 */
	function olzp_guess_due( $limit = 10 ) {
		global $wpdb;
		if ( ! olzp_setting( 'guess_emails' ) || olzp_guess_paused() ) {
			return 0;
		}
		$t    = olzp_table( 'prospects' );
		$ev   = olzp_table( 'events' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $t p WHERE p.status = 'sin_contacto' AND p.email = '' AND p.domain <> ''
				AND ( p.enriched_at IS NOT NULL OR p.created_at < %s )
				AND NOT EXISTS ( SELECT 1 FROM $ev e WHERE e.prospect_id = p.id AND e.type IN ('correo_adivinado','whatsapp') )
				ORDER BY p.score DESC, p.reviews DESC LIMIT %d",
				gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 2 * DAY_IN_SECONDS ),
				(int) $limit * 3
			),
			ARRAY_A
		);
		$n = 0;
		foreach ( $rows as $p ) {
			if ( $n >= $limit ) {
				break;
			}
			$domain = strtolower( preg_replace( '/^www\./', '', (string) $p['domain'] ) );
			if ( ! olzp_guess_domain_ok( $domain ) || ! olzp_domain_has_mx( $domain ) ) {
				olzp_event( $p['id'], 'correo_adivinado', 'Sin correo propio en ' . $domain . ': no se adivina' );
				continue;
			}
			$email = olzp_guess_locals()[0] . '@' . $domain;
			if ( olzp_is_suppressed( $email ) || $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE email = %s AND id <> %d", $email, $p['id'] ) ) ) {
				olzp_event( $p['id'], 'correo_adivinado', 'Ese correo ya está en otro negocio' );
				continue;
			}
			olzp_update_prospect( $p['id'], array( 'email' => $email, 'status' => 'escaneado' ) );
			olzp_event( $p['id'], 'correo_adivinado', 'Correo probable: ' . $email . ' (si rebota, se prueba otro)' );
			$n++;
		}
		if ( $n ) {
			olzp_log( 'Correos adivinados: ' . $n . ' negocios con web propia ahora tienen correo probable (info@…).' );
		}
		return $n;
	}
}

if ( ! function_exists( 'olzp_guess_next' ) ) {
	/**
	 * Rebotó un correo adivinado: prueba el siguiente (contacto@, ventas@). Devuelve true si cambió de correo.
	 * Si ya no quedan, vuelve a «Sin correo» (para WhatsApp).
	 */
	function olzp_guess_next( $id ) {
		global $wpdb;
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p || '' === $p['email'] ) {
			return false;
		}
		$guessed = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = %d AND type = 'correo_adivinado' AND info LIKE %s", $p['id'], '%' . $wpdb->esc_like( $p['email'] ) . '%' ) );
		if ( ! $guessed ) {
			return false;
		}
		list( $local, $domain ) = explode( '@', $p['email'], 2 );
		$locals = olzp_guess_locals();
		$i      = array_search( $local, $locals, true );
		olzp_event( $p['id'], 'adivinado_rebote', 'Rebotó ' . $p['email'] );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . olzp_table( 'queue' ) . " SET status = 'cancelado' WHERE prospect_id = %d AND status IN ('pendiente','aprobado')", $p['id'] ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . olzp_table( 'queue' ) . " SET status = 'rebotado' WHERE prospect_id = %d AND status = 'enviado'", $p['id'] ) );
		if ( false !== $i && isset( $locals[ $i + 1 ] ) ) {
			$email = $locals[ $i + 1 ] . '@' . $domain;
			olzp_update_prospect( $p['id'], array( 'email' => $email, 'status' => 'escaneado' ) );
			olzp_event( $p['id'], 'correo_adivinado', 'Correo probable: ' . $email . ' (rebotó ' . $p['email'] . ')' );
			return true;
		}
		olzp_update_prospect( $p['id'], array( 'email' => '', 'status' => 'sin_contacto' ) );
		olzp_event( $p['id'], 'nota', 'Ningún correo de ' . $domain . ' existe: queda para WhatsApp' );
		return true;
	}
}
