<?php

namespace RoxAppointmentBooking\Modules\Settings\REST\Menueapi;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use RoxAppointmentBooking\Supports\Abstracts\AbstractREST;
use RoxAppointmentBooking\Supports\Access\Permissions;

/**
 * Class SaveGeneral
 *
 * @package RoxAppointmentBooking\Modules\Settings\REST\Menueapi
 * @description Handles saving general settings data via REST API.
 */
class SaveGeneral extends AbstractREST
{
    /**
     * Whether this class should be loaded.
     *
     * @var bool
     */
    public static $loadable = true;
    /**
     * REST route for this endpoint.
     *
     * @var string
     */
    public static string $route = '/general-settings/save';
    /**
     * Human-readable route pattern used by the UI.
     *
     * @var string
     */
    public static string $usableRoute = '/general-settings/save';

    /**
     * Get the methods allowed for this route
     * 
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return ['POST', 'PUT'];
    }

    /**
     * Check if the user has permission to access this endpoint
     * 
     * @param WP_REST_Request $request
     * @return bool
     */
    public function permissionCheck(WP_REST_Request $request): bool
    {
        if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return false;
        }

        if (!is_user_logged_in() || !Permissions::can('settings_general.edit')) {
            return false;
        }

        return true;
    }

    /**
     * Handle the REST API request
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_params();
        
        if (empty($params)) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 400,
                message: esc_html__('General settings data is required', 'rox-appointment-booking'),
                headers: ['status' => 400]
            );
        }

        try {
            // Extract country ISO from phone code if provided
            if (isset($params['default_phone_country_code'])) {
                $params['default_phone_country_iso'] = rox_appointment_booking_get_country_iso_by_phone_code($params['default_phone_country_code']);
            }

            // Currency lives on this form but is read/used everywhere via the
            // Payments settings option (rox_appointment_booking_payment_settings()),
            // so route it there instead of storing it on general_settings.
            if (array_key_exists('payment_currency', $params)) {
                $payments_settings = rox_appointment_booking_payment_settings() ?? [];
                $payments_settings['payment_currency'] = $params['payment_currency'];
                update_option('rox_appointment_booking_payments_settings', $payments_settings);
                unset($params['payment_currency']);
            }

            // Same pattern as payment_currency above: this field lives on this
            // form (Locations card) but is read everywhere via the Location
            // settings option (GetLocation.php, App.php, BookingPanelStructure.php),
            // so route it there instead of storing it on general_settings.
            if (array_key_exists('location_module_enable', $params)) {
                $location_settings = get_option('rox_appointment_booking_location_settings', []);
                if (!is_array($location_settings)) {
                    $location_settings = [];
                }
                $location_settings['location_module_enable'] = filter_var($params['location_module_enable'], FILTER_VALIDATE_BOOLEAN);
                update_option('rox_appointment_booking_location_settings', $location_settings);
                unset($params['location_module_enable']);
            }

            // White Label (Pro). Stored here like any other field on this form;
            // only the Pro plugin reads them back (rox_appointment_booking_branding()).
            // The portal title is echoed into the Customer Panel header, so it is
            // kept to plain text.
            if (array_key_exists('white_label_enable', $params)) {
                $params['white_label_enable'] = filter_var($params['white_label_enable'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('portal_title', $params)) {
                $params['portal_title'] = sanitize_text_field((string) $params['portal_title']);
            }

            // Timezone selector on the booking panel. Cast here so an unchecked
            // toggle arriving as "false"/"0" is stored as a real boolean.
            if (array_key_exists('timezone_selector_enable', $params)) {
                $params['timezone_selector_enable'] = filter_var($params['timezone_selector_enable'], FILTER_VALIDATE_BOOLEAN);
            }

            // Time Format: anything but '24_hour' falls back to the 12-hour default.
            if (array_key_exists('time_system', $params)) {
                $params['time_system'] = $params['time_system'] === '24_hour' ? '24_hour' : '12_hour';
            }

            // Week Start Day: 0 (Sunday) to 6 (Saturday).
            if (array_key_exists('week_start_day', $params)) {
                $params['week_start_day'] = min(6, max(0, (int) $params['week_start_day']));
            }

            // Time Slots: stored as a real boolean, like the other switches.
            if (array_key_exists('show_slot_time_range', $params)) {
                $params['show_slot_time_range'] = filter_var($params['show_slot_time_range'], FILTER_VALIDATE_BOOLEAN);
            }

            // Free bookings: same cast, so an unchecked switch arriving as
            // "false"/"0" is stored as a real boolean.
            if (array_key_exists('hide_price_breakdown_for_free_services', $params)) {
                $params['hide_price_breakdown_for_free_services'] = filter_var($params['hide_price_breakdown_for_free_services'], FILTER_VALIDATE_BOOLEAN);
            }

            // The Booking settings menu (SaveBooking) persists its toggles on
            // this same option, so merge instead of replacing — a General save
            // must not wipe keys this form does not render.
            $general_settings = get_option('rox_appointment_booking_general_settings', []);

            if (!is_array($general_settings)) {
                $general_settings = [];
            }

            // Drop any stale currency/location copy this option picked up back
            // when those fields persisted here, so they can no longer shadow
            // the real Payments/Location option values on read (see GetGeneral).
            unset($general_settings['payment_currency']);
            unset($general_settings['location_module_enable']);

            update_option('rox_appointment_booking_general_settings', array_merge($general_settings, $params));

            return rox_appointment_booking_rest_response(
                data: $params,
                code: 200,
                message: esc_html__('General settings saved successfully', 'rox-appointment-booking')
            );
            
        } catch (\Exception $e) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 500,
                message: [
                    'error' => [
                        // translators: %s = error message
                        sprintf(esc_html__('Error saving general settings: %s', 'rox-appointment-booking'), esc_html($e->getMessage()))
                    ]
                ],
                headers: ['status' => 500]
            );
        }
    }
}
