<?php
// 1.10.0: buzones que se turnan, correos adivinados y recordatorios.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' ); $ev = olzp_table( 'events' );
require_once OLZP_SRC . '/includes/mailboxes.php';
require_once OLZP_SRC . '/includes/reminders.php';
$GLOBALS['_now'] = '2026-12-22 10:00:00';
$GLOBALS['_is_admin'] = false;
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array(
	'mailboxes'    => "hola@olz.co | clave1 | 50 | smtp.hostinger.com | 465\nesto no es un correo\nequipo@olz.co | | 30\nHOLA@olz.co | otra",
	'from_email'   => 'info@olzmedia.com',
	'reply_to'     => 'info@olzmedia.com',
	'verify_email' => 0,
	'warmup'       => 0,
	'daily_limit'  => 40,
	'smtp_preset'  => 'brevo',
	'guess_emails' => 1,
) );
delete_option( 'olzp_mbox_sent' ); delete_option( 'olzp_mbox_start' );

// Buzones
$mb = olzp_mailboxes();
ok( 2 === count( $mb ) && 'hola@olz.co' === $mb[0]['email'] && 'clave1' === $mb[0]['pass'] && 50 === $mb[0]['limit'] && 465 === $mb[0]['port'] && '' === $mb[1]['pass'] && 30 === $mb[1]['limit'], 'buzones: lee correo, clave, límite, servidor y puerto (ignora inválidos y repetidos)' );
ok( 20 === olzp_mailbox_cap( $mb[0] ) && 20 === olzp_mailbox_cap( $mb[1] ), 'buzón nuevo: 20 el primer día' );
ok( 40 === olzp_daily_limit_main() && 80 === olzp_daily_limit(), 'límite total = principal + buzones extra' );
update_option( 'olzp_mbox_start', array( 'hola@olz.co' => '2026-12-18', 'equipo@olz.co' => '2026-12-21' ) );
ok( 50 === olzp_mailbox_cap( $mb[0] ) && 30 === olzp_mailbox_cap( $mb[1] ), 'calienta solo: +10 por día hasta su límite' );
$st = olzp_mailbox_status();
ok( 3 === count( $st ) && 'info@olzmedia.com' === $st[0]['email'] && 40 === $st[0]['cap'], 'estado de cada buzón (principal incluido)' );

$f = new stdClass(); $f->isSMTP = false;
$fake = new class() { public $Host, $Port, $SMTPAuth, $Username, $Password, $SMTPSecure, $Timeout, $smtp = false; public function isSMTP() { $this->smtp = true; } };
ok( true === olzp_mailbox_smtp( $fake, $mb[0] ) && $fake->smtp && 'smtp.hostinger.com' === $fake->Host && 465 === $fake->Port && 'ssl' === $fake->SMTPSecure && 'hola@olz.co' === $fake->Username && 'clave1' === $fake->Password, 'buzón con clave: entra con su propia cuenta' );
$f2 = new $fake();
ok( false === olzp_mailbox_smtp( $f2, $mb[1] ) && ! $f2->smtp, 'buzón sin clave: usa el SMTP principal' );
$f3 = new $fake();
olzp_mailbox_smtp( $f3, array( 'email' => 'x@olz.co', 'pass' => 'k', 'host' => '', 'port' => 0 ) );
ok( 'mail.olz.co' === $f3->Host && 587 === $f3->Port && 'tls' === $f3->SMTPSecure, 'sin servidor: mail.su-dominio, 587' );

update_option( 'olzp_mbox_sent', array( 'date' => current_time( 'Y-m-d' ), 'n' => array( 'main' => 10, 'hola@olz.co' => 20, 'equipo@olz.co' => 3 ) ) );
$pk = olzp_mailbox_pick( array( 'step' => 1, 'prospect_id' => 0 ) );
ok( $pk && 'equipo@olz.co' === $pk['email'], 'reparte: elige el buzón menos usado (3/30)' );
update_option( 'olzp_mbox_sent', array( 'date' => current_time( 'Y-m-d' ), 'n' => array( 'main' => 40, 'hola@olz.co' => 50, 'equipo@olz.co' => 30 ) ) );
ok( null === olzp_mailbox_pick( array( 'step' => 1, 'prospect_id' => 0 ) ), 'todos llenos: principal (el límite total frena el envío)' );
update_option( 'olzp_mbox_sent', array( 'date' => '2026-12-21', 'n' => array( 'main' => 40 ) ) );
ok( array() === olzp_mailbox_counts(), 'el conteo vuelve a cero cada día' );

