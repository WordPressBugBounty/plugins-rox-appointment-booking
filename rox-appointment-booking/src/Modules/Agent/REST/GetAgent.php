<?php

namespace RoxAppointmentBooking\Modules\Agent\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use RoxAppointmentBooking\Supports\Abstracts\AbstractREST;
use RoxAppointmentBooking\Supports\Access\Permissions;
use RoxAppointmentBooking\Supports\Traits\RoxAppointmentBookingFilter;
use RoxAppointmentBooking\Modules\Agent\Data\AgentModel;
use RoxAppointmentBooking\Modules\RelationshipModel\Data\ServiceAgentRelationModel;

/**
 * Class GetAgent
 *
 * @package RoxAppointmentBooking\Modules\Agent\REST
 * @description Handles retrieving list of agents and single agent via REST API.
 */
class GetAgent extends AbstractREST
{
    use RoxAppointmentBookingFilter;

    /**
     * Whether the endpoint should be loaded.
     *
     * @var bool
     */
    public static $loadable = true;
    /**
     * REST route for listing agents.
     *
     * @var string
     */
    public static string $route = '/agent(?:/(?P<id>\d+))?';
    /**
     * Usable route template for docs.
     *
     * @var string
     */
    public static string $usableRoute = '/agent/';

    /**
     * Gets HTTP methods for the route.
     *
     * @return string|array
     */
    protected function getMethods(): string|array
    {
        return 'GET';
    }

    /**
     * Defines searchable fields for the filter helper.
     *
     * @return array
     */
    protected function getSearchableFields(): array
    {
        return ['id', 'first_name', 'last_name', 'email', 'phone', 'title','bio'];
    }

    /**
     * Check user permissions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request
     *
     * @return bool
     */
    public function permissionCheck(WP_REST_Request $request): bool
    {
        if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return false;
        }

        if (!is_user_logged_in() || !Permissions::can('agent.view')) {
            return false;
        }

