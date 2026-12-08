<?php

namespace RoxAppointmentBooking\Modules\Settings\REST\Menueapi;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use RoxAppointmentBooking\Supports\Abstracts\AbstractREST;
use RoxAppointmentBooking\Supports\Access\Permissions;

/**
 * Class GetGeneral
 *
 * @package RoxAppointmentBooking\Modules\Settings\REST\Menueapi
 * @description Retrieves general settings data via REST API.
 */
class GetGeneral extends AbstractREST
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
    public static string $route = '/general-settings/get';
    /**
     * Human-readable route pattern used by the UI.
     *
     * @var string
     */
    public static string $usableRoute = '/general-settings/get';

    /**
     * Get the methods allowed for this route
     * 
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return 'GET';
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

        if (!is_user_logged_in() || !Permissions::can('settings_general.view')) {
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
        try {
            $general_settings = get_option('rox_appointment_booking_general_settings', []);
            
            // Set default values if not set
            $defaults = [
                // pass usa
                'default_phone_country_code' => rox_appointment_booking_general_settings('default_phone_country_code'),
                'default_appointment_status' => 'pending',
                'time_system' => '12_hour',
                'week_start_day' => rox_appointment_booking_week_start(),
                'date_format' => 'MM/DD/YYYY',
                'show_appointment_end_time' => false,
                // Off by default: with the selector hidden the booking panel
                // shows every time on the site's clock, exactly as before.
                'timezone_selector_enable' => false,
                'thousand_separator' => 'comma',
                'hide_price_breakdown_for_free_services' => false,
                // Site-wide booking window. A service can switch on its own and
                // override either end — see ServiceService::advanceWindow().
                'minimum_advance_enable' => false,
                'minimum_advance_days' => 0,
                'minimum_advance_hours' => 0,
                'maximum_advance_enable' => false,
                'maximum_advance_days' => 0,
                'maximum_advance_hours' => 0,
                // Booking Permissions — same keys BookingSettingsForm.jsx's
                // GetBooking.php defaults to false for; duplicated here so a
                // fresh install renders identically on both settings menus.
                'customer_create_auto_enable' => false,
                'customer_auto_login_enable' => false,
                'customer_reschedule_enable' => false,
                'customer_cancel_enable' => false,
                'agent_reschedule_enable' => false,
                'agent_cancel_enable' => false,
                // On by default: the booking panel has always offered the
                // "Already have an account?" login tab.
                'customer_login_tab_enable' => true,
                // Time Slots: label a time on offer with its end as well as its
                // start. Site-wide — see ServiceService::showSlotTimeRange().
                'show_slot_time_range' => false,
            ];

            $general_settings = wp_parse_args($general_settings, $defaults);

            // A real boolean for the switch, whatever was stored.
            $general_settings['show_slot_time_range'] = filter_var(
                $general_settings['show_slot_time_range'],
                FILTER_VALIDATE_BOOLEAN
            );

            // Same, for the free-booking price switch on the Bookings menu.
            $general_settings['hide_price_breakdown_for_free_services'] = filter_var(
                $general_settings['hide_price_breakdown_for_free_services'],
                FILTER_VALIDATE_BOOLEAN
            );

            // A real integer for the select, whatever was stored.
            $general_settings['week_start_day'] = rox_appointment_booking_week_start();

            // Stored on the Payments settings option (read/used everywhere via
            // rox_appointment_booking_payment_settings()), surfaced here since
            // the Currency field now lives on the General settings form.
            // Assigned after wp_parse_args (not as a default) because a stale
            // copy left on general_settings — from when this form persisted the
            // field itself — would otherwise shadow the real stored value.
            $general_settings['payment_currency'] = rox_appointment_booking_payment_settings('payment_currency') ?? 'USD';

            // Same reasoning as payment_currency above: stored on the Location
            // settings option (read by GetLocation.php/App.php/BookingPanelStructure.php),
            // surfaced here since the Locations toggle now also lives on the
            // General settings form.
            $location_settings = get_option('rox_appointment_booking_location_settings', []);
            $general_settings['location_module_enable'] = filter_var(
                $location_settings['location_module_enable'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );

            return rox_appointment_booking_rest_response(
                data: $general_settings,
                code: 200,
                message: [
                    'success' => [
                        esc_html__('General settings retrieved successfully', 'rox-appointment-booking')
                    ]
                ]
            );
            
        } catch (\Exception $e) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 500,
                message: [
                    'error' => [
                        // translators: %s = error message
                        sprintf(esc_html__('Error retrieving general settings: %s', 'rox-appointment-booking'), esc_html($e->getMessage()))
                    ]
                ],
                headers: ['status' => 500]
            );
        }
    }
}