list( $m1 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1100m', 'name' => 'Panadería Sol', 'email' => 'pan@sol.com', 'city' => 'Cali' ), 0 );
$wpdb->update( $pt, array( 'status' => 'en_cola' ), array( 'id' => $m1 ) );
update_option( 'olzp_mbox_sent', array( 'date' => current_time( 'Y-m-d' ), 'n' => array( 'main' => 30 ) ) );
$wpdb->insert( $qt, array( 'prospect_id' => $m1, 'step' => 1, 'subject' => 'Hola Sol', 'body' => 'Hola', 'status' => 'aprobado', 'send_after' => olzp_now(), 'created_at' => olzp_now() ) );
$GLOBALS['_mails'] = array();
ok( true === olzp_send_item( $wpdb->get_row( "SELECT * FROM $qt WHERE prospect_id = $m1", ARRAY_A ) ), 'envía' );
$h = implode( "\n", $GLOBALS['_mails'][0]['headers'] );
ok( false !== strpos( $h, '<hola@olz.co>' ) && false !== strpos( $h, 'Reply-To: info@olzmedia.com' ), 'sale desde el buzón extra y las respuestas van a tu correo: ' . $h );
ok( 'hola@olz.co' === $wpdb->get_var( "SELECT sender FROM $qt WHERE prospect_id = $m1 AND step = 1" ) && 1 === olzp_mailbox_counts()['hola@olz.co'], 'guarda el buzón y lo cuenta' );
ok( empty( $GLOBALS['olzp_mbox'] ), 'no queda pegado para otros correos' );
update_option( 'olzp_mbox_sent', array( 'date' => current_time( 'Y-m-d' ), 'n' => array( 'main' => 0, 'hola@olz.co' => 49 ) ) );
ok( 'hola@olz.co' === olzp_mailbox_pick( array( 'step' => 2, 'prospect_id' => $m1 ) )['email'], 'el seguimiento sale del mismo buzón' );
$res = olzp_mailbox_test();
ok( 2 === count( $res ) && true === $res['hola@olz.co'] && false !== strpos( end( $GLOBALS['_mails'] )['subj'], 'Prueba del buzón' ), 'probar buzones' );

// Correos adivinados
$mk = function ( $key, $domain, $extra = array() ) use ( $wpdb, $pt ) {
	list( $id ) = olzp_upsert_prospect( array( 'dedupe_key' => $key, 'name' => 'N ' . $key, 'website' => 'https://' . $domain ), 0 );
	$wpdb->update( $pt, array_merge( array( 'status' => 'sin_contacto', 'email' => '', 'domain' => $domain, 'enriched_at' => olzp_now() ), $extra ), array( 'id' => $id ) );
	return $id;
};
$GLOBALS['_trans'][ 'olzp_hasmx_' . md5( 'cafeluna.com' ) ] = 1;
$GLOBALS['_trans'][ 'olzp_hasmx_' . md5( 'sincorreo.com' ) ] = 0;
$g1 = $mk( 't1100g1', 'cafeluna.com' );
$g2 = $mk( 't1100g2', 'facebook.com' );
$g3 = $mk( 't1100g3', 'sincorreo.com' );
$g4 = $mk( 't1100g4', 'midominio.wixsite.com' );
olzp_guess_due( 10 );
$p1 = olzp_get_prospect( $g1 );
ok( 'info@cafeluna.com' === $p1['email'] && 'escaneado' === $p1['status'], 'adivina info@ para web propia con servidor de correo' );
ok( '' === olzp_get_prospect( $g2 )['email'] && '' === olzp_get_prospect( $g3 )['email'] && '' === olzp_get_prospect( $g4 )['email'], 'no adivina en redes, sitios gratuitos ni dominios sin correo' );
olzp_guess_due( 10 );
ok( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $ev WHERE prospect_id = $g2 AND type = 'correo_adivinado'" ), 'no lo vuelve a intentar' );
olzp_stop_prospect( $g1, 'rebote' );
$p1 = olzp_get_prospect( $g1 );
ok( 'contacto@cafeluna.com' === $p1['email'] && 'escaneado' === $p1['status'], 'rebotó info@: prueba contacto@' );
olzp_stop_prospect( $g1, 'rebote' );
ok( 'ventas@cafeluna.com' === olzp_get_prospect( $g1 )['email'], 'luego ventas@' );
olzp_stop_prospect( $g1, 'rebote' );
$p1 = olzp_get_prospect( $g1 );
ok( '' === $p1['email'] && 'sin_contacto' === $p1['status'], 'ninguno existe: vuelve a «Sin correo» (WhatsApp)' );
olzp_stop_prospect( $m1, 'rebote' );
ok( 'rebote' === olzp_get_prospect( $m1 )['status'], 'un correo real que rebota sigue marcándose como rebote' );
ok( ! olzp_guess_paused(), 'adivinar: activo' );
for ( $i = 0; $i < 20; $i++ ) { olzp_event( $g2, 'correo_adivinado', 'x' ); }
for ( $i = 0; $i < 6; $i++ ) { olzp_event( $g2, 'adivinado_rebote', 'x' ); }
ok( olzp_guess_paused() && 0 === olzp_guess_due( 5 ), 'si rebotan más del 15 %, deja de adivinar' );
$wpdb->query( "DELETE FROM $ev WHERE prospect_id = $g2" );

// Recordatorios
ok( '2026-12-22 11:00:00' === olzp_remind_when( '1h' ) && '2026-12-23 09:00:00' === olzp_remind_when( 'manana' ) && '2026-12-29 09:00:00' === olzp_remind_when( '7d' ) && '2026-12-24 15:30:00' === olzp_remind_when( '2026-12-24T15:30' ) && '' === olzp_remind_when( 'x' ), 'recordatorio: 1 hora, mañana 9 a. m., 1 semana, fecha exacta' );
list( $r1 ) = olzp_upsert_prospect( array( 'dedupe_key' => 't1100r', 'name' => 'Ferretería Tornillo', 'phone' => '3135550404', 'country' => 'Colombia', 'email' => 'f@tornillo.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $r1 ) );
ok( true === olzp_remind_set( $r1, 'manana', 'Llamar para cerrar' ) && '2026-12-23 09:00:00' === olzp_get_prospect( $r1 )['remind_at'], 'guardar recordatorio' );
$has = function ( $id ) { foreach ( olzp_today_items() as $i ) { if ( $i['id'] === $id ) { return $i; } } return null; };
ok( null === $has( $r1 ), 'no sale antes de tiempo' );
$GLOBALS['_now'] = '2026-12-23 09:05:00';
$it = $has( $r1 );
ok( $it && 'recordatorio' === $it['kind'] && false !== strpos( $it['reason'], 'Llamar para cerrar' ) && 0 === strpos( $it['wa'], 'https://wa.me/573135550404' ), 'vence: sale en «Contactar hoy» con la nota' );
$sq = (int) get_option( 'olzp_phone_alert_seq' );
ok( 1 === olzp_reminders_due() && 1 === count( olzp_phone_alerts_since( $sq ) ) && false !== strpos( olzp_phone_alerts_since( $sq )[0]['title'], 'Recordatorio: Ferretería Tornillo' ), 'suena en el teléfono' );
ok( 0 === olzp_reminders_due(), 'avisa una sola vez' );
olzp_today_action( $r1, 'manana' );
ok( '2026-12-24 09:00:00' === olzp_get_prospect( $r1 )['remind_at'] && null === $has( $r1 ), '«Recordar mañana» lo pasa al otro día' );
$GLOBALS['_now'] = '2026-12-24 10:00:00';
olzp_today_action( $r1, 'hecho' );
ok( null === olzp_get_prospect( $r1 )['remind_at'] && null === $has( $r1 ), '«Hecho» lo quita' );
$f = olzp_app_prospect( $r1, 'remind', array( 'when' => '3d', 'note' => 'Enviar propuesta' ) );
ok( is_array( $f ) && 'Enviar propuesta' === $f['remind']['note'] && '27/12 09:00' === $f['remind']['when'] && false === $f['remind']['due'], 'app: recordarme en 3 días' );
$f = olzp_app_prospect( $r1, 'unremind' );
ok( null === $f['remind'], 'app: quitar recordatorio' );
ok( 'Elige cuándo te lo recuerdo.' === olzp_app_prospect( $r1, 'remind', array( 'when' => '' ) ), 'app: sin fecha, error' );

unset( $GLOBALS['olzp_settings_override'] );
delete_option( 'olzp_mbox_sent' ); delete_option( 'olzp_mbox_start' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
