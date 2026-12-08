<?php
/**
 * Agenda de llamadas: el cliente elige un horario libre (los que tú defines) y te llega a la app.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_book_url' ) ) {
	function olzp_book_url( $p ) {
		$slug = olzp_audit_slug( $p );
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/agendar/' . $slug . '/' );
		}
		return add_query_arg( 'olzp_agendar', $slug, home_url( '/' ) );
	}
}

if ( ! function_exists( 'olzp_book_ranges' ) ) {
	/** «9-12, 14-17» → [[540, 720], [840, 1020]] en minutos del día. */
	function olzp_book_ranges() {
		$out = array();
		foreach ( explode( ',', (string) olzp_setting( 'book_hours' ) ) as $r ) {
			if ( preg_match( '/(\d{1,2})(?::(\d{2}))?\s*-\s*(\d{1,2})(?::(\d{2}))?/', $r, $m ) ) {
				$a = (int) $m[1] * 60 + ( isset( $m[2] ) ? (int) $m[2] : 0 );
				$b = (int) $m[3] * 60 + ( isset( $m[4] ) ? (int) $m[4] : 0 );
				if ( $b > $a && $b <= 24 * 60 ) {
					$out[] = array( $a, $b );
				}
			}
		}
		return $out ? $out : array( array( 540, 720 ) );
	}
}

