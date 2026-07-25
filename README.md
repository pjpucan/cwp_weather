# Custom Weather Plugin

A custom WordPress plugin that adds an admin settings page to configure a city and API key, fetches live weather data from the OpenWeatherMap public API, and displays the result on the front end via a shortcode.

Built entirely with WordPress core APIs — no page builders, no off-the-shelf plugin frameworks, no external libraries.

## Features

- **Admin settings page** under **Settings → Weather Plugin** to save your API key, city, temperature unit, and cache duration.
- **Public API fetch** from OpenWeatherMap using WordPress-native `wp_remote_get()`, with responses cached via Transients to minimise API calls.
- **Front-end output** through the `[weather_display]` shortcode, which renders a clean, accessible weather card on any page or post.

## Requirements
- A free [OpenWeatherMap API key](https://openweathermap.org/api)

## Installation

1. Upload the `custom-weather-plugin` folder to `/wp-content/plugins/`.
2. Activate via **Plugins → Installed Plugins**.
3. Go to **Settings → Weather Plugin** and enter:
   - Your free OpenWeatherMap API key (register at <https://openweathermap.org/api>)
   - The city name (e.g. `Manila,PH`)
   - Preferred temperature unit
   - Cache duration in minutes
4. Add `[weather_display]` to any page or post.

## Shortcode Usage

Default (uses the city saved in settings):

```
[weather_display]
```

Override city inline:

```
[weather_display city="Manila,PH"]
```

Override both city and units:

```
[weather_display city="Sydney,AU" units="imperial"]
```