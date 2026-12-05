<?php
// 1.13.0: vista de la web nueva, agenda, freno por buzón, informe semanal y búsqueda que se ajusta sola.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' ); $ct = olzp_table( 'campaigns' );
require_once OLZP_SRC . '/includes/booking.php';
require_once OLZP_SRC . '/includes/report.php';
$GLOBALS['_is_admin'] = false;

// 1. Vista «así se vería»
$GLOBALS['_now'] = '2027-01-04 08:00:00'; // lunes
list( $v ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1130v', 'name' => 'Peluquería Glamour', 'email' => 'g@glamour.com', 'phone' => '3185550909', 'country' => 'Colombia', 'city' => 'Ibagué', 'category' => 'Peluquería' ), 0 );
$wpdb->update( $pt, array( 'status' => 'en_cola', 'domain' => 'glamour.com', 'rating' => 4.8, 'reviews' => 120, 'address' => 'Cra 5 #10-20', 'issues' => '[{"code":"no_movil","data":[]}]', 'audit' => '{"perf":40,"shot_pc_url":"https://x.com/pc.png"}', 'audit_at' => olzp_now() ), array( 'id' => $v ) );
$p  = olzp_get_prospect( $v );
$mk = olzp_mail_mockup( $p, 'https://x.com/a' );
ok( false !== strpos( $mk, 'Peluquería Glamour' ) && false !== strpos( $mk, 'Escríbanos por WhatsApp' ) && false !== strpos( $mk, '★ 4,8 · 120 opiniones' ) && false !== strpos( $mk, 'peluqueriaglamour.com' ) && false !== strpos( $mk, 'Cra 5 #10-20' ), 'mini web con su nombre, reseñas, dominio y dirección' );
$h = olzp_mail_diag( $p, array_merge( olzp_get_settings(), array( '_diag' => 1 ) ) );
ok( false !== strpos( $h, '// Así se vería renovada' ) && false !== strpos( $h, 'Su web en computador' ), 'en el correo: antes (captura) y después (cómo quedaría)' );
ok( false !== strpos( $h, '📅 Agendar una llamada de 15 minutos' ) && false !== strpos( $h, olzp_book_url( $p ) ), 'en el correo: enlace para agendar' );
$ah = olzp_render_audit_page( $p );
ok( false !== strpos( $ah, 'Así se vería renovada' ) && false !== strpos( $ah, 'Prefiero agendar una llamada' ), 'en el diagnóstico: cómo quedaría y botón para agendar' );

// 2. Agenda
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'book_days' => '1,2,3,4,5', 'book_hours' => '9-12, 14-17', 'book_slot' => 30, 'book_ahead' => 7, 'book_notice' => 3 ) );
$sl = olzp_book_slots();
ok( '2027-01-04' === $sl[0]['date'] && '11:00' === $sl[0]['times'][0] && in_array( '14:00', $sl[0]['times'], true ) && ! in_array( '12:00', $sl[0]['times'], true ) && '16:30' === end( $sl[0]['times'] ), 'horarios: hoy desde 3 horas después, de 9 a 12 y de 14 a 17 cada 30 min' );
ok( ! array_filter( $sl, function ( $d ) { return in_array( $d['date'], array( '2027-01-09', '2027-01-10' ), true ); } ), 'sin sábados ni domingos' );
ok( 'Lunes 4 de enero' === $sl[0]['label'], 'día en español' );
$slug = olzp_audit_slug( $p );
$k    = olzp_hash( 'book' . $slug );
ok( is_string( olzp_book( $slug, 'malo', '2027-01-05 10:00' ) ) && is_string( olzp_book( $slug, $k, '2027-01-09 10:00' ) ) && is_string( olzp_book( $slug, $k, '2027-01-04 08:30' ) ), 'rechaza clave falsa, fin de semana y horas fuera de agenda' );
$sq = (int) get_option( 'olzp_phone_alert_seq' );
$b  = olzp_book( $slug, $k, '2027-01-05 10:00', '3185550909', 'Quiero tienda', 'Laura' );
$p  = olzp_get_prospect( $v );
ok( is_array( $b ) && '2027-01-05 10:00:00' === $p['call_at'] && 'martes 5 de enero a las 10:00 a. m.' === $b['label'], 'agenda la llamada' );
ok( 'respondio' === $p['status'] && 'cancelado' !== '' && '2027-01-05 09:45:00' === $p['remind_at'], 'cuenta como respuesta y te recuerda 15 min antes' );
$al = olzp_phone_alerts_since( $sq );
ok( (bool) array_filter( $al, function ( $a ) { return false !== strpos( $a['title'], 'agendó una llamada' ); } ), 'aviso al teléfono' );
list( $o2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1130o', 'name' => 'Otro Negocio', 'email' => 'o@otro.com' ), 0 );
$s2 = olzp_audit_slug( olzp_get_prospect( $o2 ) );
ok( 'Ese horario ya no está disponible. Elija otro, por favor.' === olzp_book( $s2, olzp_hash( 'book' . $s2 ), '2027-01-05 10:00' ), 'no deja dos llamadas a la misma hora' );
ok( ! in_array( '10:00', current( array_filter( olzp_book_slots( $o2 ), function ( $d ) { return '2027-01-05' === $d['date']; } ) )['times'], true ), 'ese horario sale ocupado' );
$up = olzp_book_upcoming();
ok( $up && $up[0]['id'] === $v && 'Martes 5 de enero a las 10:00 a. m.' === $up[0]['when'] && 0 === strpos( $up[0]['gcal'], 'https://calendar.google.com/' ), 'próximas llamadas con enlace a Google Calendar' );
ok( false !== strpos( olzp_render_book_page( $p ), 'Ya tiene una llamada para el' ), 'la página muestra la llamada ya agendada' );
unset( $GLOBALS['olzp_settings_override'] );

// 3. Freno por buzón
delete_option( 'olzp_mbox_paused' ); delete_option( 'olzp_mbox_hist' ); delete_option( 'olzp_mbox_bounces' ); delete_option( 'olzp_mbox_fails' );
for ( $i = 0; $i < 40; $i++ ) { olzp_mailbox_counts( 'main' ); }
ok( 40 === olzp_mbox_sent7( 'main' ), 'cuenta los enviados por buzón (7 días)' );
$mkb = function ( $key, $sender ) use ( $wpdb, $pt, $qt ) {
	list( $id ) = olzp_upsert_prospect( array( 'dedupe_key' => $key, 'name' => $key, 'email' => $key . '@real.com' ), 0 );
	$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $id ) );
	$wpdb->insert( $qt, array( 'prospect_id' => $id, 'step' => 1, 'subject' => 's', 'body' => 'b', 'status' => 'enviado', 'sent_at' => olzp_now(), 'sender' => $sender, 'created_at' => olzp_now() ) );
	return $id;
};
olzp_stop_prospect( $mkb( 'tb1', '' ), 'rebote' );
ok( ! olzp_mbox_paused( 'main' ) && 2.5 === olzp_mbox_bounce_rate( 'main' ), '1 rebote de 40: sigue (2,5 %)' );
$sq = (int) get_option( 'olzp_phone_alert_seq' );
olzp_stop_prospect( $mkb( 'tb2', '' ), 'rebote' );
ok( (bool) olzp_mbox_paused( 'main' ) && 0 === olzp_daily_limit() - ( function_exists( 'olzp_mailbox_extra_capacity' ) ? olzp_mailbox_extra_capacity() : 0 ), '2 de 40 (5 %): se pausa solo' );
$al = olzp_phone_alerts_since( $sq );
ok( $al && 'mail' === $al[0]['open'] && false !== strpos( $al[0]['title'], 'Buzón en pausa' ), 'te avisa al teléfono' );
$st = olzp_mailbox_status();
ok( 'main' === $st[0]['key'] && $st[0]['paused'] && false !== strpos( $st[0]['reason'], 'Rebotaron 2 de 40' ), 'estado: en pausa con el motivo' );
olzp_mbox_resume( 'main' );
ok( ! olzp_mbox_paused( 'main' ) && 0 == olzp_mbox_bounce_rate( 'main' ), 'reanudar' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'mailboxes' => "x1@olz.co | k | 50\nx2@olz.co | k | 50" ) );
olzp_mbox_result( 'x1@olz.co', false, 'Contraseña incorrecta' );
olzp_mbox_result( 'x1@olz.co', false, 'Contraseña incorrecta' );
ok( ! olzp_mbox_paused( 'x1@olz.co' ), '2 fallos: todavía no' );
olzp_mbox_result( 'x1@olz.co', false, 'Contraseña incorrecta' );
ok( (bool) olzp_mbox_paused( 'x1@olz.co' ) && false !== strpos( olzp_mbox_paused( 'x1@olz.co' )['reason'], 'Contraseña incorrecta' ), '3 fallos seguidos: se pausa' );
update_option( 'olzp_mbox_sent', array( 'date' => current_time( 'Y-m-d' ), 'n' => array( 'main' => 40 ) ) );
$pk = olzp_mailbox_pick( array( 'step' => 1, 'prospect_id' => 0 ) );
ok( $pk && 'x2@olz.co' === $pk['email'], 'el buzón en pausa no se usa; sigue el otro' );
$r = olzp_app_mail( 'resume_box:x1@olz.co' );
ok( 'Buzón reanudado.' === $r['msg'] && ! olzp_mbox_paused( 'x1@olz.co' ), 'reanudar desde la app' );
olzp_mbox_result( 'x2@olz.co', false, 'x' ); olzp_mbox_result( 'x2@olz.co', true ); olzp_mbox_result( 'x2@olz.co', false, 'x' ); olzp_mbox_result( 'x2@olz.co', false, 'x' );
ok( ! olzp_mbox_paused( 'x2@olz.co' ), 'un envío bueno reinicia la cuenta de fallos' );
unset( $GLOBALS['olzp_settings_override'] );
delete_option( 'olzp_mbox_paused' ); delete_option( 'olzp_mbox_hist' ); delete_option( 'olzp_mbox_bounces' ); delete_option( 'olzp_mbox_fails' ); delete_option( 'olzp_mbox_sent' );