if ( ! function_exists( 'olzp_book_day_label' ) ) {
	function olzp_book_day_label( $ts, $with_hour = false ) {
		$days   = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
		$months = array( '', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		$l      = $days[ (int) gmdate( 'w', $ts ) ] . ' ' . (int) gmdate( 'j', $ts ) . ' de ' . $months[ (int) gmdate( 'n', $ts ) ];
		if ( $with_hour ) {
			$h  = (int) gmdate( 'G', $ts );
			$l .= ' a las ' . ( 0 === $h % 12 ? 12 : $h % 12 ) . ':' . gmdate( 'i', $ts ) . ( $h < 12 ? ' a. m.' : ' p. m.' );
		}
		return $l;
	}
}

if ( ! function_exists( 'olzp_book_slots' ) ) {
	/**
	 * Horarios libres de los próximos días (hora del sitio): [ ['date','label','times'=>['10:00',…]], … ].
	 * Se quitan los ocupados, los que ya pasaron y los que no dan el aviso mínimo.
	 */
	function olzp_book_slots( $exclude_pid = 0 ) {
		global $wpdb;
		$s      = olzp_get_settings();
		$step   = max( 15, min( 120, (int) $s['book_slot'] ) );
		$ahead  = max( 1, min( 30, (int) $s['book_ahead'] ) );
		$now    = strtotime( olzp_now() );
		$min    = $now + max( 0, (int) $s['book_notice'] ) * HOUR_IN_SECONDS;
		$days   = array_map( 'intval', array_filter( explode( ',', (string) $s['book_days'] ), 'strlen' ) );
		$taken  = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT call_at FROM ' . olzp_table( 'prospects' ) . ' WHERE call_at IS NOT NULL AND call_at >= %s AND id <> %d', gmdate( 'Y-m-d 00:00:00', $now ), (int) $exclude_pid ) ) as $c ) {
			$taken[ substr( $c, 0, 16 ) ] = 1;
		}
		$out   = array();
		$today = strtotime( gmdate( 'Y-m-d', $now ) );
		for ( $d = 0; $d <= $ahead; $d++ ) {
			$day = $today + $d * DAY_IN_SECONDS;
			$dow = (int) gmdate( 'N', $day ); // 1 = lunes … 7 = domingo.
			if ( ! in_array( $dow, $days, true ) ) {
				continue;
			}
			if ( ! empty( $s['skip_holidays'] ) && function_exists( 'olzp_is_holiday' ) && olzp_is_holiday( gmdate( 'Y-m-d', $day ) ) ) {
				continue;
			}
			$times = array();
			foreach ( olzp_book_ranges() as $r ) {
				for ( $m = $r[0]; $m + $step <= $r[1]; $m += $step ) {
					$ts  = $day + $m * 60;
					$key = gmdate( 'Y-m-d H:i', $ts );
					if ( $ts >= $min && ! isset( $taken[ $key ] ) ) {
						$times[] = gmdate( 'H:i', $ts );
					}
				}
			}
			if ( $times ) {
				$out[] = array(
					'date'  => gmdate( 'Y-m-d', $day ),
					'label' => ucfirst( olzp_book_day_label( $day ) ),
					'times' => $times,
				);
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_book' ) ) {
	/**
	 * El cliente agenda. Devuelve ['at' => 'Y-m-d H:i:00', 'label' => …] o un texto de error.
	 */
	function olzp_book( $slug, $key, $slot, $phone = '', $note = '', $name = '' ) {
		global $wpdb;
		$slug = sanitize_title( (string) $slug );
		if ( ! hash_equals( olzp_hash( 'book' . $slug ), (string) $key ) ) {
			return 'El enlace no es válido. Recargue la página.';
		}
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', $slug ), ARRAY_A );
		if ( ! $p || 'baja' === $p['status'] ) {
			return 'No encontramos su diagnóstico.';
		}
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', trim( (string) $slot ), $m ) ) {
			return 'Elija un horario.';
		}
		$free = false;
		foreach ( olzp_book_slots( $p['id'] ) as $d ) {
			if ( $d['date'] === $m[1] && in_array( $m[2], $d['times'], true ) ) {
				$free = true;
			}
		}
		if ( ! $free ) {
			return 'Ese horario ya no está disponible. Elija otro, por favor.';
		}
		$at    = $m[1] . ' ' . $m[2] . ':00';
		$label = olzp_book_day_label( strtotime( $at ), true );
		$phone = trim( sanitize_text_field( (string) $phone ) );
		$note  = trim( sanitize_textarea_field( (string) $note ) );
		$name  = trim( sanitize_text_field( (string) $name ) );
		$upd   = array( 'call_at' => $at, 'call_note' => function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 250 ) : substr( $note, 0, 250 ) );
		if ( '' === (string) $p['phone'] && '' !== $phone ) {
			$upd['phone'] = $phone;
		}
		$was = ! empty( $p['call_at'] );
		olzp_update_prospect( $p['id'], $upd );
		if ( in_array( $p['status'], array( 'nuevo', 'escaneado', 'en_cola', 'contactado', 'sin_contacto' ), true ) ) {
			olzp_stop_prospect( $p['id'], 'respondio', 'Agendó una llamada' ); // Ya respondió: se detienen los seguimientos.
		}
		$info = ( $was ? 'Cambió la llamada para el ' : 'Agendó una llamada para el ' ) . $label . ( '' !== $phone ? ' · ' . $phone : '' ) . ( '' !== $note ? ' · «' . $note . '»' : '' );
		olzp_event( $p['id'], 'agenda', $info );
		if ( function_exists( 'olzp_message_add' ) ) {
			olzp_message_add( $p['id'], 'in', 'form', 'Agendó una llamada', 'Llamada: ' . $label . ( '' !== $name ? "\nNombre: " . $name : '' ) . ( '' !== $phone ? "\nTeléfono: " . $phone : '' ) . ( '' !== $note ? "\n" . $note : '' ) );
		}
		if ( function_exists( 'olzp_remind_set' ) ) {
			olzp_remind_set( $p['id'], gmdate( 'Y-m-d H:i', strtotime( $at ) - 15 * MINUTE_IN_SECONDS ), 'Llamada agendada a las ' . substr( $m[2], 0, 5 ) . ( '' !== $phone ? ' · ' . $phone : '' ) );
		}
		$title = '📅 ' . $p['name'] . ( $was ? ' cambió la llamada' : ' agendó una llamada' );
		if ( function_exists( 'olzp_phone_alert' ) ) {
			olzp_phone_alert( $p['id'], $title, ucfirst( $label ) . ( '' !== $note ? ' · «' . $note . '»' : '' ), 'respondio' );
		}
		olzp_notify( 'reply', $title, array( ucfirst( $label ), '' !== $phone ? 'Teléfono: ' . $phone : ( $p['phone'] ? 'Teléfono: ' . $p['phone'] : '' ), '' !== $note ? '«' . $note . '»' : '', 'Agregar a tu calendario: ' . olzp_book_gcal( $p, $at ) ) );
		olzp_log( '📅 ' . $p['name'] . ' agendó una llamada: ' . $label . '.' );
		delete_transient( 'olzp_today_count' );
		return array( 'at' => $at, 'label' => $label );
	}
}

if ( ! function_exists( 'olzp_book_gcal' ) ) {
	/** Enlace para agregar la llamada a Google Calendar (hora del sitio). */
	function olzp_book_gcal( $p, $at, $for_client = false ) {
		$s    = olzp_get_settings();
		$tz   = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'America/Bogota';
		$tz   = preg_match( '#^[A-Za-z]+/[A-Za-z_]+#', $tz ) ? $tz : 'America/Bogota';
		$from = gmdate( 'Ymd\THis', strtotime( $at ) );
		$to   = gmdate( 'Ymd\THis', strtotime( $at ) + 15 * MINUTE_IN_SECONDS );
		$who  = trim( (string) $s['sig_name'] ) ? trim( (string) $s['sig_name'] ) : olzp_brand( 'name' );
		$text = $for_client ? 'Llamada con ' . $who . ' (' . olzp_brand( 'name' ) . ')' : 'Llamada con ' . $p['name'];
		$det  = $for_client ? 'Revisamos el diagnóstico de su web. Lo llamamos nosotros.' : trim( 'Teléfono: ' . $p['phone'] . "\n" . ( isset( $p['call_note'] ) ? $p['call_note'] : '' ) );
		return 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' . rawurlencode( $text ) . '&dates=' . $from . '/' . $to . '&ctz=' . rawurlencode( $tz ) . '&details=' . rawurlencode( $det );
	}
}

if ( ! function_exists( 'olzp_book_upcoming' ) ) {
	/** Próximas llamadas agendadas (para la app y el Panel). */
	function olzp_book_upcoming( $limit = 10 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE call_at IS NOT NULL AND call_at >= %s ORDER BY call_at ASC LIMIT %d', gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - HOUR_IN_SECONDS ), (int) $limit ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $p ) {
			$ts    = strtotime( $p['call_at'] );
			$out[] = array(
				'id'    => (int) $p['id'],
				'name'  => (string) $p['name'],
				'when'  => ucfirst( olzp_book_day_label( $ts, true ) ),
				'phone' => (string) $p['phone'],
				'note'  => (string) $p['call_note'],
				'gcal'  => olzp_book_gcal( $p, $p['call_at'] ),
			);
		}
		return $out;
	}
}

