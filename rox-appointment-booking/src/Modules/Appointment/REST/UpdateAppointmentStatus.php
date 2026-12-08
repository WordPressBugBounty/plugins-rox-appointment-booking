<?php

namespace RoxAppointmentBooking\Modules\Appointment\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use RoxAppointmentBooking\Supports\Access\Permissions;
use RoxAppointmentBooking\Modules\Appointment\Data\AppointmentModel;
use RoxAppointmentBooking\Modules\Appointment\Services\AppointmentService;

/**
 * Class UpdateAppointmentStatus
 *
 * @package RoxAppointmentBooking\Modules\Appointment\REST
 * @description Changes only an appointment's status — the one-click actions in
 * the appointment view (e.g. "Mark as No-show"). The full save route re-derives
 * the end time, buffer and price from what it is sent, which a status change
 * must never touch, so this route writes the status alone and then runs the
 * same follow-ups an edit does: order status sync, the
 * `rox_appointment_booking_after_appointment_saved` action, and the status
 * notification and e-mail.
 */
class UpdateAppointmentStatus extends SaveAppointment
{
    /**
     * Whether the endpoint should be loaded.
     *
     * @var bool
     */
    public static $loadable = true;

    /**
     * REST route for changing an appointment's status.
     *
     * @var string
     */
    public static string $route = '/appointment/(?P<id>\d+)/status';

    /**
     * Usable route template for docs.
     *
     * @var string
     */
    public static string $usableRoute = '/appointment/{id}/status';

    /**
     * Get the methods allowed for this route.
     *
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return 'POST';
    }

    /**
     * Changing a status is its own grant, separate from editing the booking.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    public function permissionCheck(WP_REST_Request $request): bool
    {
        if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return false;
        }

        return is_user_logged_in() && Permissions::can('appointment.change_status');
    }

    /**
     * Save the new status and run the follow-ups of a status change.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        $status = sanitize_key((string) $request->get_param('status'));

        $known = array_column(rox_appointment_booking_appointment_statuses(), 'value');
        if (!in_array($status, $known, true)) {
            return new WP_Error(
                'invalid_appointment_status',
                esc_html__('Unknown appointment status.', 'rox-appointment-booking'),
                ['status' => 400]
            );
        }

        $appointment = AppointmentModel::find($id);
        if (!$appointment) {
            return new WP_Error(
                'appointment_not_found',
                esc_html__('Appointment not found', 'rox-appointment-booking'),
                ['status' => 404]
            );
        }

        // A role limited to its own bookings (an agent) may only change those.
        if (Permissions::scopeFor('appointment') !== Permissions::SCOPE_ALL) {
            $currentAgentId = AppointmentService::getCurrentAgentId();
            if (!$currentAgentId || (int) $appointment->agent_id !== (int) $currentAgentId) {
                return new WP_Error(
                    'appointment_forbidden',
                    esc_html__('You are not allowed to change this appointment.', 'rox-appointment-booking'),
                    ['status' => 403]
                );
            }
        }

        $oldStatus = $appointment->status;

        if ($oldStatus !== $status) {
            $appointment->update(['status' => $status]);

            $this->syncRelatedOrderStatus($id, $status);

            /** This action is documented in SaveAppointment::handleRequest(). */
            do_action('rox_appointment_booking_after_appointment_saved', $appointment, false, $oldStatus);

            (new AppointmentService())->sendStatusChangeNotification($appointment, $status);
        }

        return rox_appointment_booking_rest_response(
            data: ['id' => $id, 'status' => $status, 'previous_status' => $oldStatus],
            message: esc_html__('Appointment status updated', 'rox-appointment-booking')
        );
    }
}
