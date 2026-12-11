<?php
/**
 * Plugin Name:       Centaur demo's
 * Description:       Toont "Komende demo's" en "Hulp gezocht" uit de halplanning (SharePoint, Democommissie) als blokken en shortcodes.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            AHV Centaur
 * License:           GPL-2.0-or-later
 * Text Domain:       centaur-demos
 */

defined( 'ABSPATH' ) || exit;

define( 'CENTAUR_DEMOS_VERSIE', '1.1.0' );
define( 'CENTAUR_DEMOS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CENTAUR_DEMOS_URL', plugin_dir_url( __FILE__ ) );

require_once CENTAUR_DEMOS_DIR . 'includes/class-instellingen.php';
require_once CENTAUR_DEMOS_DIR . 'includes/class-graph.php';
require_once CENTAUR_DEMOS_DIR . 'includes/class-bron.php';
require_once CENTAUR_DEMOS_DIR . 'includes/class-weergave.php';
require_once CENTAUR_DEMOS_DIR . 'includes/class-beheer.php';

add_action( 'init', 'centaur_demos_registreer' );

function centaur_demos_registreer() {
	wp_register_style( 'centaur-demos', CENTAUR_DEMOS_URL . 'assets/centaur-demos.css', array(), CENTAUR_DEMOS_VERSIE );
	wp_register_script(
		'centaur-demos-editor',
		CENTAUR_DEMOS_URL . 'assets/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ),
		CENTAUR_DEMOS_VERSIE,
		true
	);

	register_block_type(
		CENTAUR_DEMOS_DIR . 'blocks/komende-demos',
		array(
			'render_callback' => function ( $attributen ) {
				return Centaur_Demos_Weergave::blok( 'komend', $attributen );
			},
		)
	);
	register_block_type(
		CENTAUR_DEMOS_DIR . 'blocks/hulp-gezocht',
		array(
			'render_callback' => function ( $attributen ) {
				return Centaur_Demos_Weergave::blok( 'hulp', $attributen );
			},
		)
	);

	add_shortcode(
		'centaur_komende_demos',
		function ( $atts ) {
			return Centaur_Demos_Weergave::shortcode( 'komend', $atts, 'centaur_komende_demos' );
		}
	);
	add_shortcode(
		'centaur_hulp_gezocht',
		function ( $atts ) {
			return Centaur_Demos_Weergave::shortcode( 'hulp', $atts, 'centaur_hulp_gezocht' );
		}
	);
}

if ( is_admin() ) {
	Centaur_Demos_Beheer::init();
}
