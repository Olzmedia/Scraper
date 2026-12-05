<?php
// 1.9.6: respuestas automáticas, «llama ya», resumen, A/B, rubro, miniatura, dominio, SMTP, ventas, WhatsApp.
global $wpdb;
$pt = olzp_table( 'prospects' ); $qt = olzp_table( 'queue' ); $ev = olzp_table( 'events' );
require_once OLZP_SRC . '/includes/sales.php';

// --- Clasificar respuestas ---
ok( 'auto' === olzp_classify_reply( "Auto-Submitted: auto-replied\r\n", 'Re: hola', 'Estoy fuera' ), 'cabecera Auto-Submitted = automática' );
ok( 'auto' === olzp_classify_reply( '', 'Respuesta automática: Plaza la Boca', 'x' ), 'asunto «Respuesta automática»' );
ok( 'auto' === olzp_classify_reply( '', 'Re: diagnóstico', 'Gracias por su mensaje, le responderemos a la brevedad.' ), 'texto típico de autorespuesta' );
ok( 'no' === olzp_classify_reply( '', 'Re: diagnóstico', 'No nos interesa, gracias.' ), '«no nos interesa»' );
ok( 'no' === olzp_classify_reply( '', 'Re', 'Por favor quítenme de su lista' ), '«quítenme de su lista»' );
ok( 'reply' === olzp_classify_reply( '', 'Re: diagnóstico', 'Hola Claudio, sí me interesa, ¿cuánto cuesta?' ), 'respuesta real' );
list( $pr ) = olzp_upsert_prospect( array( 'dedupe_key' => 'r196', 'name' => 'Resp SA', 'email' => 'a@resp.com', 'phone' => '3001112233', 'country' => 'Colombia' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $pr ) );
$wpdb->insert( $qt, array( 'prospect_id' => $pr, 'step' => 2, 'subject' => 'Re: x', 'body' => 'x', 'status' => 'aprobado', 'created_at' => olzp_now() ) );
ok( false === olzp_handle_reply( $pr, 'a@resp.com', 'Respuesta automática', 'Estoy de vacaciones' ) && 'contactado' === olzp_get_prospect( $pr )['status'] && 'aprobado' === $wpdb->get_var( "SELECT status FROM $qt WHERE prospect_id = $pr" ), 'autorespuesta: no cambia el estado ni cancela seguimientos' );
ok( (bool) $wpdb->get_var( "SELECT COUNT(*) FROM $ev WHERE prospect_id = $pr AND type = 'autorespuesta'" ), 'autorespuesta: queda en el historial' );
olzp_handle_reply( $pr, 'a@resp.com', 'Re', 'No me escriban más por favor' );
ok( 'baja' === olzp_get_prospect( $pr )['status'] && 'cancelado' === $wpdb->get_var( "SELECT status FROM $qt WHERE prospect_id = $pr" ), '«no me escriban»: pasa a baja y cancela' );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $pr ) );
olzp_handle_reply( $pr, 'a@resp.com', 'Re', 'No estamos interesados' );
ok( 'descartado' === olzp_get_prospect( $pr )['status'], '«no estamos interesados»: descartado' );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $pr ) );
ok( true === olzp_handle_reply( $pr, 'a@resp.com', 'Re', 'Sí, llámeme mañana' ) && 'respondio' === olzp_get_prospect( $pr )['status'], 'respuesta real: Respondió' );

// --- Llama ya ---
list( $ph ) = olzp_upsert_prospect( array( 'dedupe_key' => 'hot196', 'name' => 'Caliente SA', 'phone' => '3005556677', 'country' => 'Colombia', 'email' => 'c@cal.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'contactado' ), array( 'id' => $ph ) );
ok( true === olzp_hot_lead( $ph, 'Vio su diagnóstico 2 veces' ), 'llama ya: avisa' );
ok( false === olzp_hot_lead( $ph, 'otra vez' ), 'llama ya: solo una vez' );
$hl = wp_list_pluck( olzp_hot_leads(), 'id' );
ok( in_array( (string) $ph, array_map( 'strval', $hl ), true ), 'aparece en «A quién llamar hoy»' );
$wpdb->insert( $qt, array( 'prospect_id' => $pr, 'step' => 1, 'subject' => 's', 'body' => 'b', 'status' => 'enviado', 'open_count' => 2, 'created_at' => olzp_now() ) );

// --- Resumen diario ---
$GLOBALS['_mails'] = array();
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'daily_summary' => 1, 'summary_hour' => 19, 'tg_token' => '', 'notify_email' => '' ) );
delete_option( 'olzp_summary_sent' );
$GLOBALS['_now'] = '2026-12-03 18:00:00';
ok( false === olzp_daily_summary(), 'resumen: no antes de la hora' );
$GLOBALS['_now'] = '2026-12-03 19:10:00';
ok( true === olzp_daily_summary() && false !== strpos( end( $GLOBALS['_mails'] )['body'], 'Correos enviados' ) && false !== strpos( end( $GLOBALS['_mails'] )['body'], 'Caliente SA' ), 'resumen: sale a las 7 p. m. con a quién llamar' );
ok( false === olzp_daily_summary(), 'resumen: una vez al día' );
$GLOBALS['_now'] = '2026-12-03 10:00:00';
unset( $GLOBALS['olzp_settings_override'] );

