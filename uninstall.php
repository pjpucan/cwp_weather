<?php
/**
 * Uninstall routine for Custom Weather Plugin.
 * Runs only when the plugin is deleted from the WordPress admin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove saved settings.
delete_option( 'cwp_options' );

// Remove all cached weather transients.
global $wpdb;
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_cwp_weather_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_cwp_weather_' ) . '%'
    )
);
