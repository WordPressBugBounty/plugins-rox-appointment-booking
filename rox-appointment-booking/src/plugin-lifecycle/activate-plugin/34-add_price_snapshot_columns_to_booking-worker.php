<?php
defined('ABSPATH') || exit;

global $wpdb;

// The service price a booking was charged and any adjustments behind it; NULL on older rows means "use the live price".
$rox_appointment_booking_price_table = $wpdb->prefix . ROX_APPOINTMENT_BOOKING_PREFIX . '_booking';

$rox_appointment_booking_price_columns = [
    'service_price'     => 'DECIMAL(10,2) DEFAULT NULL',
    'price_adjustments' => 'JSON DEFAULT NULL',
];

foreach ($rox_appointment_booking_price_columns as $rox_appointment_booking_price_column => $rox_appointment_booking_price_definition) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema migration on activation; the table name comes from a constant
    $rox_appointment_booking_price_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$rox_appointment_booking_price_table}` LIKE %s", $rox_appointment_booking_price_column));

    if (empty($rox_appointment_booking_price_exists)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema migration on activation; names come from constants above
        $wpdb->query("ALTER TABLE `{$rox_appointment_booking_price_table}` ADD COLUMN `{$rox_appointment_booking_price_column}` {$rox_appointment_booking_price_definition}");
    }
}
