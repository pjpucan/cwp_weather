<?php
/**
 * Plugin Name: Custom Weather Plugin
 * Plugin URI:  https://github.com/pjpucan/cwp_weather
 * Description: A custom WordPress plugin that adds an admin settings page to configure a city and API key, fetches live weather data from the OpenWeatherMap public API, and displays the result on the front end via a shortcode.
 * Version:     1.0.1
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author:      Patrick Pucan
 * License:     GPL-2.0+
 * Text Domain: custom-weather-plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Prevent direct access
}

define( 'CWP_VERSION',    '1.0.1' );
define( 'CWP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CWP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CWP_ALLOWED_UNITS', array( 'metric', 'imperial', 'standard' ) );
define( 'CWP_CACHE_MIN', 5 );
define( 'CWP_CACHE_MAX', 1440 );

/**
 * Clamp a cache duration (in minutes) to the allowed 5–1440 range.
 * Prevents 0, which would make the transient never expire.
 */
function cwp_clamp_cache_minutes( $minutes ) {
    return min( CWP_CACHE_MAX, max( CWP_CACHE_MIN, absint( $minutes ) ) );
}

/**
 * Normalise a units value to one of the allowed options.
 */
function cwp_normalize_units( $units ) {
    return in_array( $units, CWP_ALLOWED_UNITS, true ) ? $units : 'metric';
}

/**
 * Build the transient key for a city + units combination.
 */
function cwp_transient_key( $city, $units ) {
    return 'cwp_weather_' . sanitize_key( $city . '_' . $units );
}

// ─────────────────────────────────────────────
// 1. ADMIN SETTINGS PAGE
// ─────────────────────────────────────────────

/**
 * Register the admin menu item under Settings.
 */
function cwp_add_admin_menu() {
    add_options_page(
        __( 'Custom Weather Plugin Settings', 'custom-weather-plugin' ),
        __( 'Weather Plugin', 'custom-weather-plugin' ),
        'manage_options',
        'custom-weather-plugin',
        'cwp_settings_page'
    );
}
add_action( 'admin_menu', 'cwp_add_admin_menu' );

/**
 * Register settings, sections and fields.
 */
function cwp_settings_init() {
    register_setting(
        'cwp_settings_group',
        'cwp_options',
        'cwp_sanitize_options'
    );

    add_settings_section(
        'cwp_main_section',
        __( 'API Configuration', 'custom-weather-plugin' ),
        'cwp_section_callback',
        'custom-weather-plugin'
    );

    add_settings_field(
        'api_key',
        __( 'OpenWeatherMap API Key', 'custom-weather-plugin' ),
        'cwp_api_key_field',
        'custom-weather-plugin',
        'cwp_main_section'
    );

    add_settings_field(
        'city_name',
        __( 'City Name', 'custom-weather-plugin' ),
        'cwp_city_name_field',
        'custom-weather-plugin',
        'cwp_main_section'
    );

    add_settings_field(
        'units',
        __( 'Temperature Unit', 'custom-weather-plugin' ),
        'cwp_units_field',
        'custom-weather-plugin',
        'cwp_main_section'
    );

    add_settings_field(
        'cache_duration',
        __( 'Cache Duration (minutes)', 'custom-weather-plugin' ),
        'cwp_cache_duration_field',
        'custom-weather-plugin',
        'cwp_main_section'
    );
}
add_action( 'admin_init', 'cwp_settings_init' );

/**
 * Sanitize and validate options before saving.
 */
function cwp_sanitize_options( $input ) {
    $sanitized                    = array();
    $sanitized['api_key']         = sanitize_text_field( $input['api_key'] ?? '' );
    $sanitized['city_name']       = sanitize_text_field( $input['city_name'] ?? '' );
    $sanitized['units']           = cwp_normalize_units( $input['units'] ?? 'metric' );
    $sanitized['cache_duration']  = cwp_clamp_cache_minutes( $input['cache_duration'] ?? 30 );

    // Clear cached data for both the previous and the new settings,
    // so a changed city/unit never shows stale weather.
    $old = get_option( 'cwp_options', array() );
    if ( ! empty( $old['city_name'] ) ) {
        delete_transient( cwp_transient_key( $old['city_name'], cwp_normalize_units( $old['units'] ?? 'metric' ) ) );
    }
    delete_transient( cwp_transient_key( $sanitized['city_name'], $sanitized['units'] ) );

    return $sanitized;
}

