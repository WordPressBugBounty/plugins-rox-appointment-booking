<?php

namespace RoxAppointmentBooking\Supports\Pricing;

defined('ABSPATH') || exit;

use RoxAppointmentBooking\Modules\Service\Data\ServiceModel;

/**
 * Class ServicePrice
 *
 * @package RoxAppointmentBooking\Supports\Pricing
 * @description The one place a service's price for a booking is worked out and read back.
 */
class ServicePrice
{
    /**
     * Filter an add-on answers to adjust a service's price for a date and time.
     */
    public const FILTER_QUOTE = 'rox_appointment_booking_service_price_quote';

    /**
     * Filter an add-on answers to tell the booking panel prices depend on date and time.
     */
    public const FILTER_ENABLED = 'rox_appointment_booking_dynamic_pricing_enabled';

    /**
     * Filter an add-on answers to show customers a price adjustment as its own line.
     */
    public const FILTER_SHOW_ADJUSTMENT = 'rox_appointment_booking_show_price_adjustment';

    /**
     * Filter an add-on answers to name the price adjustment line customers see.
     */
    public const FILTER_ADJUSTMENT_LABEL = 'rox_appointment_booking_price_adjustment_label';

    /**
     * The price of one service booked at a date and start time.
     *
     * @param ServiceModel|object|null $service   Service being booked.
     * @param string|null              $date      Booking date, `Y-m-d`, site-local.
     * @param string|null              $startTime Start time as `H:i(:s)` or a datetime.
     * @param array                    $context   agent_id, location_id and source.
     * @return array{base_price: float, unit_price: float, adjustments: array}
     */
    public static function quote($service, ?string $date, ?string $startTime, array $context = []): array
    {
        $base  = $service ? max(0.0, round((float) ($service->price ?? 0), 2)) : 0.0;
        $quote = ['base_price' => $base, 'unit_price' => $base, 'adjustments' => []];
        $day   = self::date($date);

        if (!$service || $day === null) {
            return $quote;
        }

        /**
         * Adjust a service's price for the date and time it is booked.
         *
         * @param array  $quote     base_price, unit_price, adjustments.
         * @param object $service   Service being booked.
         * @param string $date      Booking date, `Y-m-d`.
         * @param string $startTime Start time, `H:i:s`, or '' when unknown.
         * @param array  $context   agent_id, location_id and source.
         */
        $filtered = apply_filters(self::FILTER_QUOTE, $quote, $service, $day, self::time($startTime), $context);

        return self::normalise($filtered, $base);
    }

    /**
     * Whether service prices can change with the date and time.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        return (bool) apply_filters(self::FILTER_ENABLED, false);
    }

    /**
     * Whether customers see a price adjustment as its own line; otherwise they see only the adjusted price.
     *
     * @return bool
     */
    public static function showAdjustment(): bool
    {
        return (bool) apply_filters(self::FILTER_SHOW_ADJUSTMENT, false);
    }

    /**
     * The name of the price adjustment line customers see.
     *
     * @return string
     */
    public static function adjustmentLabel(): string
    {
        $default = __('Adjustment', 'rox-appointment-booking');
        $label   = sanitize_text_field((string) apply_filters(self::FILTER_ADJUSTMENT_LABEL, $default));

        return $label !== '' ? $label : $default;
    }

    /**
     * Adjustments as a customer may see them: none while hidden, otherwise one entry under the shown label.
     *
     * @param array $adjustments Adjustments from quote() or adjustmentsFor().
     * @return array<int, array{title: string}>
     */
    public static function customerAdjustments(array $adjustments): array
    {
        if (empty($adjustments) || !self::showAdjustment()) {
            return [];
        }

        return [['title' => self::adjustmentLabel()]];
    }

    /**
     * A booking's whole price change as a customer may see it, or null while hidden.
     *
     * @param object|null $appointment Booking row.
     * @param object|null $service     Its service, when already loaded.
     * @return array{title: string, amount: float}|null
     */
    public static function customerAdjustmentLine($appointment, $service = null): ?array
    {
        $shown = self::customerAdjustments(self::adjustmentsFor($appointment));

        if (empty($shown)) {
            return null;
        }

        $change = round(self::forAppointment($appointment, $service) - self::basePriceFor($appointment, $service), 2);

        return $change == 0.0 ? null : ['title' => $shown[0]['title'], 'amount' => $change];
    }

    /**
     * The booking columns that record a quote.
     *
     * @param array $quote Result of quote().
     * @return array{service_price: float, price_adjustments: array|null}
     */
    public static function columns(array $quote): array
    {
        return [
            'service_price'     => (float) $quote['unit_price'],
            'price_adjustments' => empty($quote['adjustments']) ? null : $quote['adjustments'],
        ];
    }

    /**
     * The service price a booking was charged.
     *
     * @param object|null $appointment Booking row.
     * @param object|null $service     Its service, when already loaded.
     * @return float
     */
    public static function forAppointment($appointment, $service = null): float
    {
        $stored = $appointment->service_price ?? null;

        if ($stored !== null && $stored !== '') {
            return max(0.0, round((float) $stored, 2));
        }

        // Bookings made before prices were recorded use the live price.
        if ($service === null && !empty($appointment->service_id)) {
            $service = ServiceModel::find((int) $appointment->service_id);
        }

        return $service ? max(0.0, round((float) ($service->price ?? 0), 2)) : 0.0;
    }