add_action(
	'init',
	function () {
		add_rewrite_rule( '^agendar/([a-z0-9\-]+)/?$', 'index.php?olzp_agendar=$matches[1]', 'top' );
		if ( isset( $_GET['olzp_book'], $_GET['k'] ) && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$r = olzp_book( wp_unslash( $_GET['olzp_book'] ), wp_unslash( $_GET['k'] ), isset( $_POST['slot'] ) ? wp_unslash( $_POST['slot'] ) : '', isset( $_POST['phone'] ) ? wp_unslash( $_POST['phone'] ) : '', isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '', isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '' );
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			if ( is_array( $r ) ) {
				global $wpdb;
				$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', sanitize_title( wp_unslash( $_GET['olzp_book'] ) ) ), ARRAY_A );
				echo wp_json_encode( array( 'ok' => true, 'label' => $r['label'], 'gcal' => olzp_book_gcal( $p, $r['at'], true ) ) );
			} else {
				echo wp_json_encode( array( 'ok' => false, 'error' => (string) $r ) );
			}
			exit;
		}
	},
	2
);

add_filter(
	'query_vars',
	function ( $v ) {
		$v[] = 'olzp_agendar';
		return $v;
	}
);

add_action(
	'template_redirect',
	function () {
		$slug = get_query_var( 'olzp_agendar' );
		if ( ! $slug && isset( $_GET['olzp_agendar'] ) ) {
			$slug = wp_unslash( $_GET['olzp_agendar'] );
		}
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return;
		}
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', $slug ), ARRAY_A );
		if ( ! $p || 'baja' === $p['status'] || ! olzp_setting( 'book_enabled' ) ) {
			status_header( 404 );
			nocache_headers();
			wp_die( 'Esta página no está disponible.', 'Agendar', array( 'response' => 404 ) );
		}
		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo olzp_render_book_page( $p ); // phpcs:ignore
		exit;
	},
	1
);

