<?php

namespace RoxAppointmentBooking\Modules\Agent\Data;

defined('ABSPATH') || exit;

use RoxAppointmentBooking\Supports\Abstracts\AbstractModel;

/**
 * Class AgentModel
 *
 * @package RoxAppointmentBooking\Modules\Agent\Data
 * @description Represents an agent in the system.
 */
class AgentModel extends AbstractModel
{
    /**
     * Agent table name.
     *
     * @var string
     */
    protected $table = ROX_APPOINTMENT_BOOKING_DB_PREFIX . ROX_APPOINTMENT_BOOKING_PREFIX . '_agent';

    /**
     * Mass-assignable attributes.
     *
     * @var array
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'title',
        'email',
        'phone',
        'allow_to_login',
        'thumbnail_id',
        'location_id',
        'weekly_schedule',
        'holiday',
        'special_days',
        // "Special days only" brings one more column, claimed by the plugin
        // that owns it through rox_appointment_booking_model_fillable. It stays
        // out of this list so a site without that plugin — which has no such
        // column — can never be made to write it. The cast below is a name only.
        'internal_notes',
        'experience_years',
        'certifications',
        'bio',
        'social_profiles',
        'status',
        'language',
    ];

	/**
	 * Attribute cast rules.
	 *
	 * @var array
	 */
    protected $casts = [
        'allow_to_login' => 'boolean',
        'special_days_only' => 'boolean',
        'thumbnail_id' => 'integer',
        'location_id' => 'integer',
        'rating' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Check if agent can login
     *
     * @return bool
     */
    public function canLogin(): bool
    {
        return !empty($this->allow_to_login);
    }

    /**
     * Get full name by combining first and last name
     *
     * @return string
     */
    public function getFullName(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));
    }

    /**
     * Get full_name attribute for backward compatibility
     *
     * @return string
     */
    public function getFullNameAttribute(): string
    {
        return $this->getFullName();
    }

    /**
     * Check if agent is active
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Scope to get only active agents
     *
     * @param $query
     * @return mixed
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}