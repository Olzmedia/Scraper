<?php
// 1.15.4: nunca dos correos al mismo negocio, aunque vuelva a salir en otra búsqueda.
global $wpdb;
$GLOBALS['_now'] = '2027-03-02 10:00:00';
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'verify_email' => 0, 'mode' => 'auto', 'min_score' => 0, 'mailboxes' => '', 'from_email' => 'info@olzmedia.com' ) );
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' );
$mk = function ( $key, $name, $email, $phone, $web = '' ) use ( $wpdb, $pt ) {
	list( $id ) = olzp_upsert_prospect( array( 'dedupe_key' => $key, 'source' => 'movil', 'name' => $name, 'city' => 'Cali', 'email' => $email, 'phone' => $phone, 'website' => $web ), 0 );
	$wpdb->update( $pt, array( 'status' => 'escaneado', 'issues' => '[{"code":"sin_web","data":[]}]', 'score' => 80, 'email' => $email ), array( 'id' => $id ) );
	return $id;
};
$a = $mk( 'dup:a', 'Clínica Dental Sol', 'Citas@ClinicaSol.com', '+57 312 777 1111' );
$q1 = olzp_enqueue_prospect( $a, true );
$GLOBALS['_mails'] = array();
olzp_send_item( $wpdb->get_row( "SELECT * FROM $qt WHERE id = $q1", ARRAY_A ) );
ok( 1 === count( $GLOBALS['_mails'] ), 'primer correo enviado' );
// Vuelve a salir en otra búsqueda, con otro enlace de Maps y otro correo de la misma empresa y otro teléfono.
$wpdb->update( $pt, array( 'status' => 'perdido' ), array( 'id' => $a ) );
$b = $mk( 'dup:b', 'Clínica Dental Sol - Sede Norte', 'ventas@clinicasol.com', '+57 300 000 2222' );
$r = olzp_enqueue_prospect( $b, true );
ok( is_wp_error( $r ) && 'olzp_dup_email' === $r->get_error_code() && 'descartado' === olzp_get_prospect( $b )['status'], 'mismo dominio de correo: no se le vuelve a escribir (aunque el primero esté «Perdido»)' );
$c = $mk( 'dup:c', 'Sol Odontología', 'solodonto@gmail.com', '312 777 1111' );
ok( is_wp_error( olzp_enqueue_prospect( $c, true ) ), 'mismo teléfono: no se le vuelve a escribir' );
$d = $mk( 'dup:d', 'Otra Clínica', 'otra@gmail.com', '+57 315 999 3333' );
ok( ! is_wp_error( olzp_enqueue_prospect( $d, true ) ), 'un negocio distinto sí recibe su correo' );
// Dos registros del mismo negocio quedaron en cola a la vez: solo sale uno.
$e1 = $mk( 'dup:e1', 'Ferretería Max', 'max@ferremax.co', '' );
$e2 = $mk( 'dup:e2', 'Ferretería Max Centro', 'max@ferremax.co', '' );
$wpdb->insert( $qt, array( 'prospect_id' => $e1, 'channel' => 'email', 'step' => 1, 'subject' => 's', 'body' => 'b', 'status' => 'aprobado', 'send_after' => olzp_now(), 'created_at' => olzp_now() ) ); $qe1 = $wpdb->insert_id;
$wpdb->insert( $qt, array( 'prospect_id' => $e2, 'channel' => 'email', 'step' => 1, 'subject' => 's', 'body' => 'b', 'status' => 'aprobado', 'send_after' => olzp_now(), 'created_at' => olzp_now() ) ); $qe2 = $wpdb->insert_id;
$wpdb->query( "UPDATE $pt SET status = 'en_cola' WHERE id IN ($e1,$e2)" );
$GLOBALS['_mails'] = array();
olzp_send_item( $wpdb->get_row( "SELECT * FROM $qt WHERE id = $qe1", ARRAY_A ) );
olzp_send_item( $wpdb->get_row( "SELECT * FROM $qt WHERE id = $qe2", ARRAY_A ) );
ok( 1 === count( $GLOBALS['_mails'] ) && 'cancelado' === $wpdb->get_var( "SELECT status FROM $qt WHERE id = $qe2" ), 'dos en cola del mismo negocio: sale uno y el otro se cancela' );
$u1 = $mk( 'dup:u1', 'Tienda Uno', 'tiendauno@une.net.co', '' ); $u2 = $mk( 'dup:u2', 'Taller Dos', 'tallerdos@une.net.co', '' );
olzp_enqueue_prospect( $u1, true );
$wpdb->query( "UPDATE $qt SET status = 'enviado' WHERE prospect_id = $u1" );
ok( ! is_wp_error( olzp_enqueue_prospect( $u2, true ) ), 'correos de proveedor (@une.net.co) de negocios distintos: los dos reciben' );
unset( $GLOBALS['olzp_settings_override'] );
