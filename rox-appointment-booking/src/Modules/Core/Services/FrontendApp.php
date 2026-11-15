<?php

/**
 * Class FrontendApp
 * 
 * @package RoxAppointmentBooking
 * @subpackage Modules\Core\Services
 * @since 1.0.0
 *
 * Handles the frontend assets for the Booking Engine plugin.
 * Enqueues scripts and styles for the public-facing side of the site.
 */

namespace RoxAppointmentBooking\Modules\Core\Services;

use RoxAppointmentBooking\Supports\Assets;
use RoxAppointmentBooking\Supports\BookingPanel\PanelSize;
use RoxAppointmentBooking\Supports\Color;
use RoxAppointmentBooking\Supports\FontFamily;
use RoxAppointmentBooking\Supports\PanelStyle;

if (! defined('ABSPATH')) exit; // Exit if accessed directly


class FrontendApp
{
    /**
     * Whether the service should be loadable.
     *
     * @var bool
     */
    public static $loadable = true;

    /**
     * Constructor.
     * 
     * Initializes the class by registering WordPress frontend hooks.
     */
    public function __construct()
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets'], 100);
        add_shortcode('rox_appointment_booking', [$this, 'renderShortcode']);
    }

    /**
     * Returns JavaScript variables for the frontend app.
     *
     * @return array
     */
    public function frontendAppVars(): array
    {
        return [
            'version' => ROX_APPOINTMENT_BOOKING_VERSION,
            'appTitle' => ROX_APPOINTMENT_BOOKING_NAME,
            'defaultLocale' => determine_locale(),
            'language' => rox_appointment_booking_multilingual()->isActive()
                ? rox_appointment_booking_current_language()
                : '',
            'timezone' => get_option('timezone_string') ?: 'UTC',
            'dateFormat' => get_option('date_format') ?: 'Y-m-d',
            'timeFormat' => get_option('time_format') ?: 'H:i:s',
            'appRootDomId' => 'rox-appointment-booking-frontend-root',
            'publicUrl' => esc_url_raw(ROX_APPOINTMENT_BOOKING_PUBLIC_URL),
            'nonce' => wp_create_nonce('rox_appointment_booking_frontend_nonce'),
            'apiBaseUrl' => esc_url_raw(rest_url('rox-appointment-booking/v1/')),
            'restBaseUrl' => esc_url_raw(rest_url()),
            'siteUrl' => esc_url_raw(site_url()),
            // User authentication status only - actual user data fetched via secure API
            'is_user_logged_in' => is_user_logged_in(),
            // Real WP session can only be ended server-side; used by the panel's logout link.
            'logout_url' => html_entity_decode(wp_logout_url()),
            'dashboardUrl' => rox_appointment_booking_dashboard_url(),
            // Optional override for the Pay Later confirm button on the payment
            // step (Settings > Payments > Pay Later). Empty keeps the panel's
            // own "Confirm Booking".
            'payLaterButtonLabel' => sanitize_text_field((string) rox_appointment_booking_payment_settings('pay_later_button_label', '')),
            // Optional override for the Pay Later option's name on the payment
            // step (Settings > Payments > Pay Later). Empty keeps "Pay Later".
            'payLaterLabel' => sanitize_text_field((string) rox_appointment_booking_payment_settings('pay_later_label', '')),
            // Optional override for the note shown once Pay Later is picked
            // (Settings > Payments > Pay Later). Empty keeps the panel's own.
            'payLaterNote' => sanitize_text_field((string) rox_appointment_booking_payment_settings('pay_later_note', '')),
        ];
    }

    /**
     * Enqueues the required CSS and JavaScript files for frontend.
     *
     * @return void
     */
    public function enqueueAssets(): void
    {
        // Only load on frontend when needed
        if (is_admin()) {
            return;
        }

        // Check if we should load assets (e.g., shortcode is present)
        if (!$this->shouldLoadAssets()) {
            return;
        }

        $public_url = ROX_APPOINTMENT_BOOKING_PUBLIC_URL;
        $plugin_path = ROX_APPOINTMENT_BOOKING_PATH;
        
        // Load dependencies from the auto-generated asset file
        $asset_file = $plugin_path . 'public/build/frontend/app.asset.php';
        $asset = file_exists($asset_file) ? require($asset_file) : [
            'dependencies' => ['react', 'react-dom', 'wp-element'],
            'version' => ROX_APPOINTMENT_BOOKING_VERSION
        ];

        // Register the shared runtime/vendors chunks first so the entry can
        // depend on them (runtime -> vendors -> entry load order).
        $shared = Assets::enqueueSharedChunks(
            $public_url . 'build/',
            $plugin_path . 'public/build/',
            $asset['dependencies'],
            $asset['version'],
        );

        Assets::enqueueStyle(
            'rox-appointment-booking-frontend',
            $public_url . 'build/frontend/app.css',
            array_filter([$shared['style']]),
            $asset['version'],
        );

        Assets::enqueueScript(
            'rox-appointment-booking-frontend',
            $public_url . 'build/frontend/app.js',
            [$shared['script']],
            $asset['version'],
            true,
        );

        wp_set_script_translations(
            'rox-appointment-booking-frontend',
            'rox-appointment-booking',
            $plugin_path . 'languages'
        );

        wp_add_inline_script(
            'rox-appointment-booking-frontend',
            'window.rox_appointment_booking = window.rox_appointment_booking || {}; ' .
                'window.rox_appointment_booking.config = window.rox_appointment_booking.config || {}; ' .
                'window.rox_appointment_booking.config.app = ' . json_encode($this->frontendAppVars()) . ';',
            'before'
        );
    }

    /**
     * Determines if frontend assets should be loaded.
     *
     * @return bool
     */
    protected function shouldLoadAssets(): bool
    {
        global $post;

        // Always load if we can't check (will be needed by shortcode)
        if (!$post) {
            return false;
        }

        // Check if shortcode exists in content
        if (has_shortcode($post->post_content, 'rox_appointment_booking')) {
            return true;
        }

        // Allow filtering for custom conditions
        return apply_filters('rox_appointment_booking/frontend/should_load_assets', false);
    }

    /**
     * Renders the booking engine shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public function renderShortcode($atts = []): string
    {
        static $instance_count = 0;
        $instance_count++;

        // The panel config printed for this page carries a fresh
        // `rox_appointment_booking_frontend_nonce`. A cached page would hand
        // every later visitor the first visitor's nonce, which expires and then
        // fails every REST call the panel makes.
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        $atts = shortcode_atts([
            'type' => 'booking-form',
            // Which panel design to render — `style-1` / `style-2`. Anything
            // else falls back to the default, the same as every other surface.
            'style' => PanelStyle::DEFAULT_STYLE,
            // Panel appearance, mirroring the block's controls. Empty keeps
            // the design's own look.
            'accent_color' => '',
            'background_color' => '',
            'show_background' => '',
            'font_family' => '',
            // Panel size and position on desktop. Empty keeps the design's own.
            'width' => '',
            'height' => '',
            'align' => '',
        ], $atts, 'rox_appointment_booking');

        $style_variant = PanelStyle::sanitize($atts['style']);

        $accent_color     = Color::sanitize(trim((string) $atts['accent_color']));
        $background_color = Color::sanitize(trim((string) $atts['background_color']));
        $width            = PanelSize::width($atts['width']);
        $height           = PanelSize::height($atts['height']);
        $align            = PanelSize::align($atts['align']);

        // A key from the FontFamily list, resolved to its CSS stack; the web
        // font is queued here because only now is the choice known.
        $font_key = trim((string) $atts['font_family']);
        FontFamily::enqueue($font_key);
        $font_family = FontFamily::stack($font_key);

        // Left out, the design's own default decides whether the frame is
        // drawn — except that asking for a frame colour asks for the frame.
        $show_background = trim((string) $atts['show_background']);
        if ($show_background !== '') {
            $show_background = filter_var($show_background, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        } elseif ($background_color !== '') {
            $show_background = 'true';
        }

        // The stylesheet reads these off the mount node as custom properties.
        $panel_style = implode(';', array_filter([
            $accent_color !== '' ? '--rox-accent:' . $accent_color : '',
            $width !== '' ? '--rox-panel-width:' . $width : '',
            $height !== '' ? '--rox-panel-height:' . $height : '',
        ]));

        // Only the attributes that were set are printed, so a plain shortcode
        // renders the same node it always has.
        $extra_attributes = '';
        foreach ([
            'style' => $panel_style,
            'data-show-background' => $show_background,
            'data-background-color' => $background_color,
            'data-font-family' => $font_family,
            'data-panel-width' => $width,
            'data-panel-height' => $height,
            'data-panel-align' => $align,
        ] as $name => $value) {
            if ($value !== '') {
                $extra_attributes .= ' ' . $name . '="' . esc_attr($value) . '"';
            }
        }

        ob_start();
        ?>
        <div class="rox-appointment-booking-frontend-root" data-instance="<?php echo esc_attr('sc-' . $instance_count); ?>" data-type="<?php echo esc_attr($atts['type']); ?>" data-style-variant="<?php echo esc_attr($style_variant); ?>"<?php echo $extra_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value is escaped above. ?>></div>
        <?php
        return ob_get_clean();
    }
}
