<?php
// 1.4: diseño de correos estilo OLZ, textos nuevos, migración y datos de olzmedia-site.
global $wpdb;
$saved_backup = $GLOBALS['_opts']['olzp_settings'];

// Migración: solo cambia plantillas que nunca se editaron.
$GLOBALS['_opts']['olzp_settings'] = array(
	'sin_web_body'  => str_replace( "\n", "\r\n", "Hola, equipo de {nombre}:\n\nEncontré su negocio en Google Maps y vi que no tiene página web propia. Hoy la mayoría de personas en {ciudad} busca en el celular antes de visitar un negocio, y sin web muchas de esas visitas terminan en la competencia.\n\nLe preparé un diagnóstico con una idea de cómo podría verse su web:\n{auditoria}\n\nEn OLZ Media hacemos webs rápidas, adaptadas a celular y conectadas a WhatsApp. Si le interesa, le preparo una propuesta sin compromiso.\n\nSaludos,\n{firma}" ),
	'problemas_body' => 'Mi texto propio {nombre}',
	'google_key' => 'K',
);
ok( 1 === olzp_upgrade_templates(), 'migra 1 plantilla sin editar' );
$m = get_option( 'olzp_settings' );
ok( false !== strpos( $m['sin_web_body'], 'Soy {remitente}, de OLZ Media' ) && 'Mi texto propio {nombre}' === $m['problemas_body'] && 'K' === $m['google_key'], 'respeta las plantillas editadas y los demás ajustes' );

// Datos heredados de olzmedia-site
$GLOBALS['_opts']['olzp_settings'] = array( 'cta_whatsapp' => '' );
$GLOBALS['_opts']['olz_site_settings'] = array( 'whatsapp' => '573001830541', 'email' => 'info@olzmedia.com', 'psi_key' => 'PSI', 'tg_token' => '1:A', 'tg_chat' => '9' );
$s = olzp_get_settings();
ok( '573001830541' === $s['cta_whatsapp'] && 'info@olzmedia.com' === $s['reply_to'] && 'PSI' === $s['psi_key'] && '1:A' === $s['tg_token'] && 'https://olzmedia.com/' === $s['site_url'], 'toma WhatsApp, correo, PageSpeed y Telegram de olzmedia-site' );
$GLOBALS['_opts']['olzp_settings'] = array( 'cta_whatsapp' => '+57 311 222 3333' );
ok( '+57 311 222 3333' === olzp_get_settings()['cta_whatsapp'], 'lo configurado aquí tiene prioridad' );

// Colores
ok( '#07080C' === olzp_text_on( '#F6C200' ) && '#FFFFFF' === olzp_text_on( '#0A0B0F' ) && '#FFFFFF' === olzp_text_on( '#2B59C3' ), 'texto legible sobre cada color' );
ok( '#F6C200' === olzp_hex( 'javascript:x', '#F6C200' ) && '#ABC' === olzp_hex( '#abc', '#000' ), 'solo acepta colores hex' );