/**
 * Section description.
 */
function cwp_section_callback() {
    echo '<p>' . esc_html__( 'Enter your OpenWeatherMap API key and the city whose weather you want to display. Get a free key at openweathermap.org/api.', 'custom-weather-plugin' ) . '</p>';
}

/**
 * Field: API Key.
 */
function cwp_api_key_field() {
    $options = get_option( 'cwp_options', array() );
    $value   = $options['api_key'] ?? '';
    ?>
    <input
        type="password"
        id="cwp_api_key"
        name="cwp_options[api_key]"
        value="<?php echo esc_attr( $value ); ?>"
        class="regular-text"
        autocomplete="off"
    />
    <p class="description"><?php esc_html_e( 'Your OpenWeatherMap API key. Keep this private.', 'custom-weather-plugin' ); ?></p>
    <?php
}

/**
 * Field: City Name.
 */
function cwp_city_name_field() {
    $options = get_option( 'cwp_options', array() );
    $value   = $options['city_name'] ?? 'Brisbane,AU';
    ?>
    <input
        type="text"
        id="cwp_city_name"
        name="cwp_options[city_name]"
        value="<?php echo esc_attr( $value ); ?>"
        class="regular-text"
        placeholder="e.g. Brisbane,AU"
    />
    <p class="description"><?php esc_html_e( 'City name, optionally followed by a comma and country code (e.g. Brisbane,AU).', 'custom-weather-plugin' ); ?></p>
    <?php
}

/**
 * Field: Temperature Unit.
 */
function cwp_units_field() {
    $options  = get_option( 'cwp_options', array() );
    $selected = $options['units'] ?? 'metric';
    $choices  = array(
        'metric'   => __( 'Metric (°C)', 'custom-weather-plugin' ),
        'imperial' => __( 'Imperial (°F)', 'custom-weather-plugin' ),
        'standard' => __( 'Standard (K)', 'custom-weather-plugin' ),
    );
    ?>
    <select id="cwp_units" name="cwp_options[units]">
        <?php foreach ( $choices as $value => $label ) : ?>
            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>>
                <?php echo esc_html( $label ); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
}

/**
 * Field: Cache Duration.
 */
function cwp_cache_duration_field() {
    $options = get_option( 'cwp_options', array() );
    $value   = $options['cache_duration'] ?? 30;
    ?>
    <input
        type="number"
        id="cwp_cache_duration"
        name="cwp_options[cache_duration]"
        value="<?php echo esc_attr( $value ); ?>"
        min="<?php echo esc_attr( CWP_CACHE_MIN ); ?>"
        max="<?php echo esc_attr( CWP_CACHE_MAX ); ?>"
        class="small-text"
    />
    <p class="description"><?php esc_html_e( 'How long to cache the API response (5–1440 minutes). Reduces unnecessary API calls.', 'custom-weather-plugin' ); ?></p>
    <?php
}

/**
 * Render the admin settings page.
 */
function cwp_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

        <?php settings_errors( 'cwp_options' ); ?>

        <form method="post" action="options.php">
            <?php
            settings_fields( 'cwp_settings_group' );
            do_settings_sections( 'custom-weather-plugin' );
            submit_button( __( 'Save Settings', 'custom-weather-plugin' ) );
            ?>
        </form>

        <hr />
        <h2><?php esc_html_e( 'How to use', 'custom-weather-plugin' ); ?></h2>
        <p><?php esc_html_e( 'Add the following shortcode to any page or post:', 'custom-weather-plugin' ); ?></p>
        <code>[weather_display]</code>
        <p><?php esc_html_e( 'You can also override the city inline:', 'custom-weather-plugin' ); ?></p>
        <code>[weather_display city="Sydney,AU"]</code>

        <?php
        // Show a live preview at the bottom of the settings page
        $options = get_option( 'cwp_options', array() );
        if ( ! empty( $options['api_key'] ) && ! empty( $options['city_name'] ) ) {
            echo '<hr /><h2>' . esc_html__( 'Live Preview', 'custom-weather-plugin' ) . '</h2>';
            echo do_shortcode( '[weather_display]' );
        }
        ?>
    </div>
    <?php
}


