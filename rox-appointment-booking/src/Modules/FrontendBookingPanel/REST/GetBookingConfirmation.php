<?php

namespace RoxAppointmentBooking\Modules\FrontendBookingPanel\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use RoxAppointmentBooking\Supports\Abstracts\AbstractREST;
use RoxAppointmentBooking\Modules\Order\Data\OrderModel;
use RoxAppointmentBooking\Modules\Payment\Data\PaymentModel;
use RoxAppointmentBooking\Modules\Customer\Data\CustomerModel;
use RoxAppointmentBooking\Modules\Appointment\Data\AppointmentModel;
use RoxAppointmentBooking\Modules\Service\Data\ServiceModel;
use RoxAppointmentBooking\Modules\Agent\Data\AgentModel;

defined('ABSPATH') || exit;

/**
 * Class GetBookingConfirmation
 *
 * @package RoxAppointmentBooking\Modules\FrontendBookingPanel\REST
 * @description Rebuilds the booking-confirmation view data for an order from
 *              the server, for flows that leave the booking widget entirely
 *              (e.g. a redirect-based payment gateway) and come back on a
 *              fresh page load with no client-side wizard state left. Shaped
 *              to match what `BookingService/OrderConfirmation.jsx` expects
 *              (the same component the normal in-widget confirmation uses).
 */
class GetBookingConfirmation extends AbstractREST
{
    /**
     * Whether this REST endpoint should be loaded.
     *
     * @var bool
     */
    public static $loadable = true;

    /**
     * REST route for the public booking confirmation.
     *
     * @var string
     */
    public static string $route = '/public/booking/confirmation/(?P<order_id>\d+)';

    /**
     * Human-readable route pattern used by the UI.
     *
     * @var string
     */
    public static string $usableRoute = '/public/booking/confirmation/';

    /**
     * Get the HTTP methods allowed for this route.
     *
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return 'GET';
    }

    /**
     * Check whether the current user can access this endpoint.
     *
     * @param WP_REST_Request $request REST request instance.
     * @return bool
     */
    public function permissionCheck(WP_REST_Request $request): bool
    {
        return true;
    }

    /**
     * Resolve extra-service id/title/price details (Pro-only model, so this
     * degrades to an empty list when Pro/ExtraService isn't available).
     * Mirrors GetAppointment::buildExtraServiceDetails() /
     * GetOrder::buildExtraServiceDetails().
     *
     * @param array $extraServiceIds
     * @return array
     */
    private function buildExtraServiceDetails(array $extraServiceIds): array
    {
        if (empty($extraServiceIds)) {
            return [];
        }

        $extraServiceModelClass = '\\RoxAppointmentBookingPro\\Modules\\ExtraService\\Data\\ExtraServiceModel';
        if (!class_exists($extraServiceModelClass)) {
            return [];
        }

        $extraServiceModels = $extraServiceModelClass::query()
            ->whereIn('id', $extraServiceIds)
            ->get();

        $extraServices = [];
        foreach ($extraServiceModels as $extraService) {
            $extraServices[] = [
                'id' => $extraService->getID(),
                // OrderConfirmation.jsx reads both keys depending on where it renders the item.
                'name' => $extraService->title ?? '',
                'title' => $extraService->title ?? '',
                'price' => (float) ($extraService->price ?? 0),
            ];
        }

        return $extraServices;
    }

    /**
     * Decode the appointment's extra_services column into a plain id list.
     *
     * @param mixed $extraServices
     * @return array
     */
    private function getExtraServiceIds($extraServices): array
    {
        if (is_string($extraServices)) {
            $decoded = json_decode($extraServices, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $extraServices = $decoded;
            }
        }

        if (!is_array($extraServices)) {
            return [];
        }

        $ids = [];
        foreach ($extraServices as $extraService) {
            if (is_array($extraService)) {
                $extraService = $extraService['id'] ?? $extraService['extra_service_id'] ?? null;
            }
            $id = intval($extraService);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Handle the REST API request.
     *
     * @param WP_REST_Request $request REST request instance.
     * @return WP_REST_Response|WP_Error
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $orderId = (int) $request->get_param('order_id');

        $order = OrderModel::find($orderId);
        if (!$order) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 404,
                message: esc_html__('Order not found', 'rox-appointment-booking'),
                headers: ['status' => 404]
            );
        }

        // Require proof of ownership before handing back a customer's
        // name/email/phone. Defaults to DENIED: order_id is a sequential
        // auto-increment integer, not a secret, so on its own it would let
        // anyone enumerate every customer's PII. The only legitimate caller
        // is the return leg of a redirect-based gateway, and Pro's
        // WooCommerceStatusSyncService::verifyConfirmationAccess() grants
        // access there against WooCommerce's own validated order key.
        $accessGranted = apply_filters('rox_appointment_booking_booking_confirmation_access', false, $orderId, $request);

