<?php
// Revisión final: contraseñas ocultas y plantilla sin repetir.
$raw = "hola@olz.co | Clave#1 | 50 | smtp.h.com | 465\nequipo@olz.co | | 30";
$mask = olzp_mailboxes_masked( $raw );
ok( false === strpos( $mask, 'Clave#1' ) && false !== strpos( $mask, 'hola@olz.co | ******** | 50' ) && false !== strpos( $mask, 'equipo@olz.co |  | 30' ), 'Ajustes no muestra las contraseñas' );
ok( $raw === str_replace( ' |  | ', ' | | ', olzp_mailboxes_unmask( $mask, $raw ) ), 'al guardar sin tocar, se conservan las contraseñas' );
ok( false !== strpos( olzp_mailboxes_unmask( "hola@olz.co | Nueva2 | 50", $raw ), 'Nueva2' ), 'si escribes una nueva, se cambia' );
ok( false !== strpos( olzp_mailboxes_unmask( "nuevo@olz.co | ******** | 50", $raw ), 'nuevo@olz.co |  | 50' ), 'correo nuevo con ******** no inventa contraseña' );
$t = olzp_default_templates();
ok( false === strpos( $t['problemas_body'], 'con la captura de su web y la nota que le da Google' ) && false !== strpos( $t['problemas_body'], 'cómo está frente a su competencia' ), 'plantilla: no repite lo que ya se ve en el correo' );
$st = get_option( 'olzp_settings', array() );
$old = "Hola, equipo de {nombre}:\n\nSoy {remitente}, de OLZ Media. Revisé {web} como lo haría un cliente desde el celular y encontré esto:\n\n{problemas}\n\nSon detalles que hacen que Google la muestre menos y que algunos visitantes se vayan antes de contactarlos. {parrafo_rubro} Le dejo el diagnóstico completo, con la captura de su web y la nota que le da Google:\n\n{auditoria}\n\nSi quiere, lo revisamos juntos en una llamada de 15 minutos. Sin compromiso.\n\nSaludos,\n{firma}";
update_option( 'olzp_settings', array_merge( is_array( $st ) ? $st : array(), array( 'problemas_body' => $old, 'caida_body' => 'Mi texto' ) ) );
olzp_upgrade_templates_v4();
$nn = get_option( 'olzp_settings' );
ok( $t['problemas_body'] === $nn['problemas_body'] && 'Mi texto' === $nn['caida_body'], 'actualiza la plantilla sin editar y respeta la que editaste' );
update_option( 'olzp_settings', $st );