// ─────────────────────────────────────────────
// 2. API FETCH — OPENWEATHERMAP (PUBLIC API)
// ─────────────────────────────────────────────

/**
 * Fetch current weather from OpenWeatherMap.
 * Results are cached using WordPress Transients to minimise API calls.
 *
 * @param string $city  City name, e.g. "Brisbane,AU".
 * @param string $units "metric" | "imperial" | "standard".
 * @return array|WP_Error Decoded JSON array or WP_Error on failure.
 */
function cwp_fetch_weather( $city, $units = 'metric' ) {
    $options       = get_option( 'cwp_options', array() );
    $api_key       = $options['api_key'] ?? '';
    $cache_minutes = cwp_clamp_cache_minutes( $options['cache_duration'] ?? 30 );
    $units         = cwp_normalize_units( $units );
    $transient_key = cwp_transient_key( $city, $units );

    if ( empty( $api_key ) ) {
        return new WP_Error(
            'no_api_key',
            __( 'No API key configured. Please go to Settings → Weather Plugin and add your OpenWeatherMap API key.', 'custom-weather-plugin' )
        );
    }

    // Return cached result if available
    $cached = get_transient( $transient_key );
    if ( false !== $cached ) {
        return $cached;
    }

    // Build the API request URL
    $url = add_query_arg(
        array(
            'q'     => $city,
            'units' => $units,
            'appid' => $api_key,
        ),
        'https://api.openweathermap.org/data/2.5/weather'
    );

    // Use WordPress HTTP API — no cURL or external libraries
    $response = wp_remote_get( $url, array( 'timeout' => 10 ) );

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $status = (int) wp_remote_retrieve_response_code( $response );
    $body   = wp_remote_retrieve_body( $response );
    $data   = json_decode( $body, true );

    if ( 200 !== $status ) {
        $message = $data['message'] ?? __( 'Unknown API error.', 'custom-weather-plugin' );
        // Escaped on output in the shortcode, not here, to avoid double-escaping.
        return new WP_Error( 'api_error', $message );
    }

    // Cache the successful response
    set_transient( $transient_key, $data, $cache_minutes * MINUTE_IN_SECONDS );

    return $data;
}


// ─────────────────────────────────────────────
// 3. FRONT-END SHORTCODE [weather_display]
// ─────────────────────────────────────────────

/**
 * Shortcode: [weather_display city="Brisbane,AU" units="metric"]
 * Renders a weather card on the front end.
 */
