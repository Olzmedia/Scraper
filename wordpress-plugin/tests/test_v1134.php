<?php
// 1.13.4: datos del correo de olzmedia.com integrados.
$GLOBALS['_opts']['olzp_settings'] = array( 'smtp_preset' => 'brevo', 'smtp_user' => 'info@olzmedia.com', 'smtp_pass' => 'clave1', 'smtp_enabled' => 0 );
unset( $GLOBALS['olzp_settings_override'] );
$s = olzp_get_settings();
ok( 'info@olzmedia.com' === $s['from_email'] && 'premium345.web-hosting.com' === $s['imap_host'] && 993 === (int) $s['imap_port'] && 'info@olzmedia.com' === $s['imap_user'], 'remitente e IMAP de olzmedia.com por defecto' );
ok( 'hosting' === $s['smtp_preset'] && 'premium345.web-hosting.com' === $s['smtp_host'] && 465 === (int) $s['smtp_port'] && 'ssl' === $s['smtp_secure'], 'Brevo con usuario de olzmedia pasa al SMTP del hosting (465 SSL)' );
ok( 'clave1' === $s['imap_pass'], 'IMAP usa la misma clave de info@' );
$GLOBALS['_opts']['olzp_settings'] = array( 'smtp_preset' => 'brevo', 'smtp_user' => '8ab12@smtp-brevo.com', 'smtp_pass' => 'k', 'smtp_enabled' => 1, 'from_email' => 'hola@olzmedia.com' );
$s = olzp_get_settings();
ok( 'brevo' === $s['smtp_preset'] && 'hola@olzmedia.com' === $s['from_email'] && '' === $s['imap_pass'], 'respeta Brevo bien configurado y el remitente propio' );
$GLOBALS['_opts']['olzp_settings'] = array( 'mailboxes' => "hola@olzmedia.com | x1 | 40" );
$pm = new class() { public $Host, $Port, $SMTPAuth, $Username, $Password, $SMTPSecure, $Timeout; public function isSMTP() {} }; $mb = olzp_mailboxes(); olzp_mailbox_smtp( $pm, $mb[0] );
ok( 'premium345.web-hosting.com' === $pm->Host && 465 === $pm->Port && 'ssl' === $pm->SMTPSecure, 'buzones extra usan el servidor del hosting' );
$GLOBALS['_opts']['olzp_settings'] = array();