    /**
     * The adjustments that changed a booking's price.
     *
     * @param object|null $appointment Booking row.
     * @return array<int, array{title: string, price_after: float}>
     */
    public static function adjustmentsFor($appointment): array
    {
        $stored = $appointment->price_adjustments ?? null;

        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }

        return is_array($stored) ? self::cleanAdjustments($stored) : [];
    }

    /**
     * The service price a booking started from, before any adjustment.
     *
     * @param object|null $appointment Booking row.
     * @param object|null $service     Its service, when already loaded.
     * @return float
     */
    public static function basePriceFor($appointment, $service = null): float
    {
        $adjustments = self::adjustmentsFor($appointment);

        if (empty($adjustments)) {
            return self::forAppointment($appointment, $service);
        }

        if ($adjustments[0]['price_before'] !== null) {
            return $adjustments[0]['price_before'];
        }

        // Recorded without a starting price: the service's current price is the best guess.
        if ($service === null && !empty($appointment->service_id)) {
            $service = ServiceModel::find((int) $appointment->service_id);
        }

        return $service ? max(0.0, round((float) ($service->price ?? 0), 2)) : 0.0;
    }

    /**
     * Each adjustment as a price-breakdown line: its title and how much it added or took off.
     *
     * @param object|null $appointment Booking row.
     * @param object|null $service     Its service, when already loaded.
     * @return array<int, array{title: string, amount: float}>
     */
    public static function adjustmentLines($appointment, $service = null): array
    {
        $previous = self::basePriceFor($appointment, $service);
        $lines    = [];

        foreach (self::adjustmentsFor($appointment) as $adjustment) {
            $before   = $adjustment['price_before'] ?? $previous;
            $lines[]  = [
                'title'  => $adjustment['title'],
                'amount' => round($adjustment['price_after'] - $before, 2),
            ];
            $previous = $adjustment['price_after'];
        }

        return $lines;
    }

    /**
     * A price change with its sign, e.g. "+$27.00" or "-$30.00".
     *
     * @param float  $amount The change.
     * @param string $symbol Currency symbol.
     * @return string
     */
    public static function formatChange(float $amount, string $symbol): string
    {
        return ($amount < 0 ? '-' : '+') . $symbol . number_format(abs($amount), 2, '.', ',');
    }

    /**
     * A filter answer made safe to store and charge.
     *
     * @param mixed $quote Filter result.
     * @param float $base  Base price.
     * @return array{base_price: float, unit_price: float, adjustments: array}
     */
    private static function normalise($quote, float $base): array
    {
        if (!is_array($quote)) {
            return ['base_price' => $base, 'unit_price' => $base, 'adjustments' => []];
        }

        $unit = is_numeric($quote['unit_price'] ?? null) ? (float) $quote['unit_price'] : $base;

        return [
            'base_price'  => $base,
            'unit_price'  => max(0.0, round($unit, 2)),
            'adjustments' => self::cleanAdjustments(is_array($quote['adjustments'] ?? null) ? $quote['adjustments'] : []),
        ];
    }

    /**
     * Adjustment entries reduced to plain scalars.
     *
     * @param array $adjustments Raw entries.
     * @return array
     */
    private static function cleanAdjustments(array $adjustments): array
    {
        $clean = [];

        foreach ($adjustments as $adjustment) {
            if (!is_array($adjustment)) {
                continue;
            }

            $clean[] = [
                'id'               => (int) ($adjustment['id'] ?? 0),
                'title'            => sanitize_text_field((string) ($adjustment['title'] ?? '')),
                'type'             => sanitize_key((string) ($adjustment['type'] ?? '')),
                'adjustment_type'  => sanitize_key((string) ($adjustment['adjustment_type'] ?? '')),
                'adjustment_value' => round((float) ($adjustment['adjustment_value'] ?? 0), 2),
                'price_before'     => is_numeric($adjustment['price_before'] ?? null) ? max(0.0, round((float) $adjustment['price_before'], 2)) : null,
                'price_after'      => max(0.0, round((float) ($adjustment['price_after'] ?? 0), 2)),
            ];
        }

        return $clean;
    }

    /**
     * A `Y-m-d` date, or null.
     *
     * @param string|null $value Date, or a datetime whose date part is used.
     * @return string|null
     */
    public static function date(?string $value): ?string
    {
        $date = substr(trim((string) $value), 0, 10);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : null;
    }

    /**
     * A `H:i:s` time, or '' when there is no valid one.
     *
     * @param string|null $value Time as `H:i(:s)` or a datetime whose time part is used.
     * @return string
     */
    public static function time(?string $value): string
    {
        $value = trim((string) $value);

        if (preg_match('/(?:^|\s|T)(\d{1,2}):(\d{2})(?::(\d{2}))?/', $value, $parts) !== 1) {
            return '';
        }

        $hour   = (int) $parts[1];
        $minute = (int) $parts[2];
        $second = isset($parts[3]) && $parts[3] !== '' ? (int) $parts[3] : 0;

        if ($hour > 23 || $minute > 59 || $second > 59) {
            return '';
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }
}
