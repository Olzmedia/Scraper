<?php
/**
 * Importar y exportar prospectos en Excel (.xlsx) y CSV, sin librerías externas.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_xlsx_available' ) ) {
	function olzp_xlsx_available() {
		return class_exists( 'ZipArchive' );
	}
}

if ( ! function_exists( 'olzp_col_letter' ) ) {
	function olzp_col_letter( $i ) {
		$s = '';
		$i = (int) $i + 1;
		while ( $i > 0 ) {
			$m = ( $i - 1 ) % 26;
			$s = chr( 65 + $m ) . $s;
			$i = (int) ( ( $i - $m - 1 ) / 26 );
		}
		return $s;
	}
}

if ( ! function_exists( 'olzp_col_index' ) ) {
	function olzp_col_index( $letters ) {
		$n = 0;
		foreach ( str_split( strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $letters ) ) ) as $ch ) {
			$n = $n * 26 + ( ord( $ch ) - 64 );
		}
		return $n - 1;
	}
}

if ( ! function_exists( 'olzp_xml' ) ) {
	function olzp_xml( $s ) {
		$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $s );
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}

if ( ! function_exists( 'olzp_xlsx_write' ) ) {
	/**
	 * Escribe un .xlsx de una hoja con encabezado en negrita, filtro y fila congelada.
	 */
	function olzp_xlsx_write( $file, $headers, $rows, $sheet = 'Prospectos' ) {
		if ( ! olzp_xlsx_available() ) {
			return false;
		}
		$widths = array();
		foreach ( $headers as $i => $h ) {
			$widths[ $i ] = max( 8, function_exists( 'mb_strlen' ) ? mb_strlen( $h ) + 2 : strlen( $h ) + 2 );
		}
		$xml_rows = '';
		$all      = array_merge( array( $headers ), $rows );
		foreach ( $all as $r => $row ) {
			$xml_rows .= '<row r="' . ( $r + 1 ) . '">';
			foreach ( array_values( $row ) as $c => $val ) {
				$ref = olzp_col_letter( $c ) . ( $r + 1 );
				$st  = 0 === $r ? ' s="1"' : '';
				if ( null === $val || '' === $val ) {
					continue;
				}
				if ( $r > 0 && ( is_int( $val ) || is_float( $val ) ) ) {
					$xml_rows .= '<c r="' . $ref . '"' . $st . '><v>' . $val . '</v></c>';
				} else {
					$xml_rows .= '<c r="' . $ref . '" t="inlineStr"' . $st . '><is><t xml:space="preserve">' . olzp_xml( $val ) . '</t></is></c>';
				}
				$len            = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $val ) : strlen( (string) $val );
				$widths[ $c ] = min( 60, max( isset( $widths[ $c ] ) ? $widths[ $c ] : 8, $len + 2 ) );
			}
			$xml_rows .= '</row>';
		}
		$cols = '<cols>';
		foreach ( $widths as $i => $w ) {
			$cols .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $w . '" customWidth="1"/>';
		}
		$cols    .= '</cols>';
		$last     = olzp_col_letter( max( 0, count( $headers ) - 1 ) ) . max( 1, count( $all ) );
		$sheetxml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
			. $cols . '<sheetData>' . $xml_rows . '</sheetData>'
			. '<autoFilter ref="A1:' . $last . '"/></worksheet>';

		$zip = new ZipArchive();
		if ( true !== $zip->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return false;
		}
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>' );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . olzp_xml( substr( $sheet, 0, 31 ) ) . '" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . olzp_xml( substr( $sheet, 0, 31 ) ) . '\'!$A$1:$' . preg_replace( '/\d+/', '', $last ) . '$' . preg_replace( '/\D+/', '', $last ) . '</definedName></definedNames></workbook>' );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheetxml );
		return $zip->close();
	}
}

if ( ! function_exists( 'olzp_xlsx_cell_value' ) ) {
	function olzp_xlsx_cell_value( $v ) {
		$v = (string) $v;
		if ( preg_match( '/^-?\d+(\.\d+)?E\+?\d+$/i', $v ) ) {
			$f = (float) $v;
			if ( floor( $f ) === $f && abs( $f ) < 1e15 ) {
				return number_format( $f, 0, '', '' );
			}
		}
		if ( preg_match( '/^-?\d+\.\d{10,}$/', $v ) ) {
			$v = rtrim( rtrim( number_format( (float) $v, 6, '.', '' ), '0' ), '.' );
		}
		return $v;
	}
}

