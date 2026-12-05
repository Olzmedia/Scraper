<?php
// 1.4.2: firma estilo OLZ Media (logo, contacto y redes).
$bk = $GLOBALS['_opts']['olzp_settings'];
ok( '+57 300 183 0541' === olzp_format_phone( '573001830541' ) && '+507 6123 4567' === olzp_format_phone( '50761234567' ) && '+58 412 555 0101' === olzp_format_phone( '584125550101' ) && '+1 809 555 1234' === olzp_format_phone( '18095551234' ) && '' === olzp_format_phone( '123' ), 'formato de teléfonos por país' );
$GLOBALS['_opts']['olzp_settings'] = array( 'cta_whatsapp' => '573001830541', 'reply_to' => 'info@olzmedia.com', 'social_instagram' => 'https://instagram.com/olzmedia', 'social_linkedin' => 'https://www.linkedin.com/company/olzmedia', 'social_facebook' => 'javascript:alert(1)' );
$s = olzp_get_settings();
ok( array( array( 'Instagram', 'https://instagram.com/olzmedia' ), array( 'LinkedIn', 'https://www.linkedin.com/company/olzmedia' ) ) === olzp_social_links( $s ), 'redes configuradas (ignora enlaces no válidos)' );
$p    = olzp_sample_prospect( 'problemas' ); $p['token'] = str_repeat( 'z', 24 );
$m    = olzp_compose( $p, 1 );
$html = olzp_render_email( $m[1], $p, $s );
$sig  = substr( $html, strpos( $html, 'Saludos,' ) );
ok( substr_count( $html, '>olz<' ) === 2, 'logo OLZ en la cabecera y en la firma' );
ok( false !== strpos( $sig, '>+57 300 183 0541</a>' ) && false !== strpos( $sig, 'href="https://wa.me/573001830541"' ), 'WhatsApp con su número' );
ok( false !== strpos( $sig, '>olzmedia.com</a>' ) && false !== strpos( $sig, '>info@olzmedia.com</a>' ), 'web y correo' );
ok( false !== strpos( $sig, '>Instagram</a>' ) && false !== strpos( $sig, '>LinkedIn</a>' ) && false === strpos( $sig, 'javascript' ), 'redes sociales' );
ok( false === strpos( $html, 'olzp-firmas' ) && false === strpos( $html, 'Escríbeme por WhatsApp' ) && false === strpos( $html, 'Great Vibes' ), 'sin firma manuscrita ni botones extra' );
$plain = olzp_email_plain( $m[1], $p, $s );
ok( false !== strpos( $plain, 'WhatsApp +57 300 183 0541 · https://wa.me/573001830541' ) && false !== strpos( $plain, 'Instagram: https://instagram.com/olzmedia' ), 'texto plano con contacto y redes' );
$ap = olzp_sample_prospect( 'sin_web' ); $ap += array( 'score' => 60, 'scanned_at' => '2026-12-03', 'status' => 'escaneado', 'audit' => '{}', 'email' => '', 'contact_form' => '', 'audit_views' => 0 );
$ah = olzp_render_audit_page( $ap );
ok( false !== strpos( $ah, 'WhatsApp +57 300 183 0541' ) && false !== strpos( $ah, '>Instagram</a>' ) && false === strpos( $ah, 'Firma de' ), 'página de diagnóstico con WhatsApp y redes, sin firma manuscrita' );
file_put_contents( __DIR__ . '/out-audit-firma.html', $ah );
$GLOBALS['_opts']['olzp_settings'] = $bk;