// --- A/B y párrafo por rubro ---
$wpdb->insert( olzp_table( 'campaigns' ), array( 'name' => 'Vets', 'niche' => 'veterinarias', 'keyword' => 'veterinaria', 'location' => 'Ibagué', 'sources' => 'osm', 'created_at' => olzp_now() ) );
$cv = $wpdb->insert_id;
list( $pa ) = olzp_upsert_prospect( array( 'dedupe_key' => 'ab196', 'name' => 'Vet AB', 'city' => 'Ibagué', 'email' => 'v@vetab.com' ), $cv );
$wpdb->update( $pt, array( 'issues' => json_encode( array( array( 'code' => 'sin_web', 'data' => array() ) ) ), 'status' => 'escaneado' ), array( 'id' => $pa ) );
$pp = olzp_get_prospect( $pa );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), olzp_default_templates() );
$m1 = olzp_compose( $pp, 1 );
ok( 'sin_web:a' === $m1[2], 'A/B: el primero es A' );
ok( false !== strpos( $m1[1], 'En salud, los pacientes comparan' ) && false === strpos( $m1[1], "\n\n\n" ), 'párrafo según el rubro (veterinaria → salud)' );
$wpdb->insert( $qt, array( 'prospect_id' => $pa, 'step' => 1, 'subject' => $m1[0], 'body' => $m1[1], 'variant' => 'sin_web:a', 'status' => 'enviado', 'sent_at' => olzp_now(), 'created_at' => olzp_now() ) );
$m2 = olzp_compose( $pp, 1 );
ok( 'sin_web:b' === $m2[2] && 0 === strpos( $m2[0], '¿Cómo lo encuentran sus clientes en Google' ), 'A/B: luego B: ' . $m2[0] );
for ( $i = 0; $i < 31; $i++ ) {
	$wpdb->insert( $qt, array( 'prospect_id' => $pa, 'step' => 1, 'subject' => 'a', 'body' => 'b', 'variant' => 'sin_web:a', 'status' => 'enviado', 'sent_at' => olzp_now(), 'opened_at' => $i < 5 ? olzp_now() : null, 'created_at' => olzp_now() ) );
	$wpdb->insert( $qt, array( 'prospect_id' => $pa, 'step' => 1, 'subject' => 'a', 'body' => 'b', 'variant' => 'sin_web:b', 'status' => 'enviado', 'sent_at' => olzp_now(), 'opened_at' => $i < 15 ? olzp_now() : null, 'created_at' => olzp_now() ) );
}
$st = olzp_ab_stats_type( 'sin_web' );
ok( $st['b']['rate'] > $st['a']['rate'] && 'b' === olzp_ab_pick( 'sin_web' ), 'A/B: con 30+ de cada uno gana el que más se abre (B)' );
$wpdb->query( "DELETE FROM $qt WHERE prospect_id = $pa" );
$GLOBALS['olzp_settings_override']['sin_web_subject_b'] = '';
ok( '' === olzp_compose( $pp, 1 )[2], 'sin asunto B no hay prueba' );
unset( $GLOBALS['olzp_settings_override'] );
// Plantillas viejas sin editar se actualizan; editadas no.
$sv = get_option( 'olzp_settings' );
$old_body = "Hola, equipo de {nombre}:\n\nSoy {remitente}, de OLZ Media, un estudio de desarrollo web. Buscando {rubro_lc} en {ciudad} encontré su negocio en Google Maps{con_resenas} y noté que todavía no tiene página web propia.\n\nHoy casi todos buscan en el celular antes de llamar o visitar un negocio. Sin una web, esa búsqueda termina muchas veces en la competencia.\n\nLe preparé sin costo una muestra de cómo podría verse su web y lo que está dejando pasar:\n\n{auditoria}\n\nSi le interesa, le respondo cualquier duda por aquí o por WhatsApp. Sin compromiso.\n\nSaludos,\n{firma}";
$sv['sin_web_body'] = $old_body; $sv['problemas_body'] = 'Mi texto propio {nombre}';
update_option( 'olzp_settings', $sv );
olzp_upgrade_templates_v3();
$sv = get_option( 'olzp_settings' );
ok( false !== strpos( $sv['sin_web_body'], '{parrafo_rubro}' ) && 'Mi texto propio {nombre}' === $sv['problemas_body'], 'actualiza solo las plantillas que no editaste' );

