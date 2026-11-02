<?php

namespace RoxAppointmentBooking\Modules\FrontendBookingPanel\REST;

defined('ABSPATH') || exit;

use RoxAppointmentBooking\Modules\Service\Data\ServiceModel;
use RoxAppointmentBooking\Supports\Abstracts\AbstractREST;
use RoxAppointmentBooking\Supports\Pricing\ServicePrice;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class GetPriceQuote
 *
 * @package RoxAppointmentBooking\Modules\FrontendBookingPanel\REST
 * @description Prices the services in a booking panel cart for the dates and times picked.
 */
class GetPriceQuote extends AbstractREST
{
    /**
     * Most lines one request may price.
     */
    private const MAX_LINES = 20;

    /**
     * Whether this REST endpoint should be loaded.
     *
     * @var bool
     */
    public static $loadable = true;

    /**
     * REST route for this endpoint.
     *
     * @var string
     */
    public static string $route = '/public/price-quote';

    /**
     * Get the HTTP methods allowed for this route.
     *
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return 'POST';
    }

    /**
     * Public: the booking panel calls it before the customer is known.
     *
     * @param WP_REST_Request $request REST request instance.
     * @return bool
     */
    public function permissionCheck(WP_REST_Request $request): bool
    {
        return true;
    }

    /**
     * Handle the REST API request.
     *
     * @param WP_REST_Request $request REST request instance.
     * @return WP_REST_Response|WP_Error
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $lines = $request->get_param('lines');

        if (!is_array($lines) || empty($lines) || count($lines) > self::MAX_LINES) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 400,
                message: esc_html__('Nothing to price', 'rox-appointment-booking')
            );
        }

        $services = [];
        $quotes   = [];

        foreach (array_values($lines) as $index => $line) {
            $serviceId = absint(is_array($line) ? ($line['service_id'] ?? 0) : 0);
            $date      = ServicePrice::date(is_array($line) ? (string) ($line['date'] ?? '') : '');
            $startTime = ServicePrice::time(is_array($line) ? (string) ($line['start_time'] ?? '') : '');

            if (!array_key_exists($serviceId, $services)) {
                $service = $serviceId > 0 ? ServiceModel::find($serviceId) : null;
                $services[$serviceId] = $service && ($service->status ?? 'active') === 'active' ? $service : null;
            }

            $service = $services[$serviceId];

            if (!$service || $date === null) {
                $quotes[] = [
                    'index'      => $index,
                    'service_id' => $serviceId,
                    'error'      => esc_html__('This service cannot be priced for that date', 'rox-appointment-booking'),
                ];
                continue;
            }

            $quote = ServicePrice::quote($service, $date, $startTime, [
                'agent_id'    => absint($line['agent_id'] ?? 0) ?: null,
                'location_id' => absint($line['location_id'] ?? 0) ?: null,
                'source'      => 'quote',
            ]);

            $quotes[] = [
                'index'       => $index,
                'service_id'  => $serviceId,
                'date'        => $date,
                'start_time'  => $startTime,
                'base_price'  => $quote['base_price'],
                'unit_price'  => $quote['unit_price'],
                // Customers see only the adjusted price, or one line under the label set for them.
                'adjustments' => ServicePrice::customerAdjustments($quote['adjustments']),
            ];
        }

        return rox_appointment_booking_rest_response(
            data: ['lines' => $quotes],
            message: esc_html__('Price quote retrieved successfully', 'rox-appointment-booking')
        );
    }
}
