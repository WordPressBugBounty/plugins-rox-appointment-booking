<?php

namespace RoxAppointmentBooking\Modules\Appointment\Data;

defined('ABSPATH') || exit;

use RoxAppointmentBooking\Supports\Abstracts\AbstractModel;

/**
 * Class AppointmentModel
 * 
 * @package RoxAppointmentBooking\Modules\Appointment\Data
 * @description Represents an appointment in the system.
 */
class AppointmentModel extends AbstractModel
{
    /**
     * Appointment table name.
     *
     * @var string
     */
    protected $table = ROX_APPOINTMENT_BOOKING_DB_PREFIX . ROX_APPOINTMENT_BOOKING_PREFIX . '_booking';

    /**
     * Mass-assignable attributes.
     *
     * @var array
     */
    protected $fillable = [
        'location_id',
        'category_id',
        'service_details',
        'service_id',
        'extra_services',
        'agent_id',
        'customer_id',
        'date',
        'start_time',
        'end_time',
        // The buffer a booking was written with, and the stretch of schedule it
        // blocks: claimed by the plugin that owns those columns through
        // rox_appointment_booking_model_fillable, exactly like the service row.
        'coupon_id',
        'purchase_details',
        // The service price this booking was charged, and any adjustments behind it.
        'service_price',
        'price_adjustments',
        'status',
        'payment_status',
        'total_attendees',
        'customer_timezone',
        'internal_notes',
        'send_notification',
        'reminder_notification',
        'reminder_sent_customer_at',
        'reminder_sent_agent_at',
        'created_at',
        'updated_at',
    ];

    /**
     * Attribute cast rules.
     *
     * @var array
     */
    protected $casts = [
        'service_details' => 'json',
        'extra_services' => 'json',
        'purchase_details' => 'json',
        'price_adjustments' => 'json',
        'service_id' => 'int',
        'agent_id' => 'int',
        'customer_id' => 'int',
        'total_attendees' => 'int',
        'buffer_before' => 'int',
        'buffer_after' => 'int',
        'location_id' => 'int',
        'category_id' => 'int',
    ];

    /**
     * Get the default values for the model attributes.
     * 
     * @return array
     */
    public static function getDefaults(): array
    {
        return [
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'total_attendees' => 0,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
    }
}