function cwp_weather_shortcode( $atts ) {
    $options = get_option( 'cwp_options', array() );

    $atts = shortcode_atts(
        array(
            'city'  => $options['city_name'] ?? 'Brisbane,AU',
            'units' => $options['units']     ?? 'metric',
        ),
        $atts,
        'weather_display'
    );

    $city  = sanitize_text_field( $atts['city'] );
    $units = cwp_normalize_units( sanitize_text_field( $atts['units'] ) );
    $data  = cwp_fetch_weather( $city, $units );

    // Handle errors gracefully
    if ( is_wp_error( $data ) ) {
        return '<div class="cwp-weather cwp-weather--error"><p>'
            . esc_html( $data->get_error_message() )
            . '</p></div>';
    }

    // Unit labels
    $unit_symbol = 'imperial' === $units ? '°F' : ( 'standard' === $units ? 'K' : '°C' );
    $speed_unit  = 'imperial' === $units ? 'mph' : 'm/s';

    // Extract values safely
    $city_name   = esc_html( $data['name'] ?? $city );
    $country     = esc_html( $data['sys']['country'] ?? '' );
    $temp        = round( $data['main']['temp'] ?? 0 );
    $feels_like  = round( $data['main']['feels_like'] ?? 0 );
    $humidity    = intval( $data['main']['humidity'] ?? 0 );
    $description = esc_html( ucfirst( $data['weather'][0]['description'] ?? '' ) );
    $icon_code   = esc_attr( $data['weather'][0]['icon'] ?? '01d' );
    $wind_speed  = round( $data['wind']['speed'] ?? 0, 1 );
    $icon_url    = esc_url( "https://openweathermap.org/img/wn/{$icon_code}@2x.png" );

    wp_enqueue_style( 'cwp-weather-style' );

    ob_start();
    ?>
    <div class="cwp-weather" role="region" aria-label="<?php echo esc_attr( "Weather for {$city_name}" ); ?>">

        <div class="cwp-weather__header">
            <img
                class="cwp-weather__icon"
                src="<?php echo $icon_url; ?>"
                alt="<?php echo esc_attr( $description ); ?>"
                width="64"
                height="64"
            />
            <div class="cwp-weather__location">
                <h3 class="cwp-weather__city">
                    <?php echo $city_name; ?>
                    <?php echo $country ? ", {$country}" : ''; ?>
                </h3>
                <p class="cwp-weather__description"><?php echo $description; ?></p>
            </div>
        </div>

        <div class="cwp-weather__body">
            <div class="cwp-weather__temp">
                <span class="cwp-weather__temp-value"><?php echo esc_html( $temp ); ?></span>
                <span class="cwp-weather__temp-unit"><?php echo esc_html( $unit_symbol ); ?></span>
            </div>

            <ul class="cwp-weather__details">
                <li>
                    <span class="cwp-weather__label"><?php esc_html_e( 'Feels like', 'custom-weather-plugin' ); ?></span>
                    <span class="cwp-weather__value"><?php echo esc_html( "{$feels_like}{$unit_symbol}" ); ?></span>
                </li>
                <li>
                    <span class="cwp-weather__label"><?php esc_html_e( 'Humidity', 'custom-weather-plugin' ); ?></span>
                    <span class="cwp-weather__value"><?php echo esc_html( "{$humidity}%" ); ?></span>
                </li>
                <li>
                    <span class="cwp-weather__label"><?php esc_html_e( 'Wind', 'custom-weather-plugin' ); ?></span>
                    <span class="cwp-weather__value"><?php echo esc_html( "{$wind_speed} {$speed_unit}" ); ?></span>
                </li>
            </ul>
        </div>

        <p class="cwp-weather__footer">
            <?php
            printf(
                esc_html__( 'Data from %s', 'custom-weather-plugin' ),
                '<a href="https://openweathermap.org" target="_blank" rel="noopener noreferrer">OpenWeatherMap</a>'
            );
            ?>
        </p>

    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'weather_display', 'cwp_weather_shortcode' );


// ─────────────────────────────────────────────
// 4. REGISTER STYLESHEET
// ─────────────────────────────────────────────

function cwp_register_styles() {
    wp_register_style(
        'cwp-weather-style',
        CWP_PLUGIN_URL . 'assets/css/weather-display.css',
        array(),
        CWP_VERSION
    );
}
add_action( 'wp_enqueue_scripts', 'cwp_register_styles' );
// Also register in admin so the Live Preview on the settings page is styled.
add_action( 'admin_enqueue_scripts', 'cwp_register_styles' );


// ─────────────────────────────────────────────
// 5. ACTIVATION / DEACTIVATION HOOKS
// ─────────────────────────────────────────────

register_activation_hook( __FILE__, 'cwp_activate' );
function cwp_activate() {
    // Set sensible defaults on first activation
    if ( false === get_option( 'cwp_options' ) ) {
        update_option( 'cwp_options', array(
            'api_key'        => '',
            'city_name'      => 'Brisbane,AU',
            'units'          => 'metric',
            'cache_duration' => 30,
        ) );
    }
}

register_deactivation_hook( __FILE__, 'cwp_deactivate' );
function cwp_deactivate() {
    cwp_delete_all_transients();
}

/**
 * Remove all cached weather transients.
 * Shared by deactivation and uninstall.
 */
function cwp_delete_all_transients() {
    global $wpdb;
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_cwp_weather_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_cwp_weather_' ) . '%'
        )
    );
}