if ( ! function_exists( 'olzp_xlsx_read' ) ) {
	/**
	 * Lee la primera hoja de un .xlsx. Devuelve filas (arreglos de texto) o WP_Error.
	 */
	function olzp_xlsx_read( $file, $max = 20000 ) {
		if ( ! olzp_xlsx_available() ) {
			return new WP_Error( 'olzp_nozip', 'Tu servidor no tiene la extensión ZipArchive: sube el archivo como CSV.' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return new WP_Error( 'olzp_xlsx', 'No se pudo abrir el archivo Excel.' );
		}
		$shared = array();
		$ss     = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( false !== $ss ) {
			$sx = @simplexml_load_string( $ss, 'SimpleXMLElement', LIBXML_NONET );
			if ( $sx ) {
				foreach ( $sx->si as $si ) {
					$txt = '';
					if ( isset( $si->t ) ) {
						$txt = (string) $si->t;
					}
					foreach ( $si->r as $run ) {
						$txt .= (string) $run->t;
					}
					$shared[] = $txt;
				}
			}
		}
		$path = 'xl/worksheets/sheet1.xml';
		$wb   = $zip->getFromName( 'xl/workbook.xml' );
		$rels = $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
		if ( false !== $wb && false !== $rels ) {
			$wx = @simplexml_load_string( $wb, 'SimpleXMLElement', LIBXML_NONET );
			$rx = @simplexml_load_string( $rels, 'SimpleXMLElement', LIBXML_NONET );
			if ( $wx && $rx && isset( $wx->sheets->sheet[0] ) ) {
				$rid = (string) $wx->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )->id;
				foreach ( $rx->Relationship as $rel ) {
					if ( (string) $rel['Id'] === $rid ) {
						$target = ltrim( (string) $rel['Target'], '/' );
						$path   = 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
					}
				}
			}
		}
		$sheet = $zip->getFromName( $path );
		$zip->close();
		if ( false === $sheet ) {
			return new WP_Error( 'olzp_xlsx', 'El Excel no tiene hojas legibles.' );
		}
		$sx = @simplexml_load_string( $sheet, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT );
		if ( ! $sx || ! isset( $sx->sheetData ) ) {
			return new WP_Error( 'olzp_xlsx', 'No se pudo leer la hoja del Excel.' );
		}
		$out = array();
		foreach ( $sx->sheetData->row as $row ) {
			$cells = array();
			$next  = 0;
			foreach ( $row->c as $c ) {
				$idx  = isset( $c['r'] ) ? olzp_col_index( (string) $c['r'] ) : $next;
				$next = $idx + 1;
				$t    = (string) $c['t'];
				if ( 's' === $t ) {
					$val = isset( $shared[ (int) $c->v ] ) ? $shared[ (int) $c->v ] : '';
				} elseif ( 'inlineStr' === $t ) {
					$val = (string) $c->is->t;
					foreach ( $c->is->r as $run ) {
						$val .= (string) $run->t;
					}
				} elseif ( 'b' === $t ) {
					$val = '1' === (string) $c->v ? 'VERDADERO' : 'FALSO';
				} else {
					$val = olzp_xlsx_cell_value( (string) $c->v );
				}
				$cells[ $idx ] = trim( $val );
			}
			if ( $cells ) {
				$line = array_fill( 0, max( array_keys( $cells ) ) + 1, '' );
				foreach ( $cells as $i => $v ) {
					$line[ $i ] = $v;
				}
				$out[] = $line;
			}
			if ( count( $out ) > $max ) {
				break;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_csv_read' ) ) {
	function olzp_csv_read( $file, $max = 20000 ) {
		$raw = file_get_contents( $file );
		if ( false === $raw ) {
			return new WP_Error( 'olzp_csv', 'No se pudo leer el archivo.' );
		}
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}
		$first = strtok( $raw, "\n" );
		$delim = ',';
		$best  = 0;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$n = substr_count( (string) $first, $d );
			if ( $n > $best ) {
				$best  = $n;
				$delim = $d;
			}
		}
		$fh = fopen( 'php://temp', 'w+' );
		fwrite( $fh, $raw );
		rewind( $fh );
		$out = array();
		while ( false !== ( $row = fgetcsv( $fh, 0, $delim, '"', '\\' ) ) ) {
			if ( array( null ) === $row ) {
				continue;
			}
			$out[] = array_map( 'trim', array_map( 'strval', $row ) );
			if ( count( $out ) > $max ) {
				break;
			}
		}
		fclose( $fh );
		return $out;
	}
}

if ( ! function_exists( 'olzp_read_table' ) ) {
	function olzp_read_table( $file, $name ) {
		$ext = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		if ( 'xlsx' === $ext ) {
			return olzp_xlsx_read( $file );
		}
		if ( in_array( $ext, array( 'csv', 'txt', 'tsv' ), true ) ) {
			return olzp_csv_read( $file );
		}
		return new WP_Error( 'olzp_ext', 'Formato no soportado. Usa .xlsx o .csv (en Excel: Guardar como → CSV UTF-8).' );
	}
}

if ( ! function_exists( 'olzp_import_aliases' ) ) {
	function olzp_import_aliases() {
		return array(
			'id'       => array( 'id', 'id olz', 'codigo olz' ),
			'name'     => array( 'negocio', 'nombre', 'empresa', 'name', 'business', 'razon social', 'title', 'titulo', 'nombre del negocio', 'cliente' ),
			'category' => array( 'categoria', 'rubro', 'tipo', 'category', 'sector', 'actividad' ),
			'email'    => array( 'correo', 'email', 'e mail', 'mail', 'correo electronico', 'emails', 'correos' ),
			'phone'    => array( 'telefono', 'celular', 'whatsapp', 'phone', 'movil', 'tel', 'telefonos', 'phone number', 'numero' ),
			'website'  => array( 'web', 'sitio', 'website', 'pagina', 'url', 'sitio web', 'pagina web', 'site' ),
			'city'     => array( 'ciudad', 'city', 'municipio', 'localidad' ),
			'country'  => array( 'pais', 'country' ),
			'address'  => array( 'direccion', 'address', 'ubicacion' ),
			'status'   => array( 'estado', 'status', 'etapa' ),
			'notes'    => array( 'notas', 'notes', 'observaciones', 'comentarios', 'nota' ),
			'reviews'  => array( 'resenas', 'reviews', 'opiniones', 'numero de resenas' ),
			'rating'   => array( 'calificacion', 'rating', 'estrellas', 'puntuacion' ),
		);
	}
}

if ( ! function_exists( 'olzp_import_map_headers' ) ) {
	/**
	 * Detecta qué columna es cada dato. Devuelve [índice => campo].
	 */
	function olzp_import_map_headers( $headers ) {
		$aliases = olzp_import_aliases();
		$map     = array();
		$used    = array();
		foreach ( $headers as $i => $h ) {
			$n = olzp_norm_text( $h );
			if ( '' === $n ) {
				continue;
			}
			foreach ( $aliases as $field => $list ) {
				if ( isset( $used[ $field ] ) ) {
					continue;
				}
				if ( in_array( $n, $list, true ) ) {
					$map[ $i ]      = $field;
					$used[ $field ] = true;
					break;
				}
			}
		}
		foreach ( $headers as $i => $h ) {
			if ( isset( $map[ $i ] ) ) {
				continue;
			}
			$n = olzp_norm_text( $h );
			foreach ( $aliases as $field => $list ) {
				if ( isset( $used[ $field ] ) || 'id' === $field ) {
					continue;
				}
				foreach ( $list as $alias ) {
					if ( strlen( $alias ) >= 4 && false !== strpos( ' ' . $n . ' ', ' ' . $alias . ' ' ) ) {
						$map[ $i ]      = $field;
						$used[ $field ] = true;
						break 2;
					}
				}
			}
		}
		ksort( $map );
		return $map;
	}
}

if ( ! function_exists( 'olzp_status_from_label' ) ) {
	function olzp_status_from_label( $value ) {
		$n = olzp_norm_text( $value );
		if ( '' === $n ) {
			return '';
		}
		foreach ( olzp_status_labels() as $k => $l ) {
			if ( $n === olzp_norm_text( $k ) || $n === olzp_norm_text( $l ) ) {
				return $k;
			}
		}
		$extra = array( 'clientes' => 'cliente', 'ganado' => 'cliente', 'vendido' => 'cliente', 'no contactar' => 'baja', 'no interesado' => 'descartado', 'perdido' => 'descartado', 'interesado' => 'respondio' );
		return isset( $extra[ $n ] ) ? $extra[ $n ] : '';
	}
}

if ( ! function_exists( 'olzp_import_rows' ) ) {
	/**
	 * Importa filas. $opts: campaign_id, update (bool), as ('' | 'cliente' | 'descartado').
	 * Devuelve estadísticas y columnas detectadas.
	 */
	function olzp_import_rows( $rows, $opts = array() ) {
		$opts  = array_merge( array( 'campaign_id' => 0, 'update' => true, 'as' => '' ), $opts );
		$stats = array( 'nuevos' => 0, 'actualizados' => 0, 'duplicados' => 0, 'omitidos' => 0, 'columnas' => array() );
		$head  = null;
		while ( $rows && null === $head ) {
			$cand = array_shift( $rows );
			if ( count( array_filter( $cand, 'strlen' ) ) >= 1 ) {
				$head = $cand;
			}
		}
		if ( null === $head ) {
			return $stats;
		}
		$map = olzp_import_map_headers( $head );
		foreach ( $map as $i => $f ) {
			$stats['columnas'][ $f ] = $head[ $i ];
		}
		if ( ! array_intersect( array( 'name', 'email', 'phone', 'website', 'id' ), $map ) ) {
			$stats['error'] = 'No encontré columnas reconocibles (Negocio, Correo, Teléfono, Web…).';
			return $stats;
		}
		foreach ( $rows as $row ) {
			$d = array();
			foreach ( $map as $i => $f ) {
				$d[ $f ] = isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
			}
			if ( '' === implode( '', $d ) ) {
				continue;
			}
			if ( ! empty( $d['email'] ) ) {
				$found      = olzp_extract_emails( $d['email'] );
				$d['email'] = $found ? $found[0] : '';
			}
			if ( ! empty( $d['website'] ) && ! preg_match( '#^https?://#i', $d['website'] ) && false !== strpos( $d['website'], '.' ) ) {
				$d['website'] = 'https://' . $d['website'];
			}
			$status = isset( $d['status'] ) ? olzp_status_from_label( $d['status'] ) : '';
			if ( $opts['as'] ) {
				$status = $opts['as'];
			}

			$existing = ( ! empty( $d['id'] ) && $opts['update'] ) ? olzp_get_prospect( (int) $d['id'] ) : null;
			if ( $existing ) {
				$upd = array();
				foreach ( array( 'name', 'category', 'email', 'phone', 'website', 'city', 'country', 'address', 'notes' ) as $f ) {
					if ( isset( $d[ $f ] ) && '' !== $d[ $f ] && (string) $existing[ $f ] !== $d[ $f ] ) {
						$upd[ $f ] = substr( $d[ $f ], 0, 250 );
					}
				}
				if ( isset( $upd['website'] ) ) {
					$upd['domain'] = olzp_normalize_domain( $upd['website'] );
				}
				if ( $upd ) {
					olzp_update_prospect( $existing['id'], $upd );
				}
				if ( $status && $status !== $existing['status'] ) {
					olzp_import_apply_status( (int) $existing['id'], $status );
				}
				if ( $upd || ( $status && $status !== $existing['status'] ) ) {
					$stats['actualizados']++;
				} else {
					$stats['omitidos']++;
				}
				continue;
			}

			if ( empty( $d['name'] ) && empty( $d['email'] ) && empty( $d['phone'] ) ) {
				$stats['omitidos']++;
				continue;
			}
			$key  = 'import:' . md5( olzp_norm_text( isset( $d['name'] ) ? $d['name'] : '' ) . '|' . olzp_normalize_phone( isset( $d['phone'] ) ? $d['phone'] : '' ) . '|' . ( isset( $d['email'] ) ? $d['email'] : '' ) . '|' . olzp_normalize_domain( isset( $d['website'] ) ? $d['website'] : '' ) );
			$item = array(
				'dedupe_key' => $key,
				'source'     => 'import',
				'name'       => ! empty( $d['name'] ) ? $d['name'] : ( ! empty( $d['email'] ) ? strtok( $d['email'], '@' ) : $d['phone'] ),
				'category'   => isset( $d['category'] ) ? $d['category'] : '',
				'address'    => isset( $d['address'] ) ? $d['address'] : '',
				'city'       => isset( $d['city'] ) ? $d['city'] : '',
				'country'    => isset( $d['country'] ) ? $d['country'] : '',
				'phone'      => isset( $d['phone'] ) ? $d['phone'] : '',
				'website'    => isset( $d['website'] ) ? $d['website'] : '',
				'email'      => isset( $d['email'] ) ? $d['email'] : '',
				'reviews'    => isset( $d['reviews'] ) ? (int) preg_replace( '/\D/', '', $d['reviews'] ) : 0,
				'rating'     => isset( $d['rating'] ) && is_numeric( str_replace( ',', '.', $d['rating'] ) ) ? (float) str_replace( ',', '.', $d['rating'] ) : null,
			);
			list( $pid, $is_new ) = olzp_upsert_prospect( $item, (int) $opts['campaign_id'] );
			if ( ! $pid ) {
				$stats['omitidos']++;
				continue;
			}
			if ( ! empty( $d['notes'] ) ) {
				olzp_update_prospect( $pid, array( 'notes' => substr( $d['notes'], 0, 2000 ) ) );
			}
			if ( $status ) {
				olzp_import_apply_status( $pid, $status );
			}
			$stats[ $is_new ? 'nuevos' : 'duplicados' ]++;
		}
		olzp_log( sprintf( 'Importación: %d nuevos, %d actualizados, %d duplicados, %d omitidos.', $stats['nuevos'], $stats['actualizados'], $stats['duplicados'], $stats['omitidos'] ) );
		return $stats;
	}
}

if ( ! function_exists( 'olzp_import_apply_status' ) ) {
	function olzp_import_apply_status( $id, $status ) {
		if ( in_array( $status, array( 'cliente', 'descartado', 'baja', 'respondio', 'rebote' ), true ) ) {
			olzp_stop_prospect( $id, $status );
		} elseif ( in_array( $status, array( 'nuevo' ), true ) ) {
			olzp_update_prospect( $id, array( 'status' => 'nuevo' ) );
		}
	}
}

if ( ! function_exists( 'olzp_export_headers' ) ) {
	function olzp_export_headers() {
		return array( 'ID', 'Negocio', 'Categoría', 'Ciudad', 'País', 'Dirección', 'Teléfono', 'Correo', 'Web', 'Redes', 'Reseñas', 'Calificación', 'Puntaje', 'Problemas', 'Auditoría', 'Vistas auditoría', 'Estado', 'Notas', 'Fuente', 'Agregado', 'Contactado', 'WhatsApp' );
	}
}

if ( ! function_exists( 'olzp_export_row' ) ) {
	function olzp_export_row( $r ) {
		$labels = olzp_status_labels();
		$links  = json_decode( (string) ( isset( $r['links'] ) ? $r['links'] : '' ), true );
		$probs  = array_map( 'olzp_issue_text', olzp_decode_issues( $r['issues'] ) );
		return array(
			(int) $r['id'],
			$r['name'],
			$r['category'],
			$r['city'],
			$r['country'],
			(string) $r['address'],
			$r['phone'],
			$r['email'],
			$r['website'],
			is_array( $links ) ? implode( ' ', $links ) : '',
			(int) $r['reviews'],
			null !== $r['rating'] && '' !== $r['rating'] ? (float) $r['rating'] : '',
			(int) $r['score'],
			implode( ' | ', $probs ),
			! empty( $r['audit_at'] ) ? olzp_audit_url( $r ) : '',
			(int) ( isset( $r['audit_views'] ) ? $r['audit_views'] : 0 ),
			isset( $labels[ $r['status'] ] ) ? $labels[ $r['status'] ] : $r['status'],
			(string) $r['notes'],
			$r['source'],
			substr( (string) $r['created_at'], 0, 10 ),
			substr( (string) $r['contacted_at'], 0, 10 ),
			$r['phone'] ? olzp_wa_link( $r['phone'], 'Hola, ' . $r['name'] . '.' ) : '',
		);
	}
}

if ( ! function_exists( 'olzp_csv_safe' ) ) {
	function olzp_csv_safe( $cell ) {
		return is_string( $cell ) && preg_match( '/^(=|@|[+\-](?![\d\s(]))/', $cell ) ? "'" . $cell : $cell;
	}
}
