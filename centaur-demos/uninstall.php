<?php
/**
 * Ruimt de instellingen en bewaarde gegevens op als de plug-in wordt verwijderd.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'centaur_demos_instellingen' );
delete_option( 'centaur_demos_laatst_goed' );
delete_option( 'centaur_demos_laatste_fout' );

global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_centaur\\_demos\\_%' OR option_name LIKE '\\_transient\\_timeout\\_centaur\\_demos\\_%'"
);