// Correo con diseño
$GLOBALS['_opts']['olzp_settings'] = array( 'from_email' => 'contacto@olzmedia.com', 'trust_clients' => 'Universo Import, <b>Colabella</b>', 'trust_line' => 'Más de 40 webs entregadas', 'sig_photo' => 'https://olzmedia.com/foto.jpg' );
$p = olzp_sample_prospect( 'caida' );
$p['token'] = str_repeat( 't', 24 );
$msg = olzp_compose( $p, 1 );
ok( false !== strpos( $msg[1], 'Soy Claudio Useche, de OLZ Media' ) && false === strpos( $msg[1], '{' ), 'texto nuevo sin variables sueltas' );
ok( false === strpos( $msg[1], "Saludos,\nClaudio Useche\nOLZ Media" ), 'con tarjeta de firma no repite la firma de texto' );
$html = olzp_render_email( $msg[1], $p, olzp_get_settings(), 'https://olzmedia.com/?olzp_open=5&k=x' );
foreach ( array( '#F6C200', '#F07820', '#E84040', '#2B59C3', '#00D4D4' ) as $c ) { ok( false !== strpos( $html, 'background:' . $c ), "franja y logo con el color $c" ); }
ok( false !== strpos( $html, '>olz<' ) && false !== strpos( $html, '>media<' ), 'logo olz.media en código' );
ok( preg_match( '#<a href="https://olzmedia.com/auditoria/ejemplo-caida/"[^>]*>Ver mi diagnóstico gratis &rarr;</a>#', $html ), 'el enlace del diagnóstico se vuelve botón' );
ok( false !== strpos( $html, '// Lo que encontramos' ) && false !== strpos( $html, 'background:#E84040;margin-top:7px' ), 'recuadro de problemas con punto rojo para lo grave' );
ok( false === strpos( $html, 'foto.jpg' ) && false !== strpos( $html, 'Claudio Useche <span style="color:rgba(232,236,239,.45)">· Fundador · Desarrollo web' ) && false !== strpos( $html, 'mailto:info@olzmedia.com' ), 'firma con nombre, cargo y contacto (sin foto)' );
ok( false === strpos( $html, 'Han confiado' ) && false === strpos( $html, 'Universo Import' ), 'sin bloque "Han confiado en nosotros"' );
ok( false !== strpos( $html, 'Le escribimos porque su negocio aparece públicamente en Google Maps' ) && false !== strpos( $html, 'olzp_baja=' ) && false !== strpos( $html, 'olzp_open=5' ), 'pie con motivo, baja y píxel' );
ok( false === strpos( $html, '<script' ), 'sin scripts en el correo' );
$plain = olzp_email_plain( $msg[1], $p, olzp_get_settings() );
ok( false !== strpos( $plain, 'Claudio Useche' ) && false !== strpos( $plain, 'No quiero recibir más correos: https://olzmedia.com/?olzp_baja=' ) && false === strpos( $plain, '<td' ), 'versión en texto plano' );

// Tema claro y marca propia
$GLOBALS['_opts']['olzp_settings'] = array( 'mail_theme' => 'claro', 'brand_name' => 'Mi <Marca>', 'brand_color' => '#2B59C3', 'sig_card' => 0, 'firma' => "Ana\nMi Marca" );
$msg2 = olzp_compose( olzp_sample_prospect( 'sin_web' ), 1 );
$h2   = olzp_render_email( $msg2[1], olzp_sample_prospect( 'sin_web' ), olzp_get_settings() );
ok( false !== strpos( $h2, 'Mi &lt;Marca&gt;' ) && false === strpos( $h2, '>olz<' ) && false !== strpos( $h2, 'color:#FFFFFF;text-decoration:none' ), 'marca propia, cabecera clara y botón con texto blanco sobre azul' );
ok( false !== strpos( $msg2[1], "Saludos,\nAna\nMi Marca" ), 'sin tarjeta usa la firma de texto' );

// Vista previa con ajustes sin guardar
$prev = olzp_email_preview( array_merge( olzp_get_settings(), array( 'cta_label' => 'Abrir mi informe', 'seg1_body' => "Hola {nombre}\n\n{auditoria}" ) ), 'seg1' );
ok( false !== strpos( $prev, 'Asunto: <span style="color:#F6C200">Re: Restaurante El Fogón: revisé su web' ) && false !== strpos( $prev, 'Abrir mi informe' ) && ! isset( $GLOBALS['olzp_settings_override'] ), 'vista previa usa lo que escribes sin guardarlo' );
ok( 'Mi <Marca>' === olzp_get_settings()['brand_name'], 'la vista previa no cambia los ajustes guardados' );
file_put_contents( __DIR__ . '/out-mail-preview.html', olzp_email_preview( array_merge( $saved_backup, array( 'from_email' => 'contacto@olzmedia.com' ) ), 'problemas' ) );

$GLOBALS['_opts']['olzp_settings'] = $saved_backup;
unset( $GLOBALS['_opts']['olz_site_settings'] );