// --- Miniatura en el correo ---
$sh = array_merge( $pp, array( 'domain' => 'vetab.com', 'audit' => json_encode( array( 'shot_pc_url' => 'https://olzmedia.com/wp-content/uploads/olzp-auditorias/x-pc.jpg' ) ) ) );
$html = olzp_render_email( "Hola\n\nhttps://olzmedia.com/auditoria/x/\n\nChao", $sh, array_merge( olzp_get_settings(), array( 'mail_shot' => 1 ) ) );
ok( false !== strpos( $html, 'x-pc.jpg' ) && false !== strpos( $html, 'Así se ve hoy vetab.com' ), 'correo con miniatura de su web' );
$html = olzp_render_email( "Hola\n\nhttps://olzmedia.com/auditoria/x/", $sh, array_merge( olzp_get_settings(), array( 'mail_shot' => 0 ) ) );
ok( false === strpos( $html, 'x-pc.jpg' ), 'se puede apagar' );

// --- Dominio: SPF / DKIM / DMARC ---
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'from_email' => 'info@olzmedia.com', 'smtp_enabled' => 1, 'smtp_host' => 'smtp-relay.brevo.com' ) );
$GLOBALS['_txt'] = array( 'olzmedia.com' => array( 'v=spf1 +a +mx include:spf.host.com ~all' ), 'default._domainkey.olzmedia.com' => array( 'v=DKIM1; k=rsa; p=MIGf' ) );
$dh = olzp_domain_health( true );
ok( 'olzmedia.com' === $dh['domain'] && 'warn' === $dh['checks']['spf'][0] && false !== strpos( $dh['checks']['spf'][2], 'include:spf.brevo.com' ), 'SPF existe pero falta Brevo' );
ok( 'ok' === $dh['checks']['dkim'][0] && 'warn' === $dh['checks']['dmarc'][0], 'DKIM bien, DMARC falta' );
$GLOBALS['_txt']['olzmedia.com'] = array( 'v=spf1 +mx include:spf.brevo.com ~all' );
$GLOBALS['_txt']['_dmarc.olzmedia.com'] = array( 'v=DMARC1; p=none' );
$dh = olzp_domain_health( true );
ok( 'ok' === $dh['checks']['spf'][0] && 'ok' === $dh['checks']['dmarc'][0], 'todo en verde' );
// SMTP
$pm = new class { public $Host; public $Port; public $SMTPAuth; public $Username; public $Password; public $SMTPSecure; public $Timeout; public $smtp = false; function isSMTP() { $this->smtp = true; } };
$GLOBALS['olzp_settings_override'] = array_merge( $GLOBALS['olzp_settings_override'], array( 'smtp_port' => 587, 'smtp_secure' => 'tls', 'smtp_user' => 'u@brevo', 'smtp_pass' => 'k' ) );
olzp_smtp_apply( $pm );
ok( $pm->smtp && 'smtp-relay.brevo.com' === $pm->Host && 587 === $pm->Port && $pm->SMTPAuth && 'tls' === $pm->SMTPSecure, 'envía por Brevo' );
$pm2 = new class { public $smtp = false; function isSMTP() { $this->smtp = true; } };
$GLOBALS['olzp_settings_override']['smtp_enabled'] = 0;
olzp_smtp_apply( $pm2 );
ok( ! $pm2->smtp, 'sin servicio: usa el correo del hosting' );
unset( $GLOBALS['olzp_settings_override'] );