if ( ! function_exists( 'olzp_render_book_page' ) ) {
	function olzp_render_book_page( $p ) {
		$s     = function_exists( 'olzp_settings_for' ) ? olzp_settings_for( $p ) : olzp_get_settings();
		$e     = function ( $t ) {
			return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$slug  = olzp_audit_slug( $p );
		$post  = add_query_arg( array( 'olzp_book' => $slug, 'k' => olzp_hash( 'book' . $slug ) ), home_url( '/' ) );
		$slots = olzp_book_slots( $p['id'] );
		$by    = trim( (string) $s['sig_name'] ) ? trim( (string) $s['sig_name'] ) : olzp_brand( 'name' );
		$brand = trim( (string) $s['brand_name'] ) ? trim( (string) $s['brand_name'] ) : olzp_brand( 'name' );
		$has   = ! empty( $p['call_at'] ) && strtotime( $p['call_at'] ) > strtotime( olzp_now() );
		$audit = ! empty( $p['audit_at'] ) ? olzp_audit_url( $p ) : '';
		$wa    = preg_replace( '/\D/', '', (string) $s['cta_whatsapp'] );
		ob_start();
		?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Agendar una llamada · <?php echo $e( $brand ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@500;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#0A0B0F;--card:#11131A;--line:rgba(255,255,255,.08);--ink:#E8ECEF;--muted:rgba(232,236,239,.6);--yellow:#F6C200;--cyan:#00D4D4;--mono:'JetBrains Mono',Consolas,monospace;--sans:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 var(--sans);-webkit-font-smoothing:antialiased}
.strip{height:4px;background:linear-gradient(90deg,#F6C200 0%,#F07820 30%,#E84040 55%,#2B59C3 78%,#00D4D4 100%)}
.wrap{max-width:640px;margin:0 auto;padding:22px 16px 48px}
.logo{display:inline-flex;align-items:center;gap:9px;font-family:var(--mono);font-weight:800;font-size:17px;color:#fff;margin-bottom:26px}
.dots{display:inline-flex;gap:1px}.dots i{width:7px;height:7px;border-radius:2px;display:block}
.dots i:nth-child(1){background:#F6C200}.dots i:nth-child(2){background:#F07820}.dots i:nth-child(3){background:#E84040}.dots i:nth-child(4){background:#2B59C3}.dots i:nth-child(5){background:#00D4D4}
.eyebrow{font-family:var(--mono);font-size:12px;color:var(--cyan)}.eyebrow::before{content:'// ';color:rgba(232,236,239,.32)}
h1{font-family:var(--mono);font-size:26px;line-height:1.2;margin:8px 0 6px}.sub{color:var(--muted);margin:0}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:20px;margin-top:16px}
.days{display:flex;gap:8px;overflow-x:auto;padding-bottom:6px;margin-bottom:14px;scrollbar-width:none}.days::-webkit-scrollbar{display:none}
.d{flex:0 0 auto;border:1px solid rgba(255,255,255,.16);background:transparent;color:var(--ink);border-radius:10px;padding:8px 12px;font:600 13px var(--sans);cursor:pointer;text-align:center;line-height:1.3}
.d small{display:block;font:700 18px var(--mono)}.d.on{background:#1C1F29;border-color:var(--yellow);color:var(--yellow)}
.day{display:none}.day.on{display:block}.day b{display:block;font-size:14px;margin-bottom:8px}
.times{display:flex;flex-wrap:wrap;gap:8px}
.t{border:1px solid rgba(255,255,255,.16);background:transparent;color:var(--ink);border-radius:8px;padding:9px 12px;font:700 14px var(--mono);cursor:pointer;min-width:74px}
.t.on{background:var(--yellow);border-color:var(--yellow);color:#0A0B0F}
label{display:block;font-size:13px;color:var(--muted);margin:12px 0 4px}
input,textarea{width:100%;background:#0A0B0F;border:1px solid rgba(255,255,255,.14);border-radius:8px;color:var(--ink);font:15px var(--sans);padding:11px 12px}
.go{display:block;width:100%;margin-top:16px;border:0;cursor:pointer;padding:16px;border-radius:10px;background:var(--yellow);color:#0A0B0F;font:800 16px var(--mono)}
.go:disabled{opacity:.5;cursor:default}
.msg{color:#FF8A8A;font-size:14px;min-height:1em;margin:10px 0 0}
.done{display:none;text-align:center}.done h2{font-family:var(--mono);margin:6px 0}.done a{display:inline-block;margin-top:14px;color:var(--cyan)}
.is-done .pick{display:none}.is-done .done{display:block}
.note{font-size:13px;color:var(--muted);margin-top:14px}
.empty a{color:#25D366}
</style>
<?php echo function_exists( 'olzp_brand_page_css' ) ? olzp_brand_page_css( $s ) : ''; ?>
</head>
<body>
<div class="strip"></div>
<div class="wrap">
	<span class="logo"><span class="dots"><i></i><i></i><i></i><i></i><i></i></span><?php echo $e( $brand ); ?></span>
	<div class="eyebrow">llamada de 15 minutos</div>
	<h1>Agende una llamada con <?php echo $e( $by ); ?></h1>
	<p class="sub">Revisamos juntos el diagnóstico de <?php echo $e( $p['name'] ); ?> y le explico qué haríamos. Sin costo ni compromiso: lo llamo yo.</p>
	<?php if ( $has ) : ?><p class="note">Ya tiene una llamada para el <b><?php echo $e( olzp_book_day_label( strtotime( $p['call_at'] ), true ) ); ?></b>. Si quiere cambiarla, elija otro horario.</p><?php endif; ?>

	<section class="card" id="box">
		<div class="pick">
			<?php if ( ! $slots ) : ?>
				<p class="empty">No hay horarios libres en los próximos días. <?php if ( $wa ) : ?><a href="https://wa.me/<?php echo $e( $wa ); ?>?text=<?php echo rawurlencode( 'Hola, quiero agendar una llamada sobre el diagnóstico de ' . $p['name'] . '.' ); ?>">Escríbame por WhatsApp</a> y cuadramos.<?php endif; ?></p>
			<?php else : ?>
				<div class="days">
					<?php
					$wd = array( 1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom' );
					foreach ( $slots as $i => $d ) :
						$dts = strtotime( $d['date'] );
						?>
						<button type="button" class="d<?php echo 0 === $i ? ' on' : ''; ?>" data-day="<?php echo $e( $d['date'] ); ?>"><?php echo $e( $wd[ (int) gmdate( 'N', $dts ) ] ); ?><small><?php echo (int) gmdate( 'j', $dts ); ?></small></button>
					<?php endforeach; ?>
				</div>
				<?php foreach ( $slots as $i => $d ) : ?>
					<div class="day<?php echo 0 === $i ? ' on' : ''; ?>" data-day="<?php echo $e( $d['date'] ); ?>"><b><?php echo $e( $d['label'] ); ?></b><div class="times">
						<?php foreach ( $d['times'] as $t ) : $h = (int) substr( $t, 0, 2 ); ?><button type="button" class="t" data-slot="<?php echo $e( $d['date'] . ' ' . $t ); ?>"><?php echo $e( ( 0 === $h % 12 ? 12 : $h % 12 ) . ':' . substr( $t, 3, 2 ) . ( $h < 12 ? ' am' : ' pm' ) ); ?></button><?php endforeach; ?>
					</div></div>
				<?php endforeach; ?>
				<label for="ph">¿A qué número lo llamo?</label>
				<input id="ph" type="tel" value="<?php echo $e( $p['phone'] ); ?>" placeholder="Ej.: 300 123 4567">
				<label for="nm">Su nombre (opcional)</label>
				<input id="nm" type="text" placeholder="Con quién hablo">
				<label for="nt">¿Algo que quiera que revisemos? (opcional)</label>
				<textarea id="nt" rows="2"></textarea>
				<button type="button" class="go" disabled>Elija un horario</button>
				<p class="msg" role="status"></p>
			<?php endif; ?>
		</div>
		<div class="done">
			<div style="font-size:40px">📅</div>
			<h2>¡Listo!</h2>
			<p class="sub">Lo llamo el <b class="when"></b>. Le escribo antes por WhatsApp para confirmar.</p>
			<a class="cal" href="#" target="_blank" rel="noopener">Agregar a mi calendario</a>
		</div>
	</section>
	<?php if ( $audit ) : ?><p class="note"><a href="<?php echo $e( $audit ); ?>" style="color:var(--cyan)">‹ Volver al diagnóstico</a></p><?php endif; ?>
</div>
<script>
(function(){
	var box=document.getElementById('box'), go=box.querySelector('.go'), msg=box.querySelector('.msg'), slot='';
	if(!go){return;}
	box.addEventListener('click',function(e){
		var dd=e.target.closest('.d');
		if(dd){var k=dd.getAttribute('data-day');Array.prototype.forEach.call(box.querySelectorAll('.d,.day'),function(x){x.classList.toggle('on',x.getAttribute('data-day')===k);});return;}
		var t=e.target.closest('.t'); if(!t){return;}
		Array.prototype.forEach.call(box.querySelectorAll('.t'),function(b){b.classList.toggle('on',b===t);});
		slot=t.getAttribute('data-slot'); go.disabled=false; go.textContent='Agendar '+t.parentNode.parentNode.querySelector('b').textContent.toLowerCase()+', '+t.textContent;
	});
	go.addEventListener('click',function(){
		if(!slot){return;}
		go.disabled=true; msg.textContent='';
		var f=new URLSearchParams(); f.append('slot',slot); f.append('phone',document.getElementById('ph').value); f.append('name',document.getElementById('nm').value); f.append('note',document.getElementById('nt').value);
		fetch('<?php echo esc_js( $post ); ?>',{method:'POST',body:f,credentials:'omit'}).then(function(r){return r.json();}).then(function(j){
			if(j&&j.ok){ box.querySelector('.when').textContent=j.label; box.querySelector('.cal').href=j.gcal; box.classList.add('is-done'); }
			else{ go.disabled=false; msg.textContent=(j&&j.error)||'No se pudo agendar. Intente de nuevo.'; }
		}).catch(function(){ go.disabled=false; msg.textContent='Sin conexión. Intente de nuevo.'; });
	});
})();
</script>
</body>
</html>
		<?php
		return ob_get_clean();
	}
}