// 4. Informe y búsqueda que se ajusta sola
$wpdb->insert( $ct, array( 'name' => 'Odontólogos Neiva', 'niche' => 'odontologo', 'location' => 'Neiva', 'active' => 1, 'sources' => 'movil', 'created_at' => olzp_now() ) ); $c1 = (int) $wpdb->insert_id;
$wpdb->insert( $ct, array( 'name' => 'Talleres Cali', 'niche' => 'taller', 'location' => 'Cali', 'active' => 1, 'sources' => 'movil', 'created_at' => olzp_now() ) ); $c2 = (int) $wpdb->insert_id;
$wpdb->insert( $ct, array( 'name' => 'Spas Pasto', 'niche' => 'spa', 'location' => 'Pasto', 'active' => 1, 'sources' => 'movil', 'created_at' => olzp_now() ) ); $c3 = (int) $wpdb->insert_id;
for ( $i = 0; $i < 45; $i++ ) {
	foreach ( array( $c1, $c2 ) as $cid ) {
		$wpdb->insert( $pt, array( 'dedupe_key' => "f$cid-$i", 'name' => "F$cid $i", 'campaign_id' => $cid, 'status' => ( $cid === $c1 && $i < 6 ) ? 'respondio' : 'contactado', 'contacted_at' => olzp_now(), 'created_at' => olzp_now(), 'updated_at' => olzp_now() ) );
	}
}
$sc = olzp_campaign_scores();
ok( array( 45, 6, 13 ) === $sc[ $c1 ] && array( 45, 0, 0 ) === $sc[ $c2 ], 'tasa de respuesta por campaña' );
$ord = wp_list_pluck( olzp_focus_order( $wpdb->get_results( "SELECT * FROM $ct WHERE id IN ($c2,$c3,$c1) ORDER BY id ASC", ARRAY_A ) ), 'id' );
ok( array( $c1, $c3, $c2 ) === array_map( 'intval', $ord ), 'el teléfono busca primero la que responde, luego la nueva y al final la que nadie responde' );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'auto_focus' => 0 ) );
ok( array( $c2, $c3, $c1 ) === array_map( 'intval', wp_list_pluck( olzp_focus_order( $wpdb->get_results( "SELECT * FROM $ct WHERE id IN ($c2,$c3,$c1) ORDER BY id ASC", ARRAY_A ) ), 'id' ) ) || array( $c1, $c2, $c3 ) === array_map( 'intval', wp_list_pluck( olzp_focus_order( $wpdb->get_results( "SELECT * FROM $ct WHERE id IN ($c2,$c3,$c1) ORDER BY id ASC", ARRAY_A ) ), 'id' ) ), 'se puede apagar' );
unset( $GLOBALS['olzp_settings_override'] );
$rep = olzp_weekly_report();
ok( isset( $rep['totals']['enviados'], $rep['totals']['llamadas'] ) && 1 <= $rep['totals']['llamadas'] && 'Odontólogos Neiva' === $rep['campaigns'][0]['name'], 'informe: totales, llamadas y campañas ordenadas' );
$tips = implode( ' | ', $rep['tips'] );
ok( false !== strpos( $tips, 'Lo que más responde: «Odontólogos Neiva» (13 %)' ) && false !== strpos( $tips, '«Talleres Cali»: 45 contactados y nadie respondió' ), 'informe: qué hacer (enfocar y pausar)' );
ok( false === olzp_weekly_send(), 'antes de la hora del resumen no se envía' );
$GLOBALS['_now'] = '2027-01-04 20:00:00';
$GLOBALS['_mails'] = array();
$sq = (int) get_option( 'olzp_phone_alert_seq' );
delete_option( 'olzp_weekly_sent' );
ok( true === olzp_weekly_send() && false === olzp_weekly_send(), 'lunes a la hora del resumen: se envía una sola vez' );
ok( is_array( olzp_report_latest() ) && (bool) array_filter( olzp_phone_alerts_since( $sq ), function ( $a ) { return 'report' === $a['open']; } ), 'queda guardado y avisa al teléfono' );
$lines = olzp_report_text( $rep );
ok( false !== strpos( implode( "\n", $lines ), 'Qué hacer:' ) && false !== strpos( implode( "\n", $lines ), 'Odontólogos Neiva: 13 % (6 de 45)' ), 'texto del informe' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
// Colores por rubro aunque no venga de una campaña
ok( 'restaurantes' === olzp_sector_palette( array( 'category' => 'Restaurante', 'campaign_id' => 0 ) )['niche'] && '#C2410C' === olzp_sector_palette( array( 'category' => 'Restaurante' ) )['main'], 'rubro por la categoría de Google Maps (Restaurante → colores de Comida)' );
ok( 'odontologos' === olzp_sector_palette( array( 'category' => 'Clínica dental' ) )['niche'], 'Clínica dental → odontólogos' );