        // Second grant path: a logged-in customer pulling up their own order.
        // Covers the flows the WooCommerce filter deliberately skips (Stripe /
        // Pay Later, where there is no wc order key to validate against) and is
        // real ownership rather than a bearer token, so page caching can't
        // stale it out.
        $customer = $order->customer_id ? CustomerModel::find($order->customer_id) : null;
        if (!$accessGranted && is_user_logged_in() && $customer) {
            $accessGranted = (int) $customer->wp_user_id === get_current_user_id();
        }

        if (!$accessGranted) {
            return rox_appointment_booking_rest_response(
                data: null,
                code: 403,
                message: esc_html__('You do not have access to this booking confirmation.', 'rox-appointment-booking'),
                headers: ['status' => 403]
            );
        }

        $payment = PaymentModel::query()->where('order_id', $orderId)->first();

        $bookingIds = $order->getBookingIds();
        $appointments = !empty($bookingIds) ? AppointmentModel::whereIn('id', $bookingIds)->get() : [];

        $locationModelClass = '\\RoxAppointmentBookingPro\\Modules\\Location\\Data\\LocationModel';
        $locationModelAvailable = class_exists($locationModelClass);

        $bookings = [];
        foreach ($appointments as $appointment) {
            $service = $appointment->service_id ? ServiceModel::find($appointment->service_id) : null;
            $agent = $appointment->agent_id ? AgentModel::find($appointment->agent_id) : null;
            $location = ($locationModelAvailable && $appointment->location_id)
                ? $locationModelClass::find($appointment->location_id)
                : null;

            $extraServiceIds = $this->getExtraServiceIds($appointment->extra_services ?? []);

            $bookings[] = [
                'id' => $appointment->getID(),
                'date' => $appointment->date,
                'start_time' => $appointment->start_time ? gmdate('H:i', strtotime($appointment->start_time)) : '',
                'service' => [
                    'name' => $service->title ?? '',
                    'price' => \RoxAppointmentBooking\Supports\Pricing\ServicePrice::forAppointment($appointment, $service),
                    // Lets the receipt list the price change as its own line, when customers may see it.
                    'base_price' => \RoxAppointmentBooking\Supports\Pricing\ServicePrice::basePriceFor($appointment, $service),
                    'price_adjustments' => \RoxAppointmentBooking\Supports\Pricing\ServicePrice::customerAdjustments(
                        \RoxAppointmentBooking\Supports\Pricing\ServicePrice::adjustmentsFor($appointment)
                    ),
                ],
                'employee' => [
                    'name' => $agent->full_name ?? '',
                    'thumbnail' => ($agent && $agent->thumbnail_id) ? wp_get_attachment_url($agent->thumbnail_id) : '',
                ],
                'extraServices' => $this->buildExtraServiceDetails($extraServiceIds),
                'location' => $location ? [
                    'name' => $location->getName(),
                    'iconPath' => $location->thumbnail_id ? wp_get_attachment_url($location->thumbnail_id) : '',
                ] : null,
            ];
        }

        $couponData = null;
        if (!empty($order->coupon_code) && (float) ($order->discount_amount ?? 0) > 0) {
            $couponData = [
                'couponCode' => $order->coupon_code,
                'discountAmount' => (float) $order->discount_amount,
            ];
        }

        return rox_appointment_booking_rest_response(
            data: [
                'customer' => [
                    'id' => $customer ? $customer->getID() : null,
                    'first_name' => $customer->first_name ?? '',
                    'last_name' => $customer->last_name ?? '',
                    'email' => $customer->email ?? '',
                    'phone' => $customer->phone ?? '',
                ],
                'bookings' => $bookings,
                'bookingResponse' => [
                    // OrderConfirmation.jsx computes "Balance Due" as
                    // total_amount - amountPaid; without total_amount here it
                    // falls back to showing the untouched gross, so a
                    // redirect-gateway (Mollie / WooCommerce) return renders a
                    // Balance Due even after a full payment. Deposit fields are
                    // included for the same component's "Deposit Paid" row.
                    'order' => [
                        'order_id' => $order->getID(),
                        'total_amount' => (float) ($order->total_amount ?? 0),
                        'amount_due_later' => (float) ($order->amount_due_later ?? 0),
                        'deposit_amount' => (float) ($order->deposit_amount ?? 0),
                    ],
                    'payment' => [
                        'status' => $payment->status ?? '',
                        'amount' => (float) ($payment->amount ?? $order->total_amount ?? 0),
                    ],
                ],
                'appliedCouponData' => $couponData,
            ],
            message: esc_html__('Booking confirmation retrieved successfully', 'rox-appointment-booking')
        );
    }
}