// --- Ventas ---
list( $pv ) = olzp_upsert_prospect( array( 'dedupe_key' => 'v196', 'name' => 'Venta SA', 'email' => 'v@venta.com' ), 0 );
$wpdb->update( $pt, array( 'status' => 'respondio' ), array( 'id' => $pv ) );
$wpdb->insert( $qt, array( 'prospect_id' => $pv, 'step' => 2, 'subject' => 's', 'body' => 'b', 'status' => 'aprobado', 'created_at' => olzp_now() ) );
olzp_sales_move( $pv, 'propuesta', '1.500.000' );
$p = olzp_get_prospect( $pv );
ok( 'propuesta' === $p['status'] && 1500000 == $p['deal_value'], 'ventas: propuesta con valor 1.500.000' );
olzp_sales_move( $pv, '', '350,50' );
ok( 350.5 == olzp_get_prospect( $pv )['deal_value'], 'ventas: valor con decimales' );
olzp_sales_move( $pv, 'cliente', null );
$b = olzp_sales_board();
ok( in_array( (string) $pv, array_map( 'strval', wp_list_pluck( $b['cliente']['rows'], 'id' ) ), true ) && 350.5 == $b['cliente']['sum'], 'ventas: tablero con clientes y total' );
ok( isset( $b['llamar'] ) && count( $b['llamar']['rows'] ) >= 1, 'ventas: columna «Por llamar» con los interesados' );

// --- WhatsApp desde el teléfono ---
ok( '573001234567' === olzp_wa_digits( '300 123 4567', 'Colombia' ) && '584141234567' === olzp_wa_digits( '0414-1234567', 'Venezuela' ) && '5072695922' === olzp_wa_digits( '269-5922', 'Panamá' ), 'números con código de país' );
require_once OLZP_SRC . '/includes/mobile-bridge.php';
$key = str_repeat( 'f', 64 ); update_option( 'olzp_mobile_key_hash', hash( 'sha256', $key ) );
$wpdb->query( "UPDATE $pt SET status = 'descartado' WHERE status IN ('sin_contacto','correo_invalido')" );
list( $pw ) = olzp_upsert_prospect( array( 'dedupe_key' => 'wa196', 'name' => 'Peluquería WA', 'phone' => '300 999 8877', 'country' => 'Colombia', 'city' => 'Ibagué' ), 0 );
$wpdb->query( "UPDATE $pt SET status = 'sin_contacto', enriched_at = '" . olzp_now() . "', issues = '[{\"code\":\"sin_web\",\"data\":[]}]' WHERE id = $pw" );
$GLOBALS['olzp_settings_override'] = array_merge( olzp_get_settings(), array( 'wa_daily' => 30 ) );
$r = olzp_mobile_whatsapp( new FakeReq( array(), $key ) );
$it = $r['items'][0];
ok( 1 === count( $r['items'] ) && $pw === $it['id'] && 0 === strpos( $it['link'], 'https://wa.me/573009998877?text=' ), 'lista de WhatsApp con el número completo: ' . substr( $it['link'], 0, 40 ) );
ok( false !== strpos( urldecode( $it['link'] ), '/auditoria/' ) || false !== strpos( urldecode( $it['link'] ), 'olzp_auditoria' ), 'el mensaje lleva el enlace a su diagnóstico' );
ok( olzp_get_prospect( $pw )['audit_slug'], 'crea su diagnóstico si no lo tenía' );
olzp_mobile_whatsapp_done( new FakeReq( array( 'id' => $pw, 'result' => 'enviado' ), $key ) );
ok( 'contactado' === olzp_get_prospect( $pw )['status'] && 1 === olzp_wa_sent_today(), 'marcar enviado: Contactado y cuenta para hoy' );
ok( 0 === count( olzp_mobile_whatsapp( new FakeReq( array(), $key ) )['items'] ), 'ya no vuelve a salir' );
list( $pw2 ) = olzp_upsert_prospect( array( 'dedupe_key' => 'wa196b', 'name' => 'Taller WA', 'phone' => '310 222 3344', 'country' => 'Colombia' ), 0 );
$wpdb->query( "UPDATE $pt SET status = 'sin_contacto', enriched_at = '" . olzp_now() . "' WHERE id = $pw2" );
olzp_mobile_whatsapp_done( new FakeReq( array( 'id' => $pw2, 'result' => 'saltar' ), $key ) );
ok( 0 === count( olzp_mobile_whatsapp( new FakeReq( array(), $key ) )['items'] ), 'saltar: no sale por 7 días' );
$GLOBALS['olzp_settings_override']['wa_daily'] = 1;
$wpdb->query( "DELETE FROM $ev WHERE prospect_id = $pw2" );
ok( 0 === count( olzp_mobile_whatsapp( new FakeReq( array(), $key ) )['items'] ), 'respeta el máximo de WhatsApp por día' );
unset( $GLOBALS['olzp_settings_override'] );
ok( olzp_mobile_whatsapp_done( new FakeReq( array( 'id' => $pw2, 'result' => 'otra' ), $key ) ) instanceof WP_Error, 'rechaza resultados inválidos' );
