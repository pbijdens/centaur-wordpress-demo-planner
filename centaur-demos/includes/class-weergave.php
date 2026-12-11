<?php
/**
 * HTML voor de blokken en shortcodes "Komende demo's" en "Hulp gezocht".
 * Opbouw en teksten volgen de afbeeldingen uit de halplanning-app (FR-76, FR-77).
 */

defined( 'ABSPATH' ) || exit;

class Centaur_Demos_Weergave {
	const STANDAARD_WEKEN = 6;

	const DAGEN_KORT = array( 'zo', 'ma', 'di', 'wo', 'do', 'vr', 'za' );
	const MAANDEN    = array( 'jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec' );

	public static function blok( $soort, $attributen ) {
		$opties = self::opties( is_array( $attributen ) ? $attributen : array() );
		$klasse = 'centaur-demos centaur-demos--' . $soort;
		$extra  = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => $klasse ) ) : 'class="' . esc_attr( $klasse ) . '"';
		return self::html( $soort, $opties, $extra );
	}

	public static function shortcode( $soort, $atts, $tag ) {
		$atts = shortcode_atts(
			array(
				'weken'       => self::STANDAARD_WEKEN,
				'kop'         => 'ja',
				'begeleiders' => 'ja',
			),
			$atts,
			$tag
		);
		wp_enqueue_style( 'centaur-demos' );
		$opties = self::opties(
			array(
				'weken'           => $atts['weken'],
				'toonKop'         => self::ja( $atts['kop'] ),
				'toonBegeleiders' => self::ja( $atts['begeleiders'] ),
			)
		);
		return self::html( $soort, $opties, 'class="centaur-demos centaur-demos--' . esc_attr( $soort ) . '"' );
	}

	private static function opties( array $a ) {
		$weken = isset( $a['weken'] ) ? (int) $a['weken'] : self::STANDAARD_WEKEN;
		if ( $weken < 1 ) {
			$weken = self::STANDAARD_WEKEN;
		}
		return array(
			'weken'           => min( Centaur_Demos_Bron::MAX_WEKEN, $weken ),
			'toonKop'         => ! isset( $a['toonKop'] ) || (bool) $a['toonKop'],
			'toonBegeleiders' => ! isset( $a['toonBegeleiders'] ) || (bool) $a['toonBegeleiders'],
		);
	}

	private static function ja( $waarde ) {
		return ! in_array( strtolower( trim( (string) $waarde ) ), array( 'nee', 'no', 'false', '0', 'uit' ), true );
	}

	private static function html( $soort, array $opties, $wrapper ) {
		$hulp  = 'hulp' === $soort;
		$titel = $hulp ? 'Hulp gezocht' : 'Komende demo’s';

		$uit = '<div ' . $wrapper . '>';
		if ( $opties['toonKop'] ) {
			$uit .= '<h2 class="centaur-demos__kop">' . esc_html( $titel ) . '</h2>';
		}

		try {
			$gegevens = Centaur_Demos_Bron::gegevens();
		} catch ( Exception $e ) {
			return $uit . self::fout( $e->getMessage() ) . '</div>';
		}

		$tz  = Centaur_Demos_Bron::tijdzone();
		$van = Centaur_Demos_Bron::vandaag();
		$tot = $van->modify( '+' . ( $opties['weken'] * 7 ) . ' days' );

		$rijen = array();
		foreach ( $gegevens['demos'] as $demo ) {
			$start = ( new DateTimeImmutable( $demo['start'] ) )->setTimezone( $tz );
			if ( $start < $van || $start >= $tot ) {
				continue;
			}
			$tekort = max( 0, $demo['nodig'] - count( $demo['begeleiders'] ) );
			if ( $hulp && 0 === $tekort ) {
				continue;
			}
			$demo['_start']  = $start;
			$demo['_tekort'] = $tekort;
			$rijen[]         = $demo;
		}

		$aantal = count( $rijen );
		$uit   .= '<p class="centaur-demos__periode">' . esc_html(
			self::datum_kort( $van ) . ' t/m ' . self::datum_kort( $tot->modify( '-1 day' ) ) . ' · ' . $aantal . ( 1 === $aantal ? ' demo' : ' demo’s' )
		) . '</p>';

		if ( 0 === $aantal ) {
			$uit .= '<p class="centaur-demos__leeg">' . esc_html( $hulp ? 'Alle demo’s in deze periode hebben genoeg begeleiders.' : 'Geen demo’s in deze periode.' ) . '</p>';
		} else {
			$uit .= self::tabel( $rijen, $hulp, $opties['toonBegeleiders'] );
		}

		if ( ! empty( $gegevens['verouderd'] ) && ! empty( $gegevens['opgehaald'] ) ) {
			$opgehaald = ( new DateTimeImmutable( '@' . (int) $gegevens['opgehaald'] ) )->setTimezone( $tz );
			$uit      .= '<p class="centaur-demos__verouderd">' . esc_html( 'Bijgewerkt tot ' . self::datum_kort( $opgehaald ) . ' ' . $opgehaald->format( 'H:i' ) . '; de nieuwste gegevens konden niet worden opgehaald.' ) . '</p>';
		}

		return $uit . '</div>';
	}

	private static function tabel( array $rijen, $hulp, $toon_begeleiders ) {
		$uit  = '<div class="centaur-demos__schuif"><table class="centaur-demos__tabel"><thead><tr>';
		$uit .= '<th scope="col">' . ( $hulp ? 'Nog nodig' : 'Bezet' ) . '</th>';
		foreach ( array( 'Datum', 'Tijd', 'Duur', 'Demo', 'Type', 'Deelnemers' ) as $kop ) {
			$uit .= '<th scope="col">' . esc_html( $kop ) . '</th>';
		}
		$uit .= '</tr></thead><tbody>';

		foreach ( $rijen as $r ) {
			$tekort = $r['_tekort'];
			$uit   .= '<tr class="' . ( $tekort ? 'centaur-demos__rij--hulp' : 'centaur-demos__rij--compleet' ) . '">';

			if ( $hulp ) {
				$uit .= '<td class="centaur-demos__bezet centaur-demos__tekort" data-label="Nog nodig">' . esc_html( $tekort . ( 1 === $tekort ? ' begeleider' : ' begeleiders' ) ) . '</td>';
			} elseif ( $tekort ) {
				$uit .= '<td class="centaur-demos__bezet centaur-demos__tekort" data-label="Bezet">' . esc_html( 'Nog ' . $tekort . ' nodig' ) . '</td>';
			} else {
				$uit .= '<td class="centaur-demos__bezet centaur-demos__vink" data-label="Bezet"><span aria-hidden="true">✓</span><span class="screen-reader-text">Compleet</span></td>';
			}

			$uit .= '<td class="centaur-demos__datum" data-label="Datum">' . esc_html( self::datum_met_dag( $r['_start'] ) ) . '</td>';
			$uit .= '<td data-label="Tijd">' . esc_html( $r['_start']->format( 'H:i' ) ) . '</td>';
			$uit .= '<td data-label="Duur">' . esc_html( self::duur( $r['duur'] ) ) . '</td>';

			$uit   .= '<td class="centaur-demos__titel" data-label="Demo">' . esc_html( $r['titel'] );
			$borrel = self::borrel( $r['borrel'] );
			if ( '' !== $borrel ) {
				$uit .= ' <span class="centaur-demos__borrel">' . esc_html( $borrel ) . '</span>';
			}
			if ( $toon_begeleiders && $r['begeleiders'] ) {
				$uit .= '<div class="centaur-demos__begeleiders">' . esc_html( implode( ', ', $r['begeleiders'] ) ) . '</div>';
			}
			$uit .= '</td>';

			$uit .= '<td data-label="Type">' . esc_html( $r['type'] ) . '</td>';
			$uit .= '<td data-label="Deelnemers">' . esc_html( null === $r['deelnemers'] ? '?' : (string) $r['deelnemers'] ) . '</td>';
			$uit .= '</tr>';
		}

		return $uit . '</tbody></table></div>';
	}

	private static function fout( $melding ) {
		$uit = '<p class="centaur-demos__fout">De demo’s kunnen op dit moment niet worden geladen.</p>';
		if ( current_user_can( 'manage_options' ) ) {
			$uit .= '<p class="centaur-demos__fout-details"><strong>Alleen zichtbaar voor beheerders:</strong> ' . esc_html( $melding )
				. ' <a href="' . esc_url( admin_url( 'options-general.php?page=centaur-demos' ) ) . '">Instellingen</a></p>';
		}
		return $uit;
	}

	/** "do 10 dec 2026" */
	public static function datum_kort( DateTimeImmutable $d ) {
		return self::DAGEN_KORT[ (int) $d->format( 'w' ) ] . ' ' . $d->format( 'j' ) . ' ' . self::MAANDEN[ (int) $d->format( 'n' ) - 1 ] . ' ' . $d->format( 'Y' );
	}

	/** "DO 10-12-2026", zoals in de halplanning. */
	public static function datum_met_dag( DateTimeImmutable $d ) {
		return strtoupper( self::DAGEN_KORT[ (int) $d->format( 'w' ) ] ) . ' ' . $d->format( 'd-m-Y' );
	}

	public static function duur( $minuten ) {
		$minuten = (int) $minuten;
		if ( $minuten < 60 ) {
			return $minuten . ' min';
		}
		$u = intdiv( $minuten, 60 );
		$m = $minuten % 60;
		return 0 === $m ? $u . ' uur' : $u . ':' . sprintf( '%02d', $m ) . ' uur';
	}

	/** Markering als er een borrel gewenst is; leeg bij "geen" of "onbekend" (zoals borrelLabel in de halplanning). */
	public static function borrel( $borrel ) {
		switch ( $borrel ) {
			case 'vooraf':
			case 'achteraf':
				return 'borrel ' . $borrel;
			case 'beide':
				return 'borrel vooraf en achteraf';
			case 'geen':
			case 'onbekend':
			case '':
				return '';
			default:
				return $borrel;
		}
	}
}
