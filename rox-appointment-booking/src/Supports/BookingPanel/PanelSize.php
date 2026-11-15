<?php

namespace RoxAppointmentBooking\Supports\BookingPanel;

if (!defined('ABSPATH')) exit;

/**
 * Size and alignment helpers for the booking panel shortcode's attributes.
 *
 * Each value ends up in the mount node's inline `style` or in an attribute the
 * stylesheet selects on, so only a known keyword or a number with a known unit
 * may pass.
 *
 * @package RoxAppointmentBooking
 * @subpackage Supports\BookingPanel
 * @since 1.0.0
 */
class PanelSize
{
    /**
     * Where the panel may sit in its container.
     *
     * @var string[]
     */
    public const ALIGNS = ['left', 'center', 'right'];

    /**
     * Units a width may be given in.
     *
     * @var string[]
     */
    protected const WIDTH_UNITS = ['px', '%', 'vw', 'em', 'rem'];

    /**
     * Units a height may be given in. No percentage: the panel's container has
     * no height of its own for one to resolve against.
     *
     * @var string[]
     */
    protected const HEIGHT_UNITS = ['px', 'vh', 'em', 'rem'];

    /**
     * Sanitises the panel width. `full` is shorthand for the container's width.
     *
     * @param mixed $value Raw width, e.g. "full", "100%" or "1100px".
     * @return string CSS length, or '' to keep the design's own width.
     */
    public static function width($value): string
    {
        $value = self::text($value);

        return $value === 'full' ? '100%' : self::length($value, self::WIDTH_UNITS);
    }

    /**
     * Sanitises the panel height.
     *
     * @param mixed $value Raw height, e.g. "700px" or "80vh".
     * @return string CSS length, or '' to keep the design's own height.
     */
    public static function height($value): string
    {
        return self::length(self::text($value), self::HEIGHT_UNITS);
    }

    /**
     * Sanitises the panel alignment against the whitelist.
     *
     * @param mixed $value Raw alignment.
     * @return string One of ALIGNS, or '' to keep the design's own position.
     */
    public static function align($value): string
    {
        $value = self::text($value);

        return in_array($value, self::ALIGNS, true) ? $value : '';
    }

    /**
     * Validates a CSS length. A unitless number is read as pixels.
     *
     * @param string   $value Trimmed, lower-cased length.
     * @param string[] $units Units the length may carry.
     * @return string Sanitised length, or '' when unusable.
     */
    protected static function length(string $value, array $units): string
    {
        $number = '\d+(\.\d+)?';

        if (preg_match('/^' . $number . '$/', $value)) {
            return (float) $value > 0 ? $value . 'px' : '';
        }

        $pattern = '/^(' . $number . ')(' . implode('|', $units) . ')$/';

        // A zero size would hide the panel, so it is treated as unset.
        return preg_match($pattern, $value, $matches) && (float) $matches[1] > 0 ? $value : '';
    }

    /**
     * Reads an attribute as a trimmed, lower-cased string.
     *
     * @param mixed $value Raw attribute.
     * @return string
     */
    protected static function text($value): string
    {
        return is_scalar($value) ? strtolower(trim((string) $value)) : '';
    }
}
