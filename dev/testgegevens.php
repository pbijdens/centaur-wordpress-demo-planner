<?php
/**
 * Plugin Name: Centaur demo's – testgegevens
 * Description: Alleen voor de ontwikkelsite. Levert verzonnen demo's aan de plug-in Centaur demo's, zodat SharePoint niet nodig is. Kopieer naar wp-content/mu-plugins/.
 */

add_filter(
	'centaur_demos_vooraf_gegevens',
	function ( $gegevens, DateTimeImmutable $van ) {
		$demo = function ( $dagen, $tijd, $titel, $type, $deelnemers, $nodig, $borrel, array $begeleiders, $duur = 90 ) use ( $van ) {
			$start = $van->modify( '+' . $dagen . ' days ' . $tijd )->setTimezone( new DateTimeZone( 'UTC' ) );
			return array(
				'id'          => $dagen * 10 + (int) $tijd,
				'titel'       => $titel,
				'start'       => $start->format( 'Y-m-d\TH:i:s\Z' ),
				'duur'        => $duur,
				'type'        => $type,
				'deelnemers'  => $deelnemers,
				'nodig'       => $nodig,
				'borrel'      => $borrel,
				'begeleiders' => $begeleiders,
			);
		};
		return array(
			'opgehaald' => time(),
			'demos'     => Centaur_Demos_Bron::sorteer(
				array(
					$demo( 1, '19:30', 'Teamuitje Voorbeeld BV', 'Bedrijfsuitje', 24, 2, 'achteraf', array( 'Jan', 'Anouk' ) ),
					$demo( 3, '14:00', 'Verjaardag Sophie (12)', 'Kinderfeest', 10, 2, 'geen', array( 'Pieter' ), 60 ),
					$demo( 9, '20:00', 'Vriendengroep Test', 'Vrijgezellenfeest', 15, 2, 'beide', array() ),
					$demo( 16, '10:30', 'Basisschool De Proef', 'Schoolreis', 28, 3, 'onbekend', array( 'Mark', 'Eva' ), 120 ),
					$demo( 30, '19:00', 'Personeelsvereniging Fictief', 'Feest met barbecue', 40, 3, 'patat met snack achteraf', array( 'Anouk', 'Bram', 'Jan' ), 150 ),
					$demo( 60, '15:00', 'Familiedag Proefpersoon', 'Familiedag', null, 2, 'vooraf', array(), 45 ),
				)
			),
		);
	},
	10,
	2
);