        return true;
    }

    /**
     * Formats agent data for list or detail responses.
     *
     * @param AgentModel $agent
     * @param bool $detailed
     * @param string $mode
     * @param bool $withAvatar
     * @return array
     */
    protected function getAgentData(AgentModel $agent, bool $detailed = false, string $mode = 'default', bool $withAvatar = false): array
    {
        if ($mode === 'list') {
            $data = [
                'value' => $agent->getID(),
                'label' => $agent->getFullName(),
            ];
            // Add thumbnail if with_avatar is true
            if ($withAvatar && !empty($agent->thumbnail_id)) {
                $data['thumbnail'] = wp_get_attachment_url($agent->thumbnail_id);
            }
            return $data;
        }
        $data = [
            'id' => $agent->getID(),
            'agent' => [
                'name' => $agent->getFullName(),
                'thumbnail' => $agent->thumbnail_id ? wp_get_attachment_url($agent->thumbnail_id) : '',
            ],
            'email' => $agent->email,
            'phone' => $agent->phone,
            'status' => $agent->status ?? 'active',
        ];
        if ($detailed) {
            $data = array_merge($data, [
                'thumbnail_id' => $agent->thumbnail_id ?? null,
                'first_name' => $agent->first_name ?? null,
                'last_name' => $agent->last_name ?? null,
                'full_name' => $agent->getFullName(),
                'title' => $agent->title ?? null,
                'location_id' => $agent->location_id ?? null,
                'location_option' => $this->getLocationOption($agent->location_id ?? null), // {value,label} so the form's Location select shows a label even without the Pro list endpoint
                'service_ids' => ServiceAgentRelationModel::query()
                    ->where('agent_id', $agent->getID())
                    ->pluck('service_id')
                    ->toArray(),
                // `?? []` guards against a stored empty string (not DB NULL) — json_decode('')
                // returns null (invalid JSON), which crashed the Scheduler/FieldRepeater
                // components expecting an array.
                'weekly_schedule' => json_decode($agent->weekly_schedule ?? '[]', true) ?? [],
                'special_days' => json_decode($agent->special_days ?? '[]', true) ?? [],
                'availability' => $agent->availability ?? [],
                'holiday' => json_decode($agent->holiday ?? '[]', true) ?? [],
                'internal_notes' => $agent->internal_notes ?? null,
                'allow_to_login' => (bool)$agent->allow_to_login,
                'user_type' => !empty($agent->wp_user_id) ? 'existing' : ($agent->user_type ?? null),
                'existing_user' => !empty($agent->wp_user_id) ? (($user = get_userdata($agent->wp_user_id)) ? $user->user_login : null) : null,
                'experience_years' => $agent->experience_years ?? null,
                'certifications' => $agent->certifications ?? null,
                'bio' => $agent->bio ?? null,
                'social_profiles' => json_decode($agent->social_profiles ?? '[]', true) ?? [],
            ]);
        }

        /**
         * Filter the agent payload.
         *
         * Lets the plugin that owns an agent add-on column put it on the wire
         * without this endpoint having to know the column exists — the
         * "special days only" switch arrives this way.
         *
         * @param array $data     Payload as built above.
         * @param object $agent   Agent row.
         * @param bool $detailed  Whether the detailed payload was requested.
         */
        return apply_filters('rox_appointment_booking_agent_payload', $data, $agent, $detailed);
    }

    /**
     * Get a {value,label} pair for a location ID.
     *
     * Reads the `rox_appointment_location` table directly (created by core on
     * activation) instead of going through the Pro-only Location REST endpoint,
     * so the label resolves even when the Pro plugin isn't active.
     *
     * @param int|null $locationId
     * @return array|null
     */
    private function getLocationOption($locationId): ?array
    {
        if (empty($locationId)) {
            return null;
        }

        global $wpdb;
        $table = ROX_APPOINTMENT_BOOKING_DB_PREFIX . ROX_APPOINTMENT_BOOKING_PREFIX . '_location';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No core Location model exists; table is created by core regardless of Pro.
        $title = $wpdb->get_var($wpdb->prepare("SELECT title FROM $table WHERE id = %d", $locationId));

        if ($title === null) {
            return null;
        }

        return [
            'value' => (int) $locationId,
            'label' => $title,
        ];
    }

	/**
	 * Handles agent list or single agent requests.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = $request->get_param('id');
        if ($id) {
            $agent = AgentModel::find($id);
            if (!$agent) {
                return rox_appointment_booking_rest_response(
                    data : null,
                    code : 404,
                    message : esc_html__('Agent not found', 'rox-appointment-booking'),
                    headers : ['status' => 404]
                );
            }
            return rox_appointment_booking_rest_response(
                data : $this->getAgentData($agent, true),
                message : esc_html__('Agent retrieved successfully', 'rox-appointment-booking')
            );
        }
        $pagination = $this->getPaginationParams($request);
        $mode = $request->get_param('mode') ?? 'default';
        $service_id =  $request->get_param('service') ?? $request->get_param('service_id') ?? null;
        $with_avatar = filter_var($request->get_param('with_avatar'), FILTER_VALIDATE_BOOLEAN);
        // Keeps agents that don't provide the service in the list instead of filtering
        // them out; each one is flagged with `assigned` so the caller can tell them apart.
        $include_unassigned = filter_var($request->get_param('include_unassigned'), FILTER_VALIDATE_BOOLEAN);

        $query = AgentModel::query();

        // Agents already related to the requested service.
        $assignedIds = [];

        // Filter by service if service_id is provided
        if (!empty($service_id)) {
            // Get agent IDs that belong to the specified service
            $assignedIds = array_map('intval', ServiceAgentRelationModel::where('service_id', $service_id)
                ->pluck('agent_id')
                ->toArray());

            if (!$include_unassigned) {
                // Filter agents by the IDs found in the service relation
                if (!empty($assignedIds)) {
                    $query->whereIn('id', $assignedIds);
                } else {
                    // If no agents found for this service, return empty result
                    $query->where('id', 0);
                }
            }
        }
        
        $query = $this->applyFilters($request, $query);
        
        $total = $query->count();
        // List mode feeds select dropdowns (optionsapi): return every matching
        // agent so an already-selected value always has a matching option/label.
        // The paginated default mode still drives the table view.
        if ($mode === 'list') {
            $agents = $query->orderBy('created_at', 'DESC')->get();
        } else {
            $agents = $query->offset(($pagination['page'] - 1) * $pagination['per_page'])
                             ->limit($pagination['per_page'])
                             ->orderBy('created_at', 'DESC')
                             ->get();
        }
        $data = [];
        
        // If mode is list, return minimal data for dropdowns, otherwise return detailed data
        if ($mode === 'list') {
            foreach ($agents as $agent) {
                $row = $this->getAgentData($agent, false, 'list', $with_avatar);
                if (!empty($service_id)) {
                    $row['assigned'] = in_array((int) $agent->getID(), $assignedIds, true);
                }
                $data[] = $row;
            }

            // Agents who already provide the service come first; the sort is stable, so
            // each group keeps its created_at order.
            if (!empty($service_id) && $include_unassigned) {
                usort($data, function ($a, $b) {
                    return $b['assigned'] <=> $a['assigned'];
                });
            }
        } else {
            foreach ($agents as $agent) {
                $data[] = $this->getAgentData($agent);
            }
        }
        
        return rox_appointment_booking_rest_response(
            data : $data,
            message : esc_html__('Agents retrieved successfully', 'rox-appointment-booking'),
            options : $this->buildPaginationMeta($total, $pagination['page'], $pagination['per_page'])
        );
    }
}