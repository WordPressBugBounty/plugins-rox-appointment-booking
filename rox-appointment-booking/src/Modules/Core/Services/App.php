<?php

/**
 * Class AppPage
 * 
 * @package RoxAppointmentBooking
 * @subpackage Modules\ElementorWidgetBuilder\Services
 * @since 1.0.0
 *
 * Handles the admin menu pages and assets for the Rox Appointment Booking plugin.
 * Creates and manages the main plugin menu, dashboard, and widget builder pages.
 */

namespace RoxAppointmentBooking\Modules\Core\Services;

use RoxAppointmentBooking\Supports\Assets;
use RoxAppointmentBooking\Supports\Access\Permissions;
use RoxAppointmentBooking\Modules\UserManagement\Util\UserInfo;
use RoxAppointmentBooking\Modules\Service\Services\ServiceService;

if (! defined('ABSPATH')) exit; // Exit if accessed directly


class App
{
    /**
     * Whether the service should be loadable.
     *
     * @var bool
     */
    public static $loadable = true;

    /**
     * Admin menu page title.
     *
     * @var string
     */
    private string $page_title = 'Dashboard';
    /**
     * Admin menu label.
     *
     * @var string
     */
    private string $menu_title = 'Rox Appointment';
    /**
     * Capability required to access the menu.
     *
     * @var string
     */
    private string $capability = 'read';
    /**
     * Admin menu slug.
     *
     * @var string
     */
    private string $menu_slug = 'rox-appointment-booking-dashboard';
    /**
     * Dashboard page title.
     *
     * @var string
     */
    private string $dashboard_page_title = 'Dashboard';
    /**
     * Dashboard menu label.
     *
     * @var string
     */
    private string $dashboard_menu_title = 'Dashboard';
    /**
     * Constructor.
     * 
     * Initializes the class by registering WordPress admin menu and asset hooks.
     */
    public function __construct()
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets'], 100);
        add_action('admin_init', [$this, 'maybeRedirectToOnboard']);
        add_action('in_admin_header', [$this, 'removeOtherPluginNotices'], 1);
        add_filter('upload_mimes', [$this, 'allowSvgUpload']);
        add_filter('wp_check_filetype_and_ext', [$this, 'fixSvgFiletype'], 10, 4);
    }

    /**
     * Allows SVG uploads for admins. WordPress core excludes image/svg+xml
     * from the default mime allowlist, so the media library rejects .svg
     * files (needed for uploading SVG icons) without this.
     *
     * @param array $mimes Allowed mime types keyed by file extension.
     * @return array
     */
    public function allowSvgUpload(array $mimes): array
    {
        if (current_user_can('manage_options')) {
            $mimes['svg'] = 'image/svg+xml';
        }

        return $mimes;
    }

    /**
     * WordPress core can't sniff SVG as a real image (it's not a raster
     * format), so even after allowSvgUpload() permits the mime type, core's
     * own file-type check still rejects it with "This file cannot be
     * processed by the web server." Trusts the extension for admins so the
     * upload passes validation.
     *
     * @param array       $data     Filetype/extension data.
     * @param string      $file     Full path to the uploaded file.
     * @param string      $filename Name of the uploaded file.
     * @param array|null  $mimes    Allowed mime types. Core sometimes calls
     *                              this filter without passing $mimes, so it
     *                              must not be type-hinted as array.
     * @return array
     */
    public function fixSvgFiletype(array $data, string $file, string $filename, $mimes): array
    {
        if (!current_user_can('manage_options') || $data['type']) {
            return $data;
        }

        $filetype = wp_check_filetype($filename, $mimes ?: get_allowed_mime_types());

        if ($filetype['ext'] === 'svg') {
            $data['ext'] = 'svg';
            $data['type'] = 'image/svg+xml';
        }

        return $data;
    }

    /**
     * Adds JavaScript variables to the admin head.
     *
     * @return array
     */
    public function reactAppVars(): array
    {
        $user = wp_get_current_user();
        $user_roles = $user ? $user->roles : [];
        $userInfo = new UserInfo();

        $vars = [
            'version' => ROX_APPOINTMENT_BOOKING_VERSION,
            'appTitle' => 'Rox Appointment Booking',
            'defaultLocale' => determine_locale(),
            'timezone' => get_option('timezone_string') ?: 'UTC',
            'dateFormat' => get_option('date_format') ?: 'Y-m-d',
            'timeFormat' => get_option('time_format') ?: 'H:i:s',
            'appRootDomId' => 'rox-appointment-booking-app-root',
            'publicUrl' => esc_url_raw(ROX_APPOINTMENT_BOOKING_PUBLIC_URL),
            'nonce' => wp_create_nonce('rox_appointment_booking_app_nonce'),
            'apiBaseUrl' => esc_url_raw(rest_url('rox-appointment-booking/v1/')),
            'restBaseUrl' => esc_url_raw(rest_url()),
            'siteUrl' => esc_url_raw(site_url()),
            'adminUrl' => esc_url_raw(admin_url()),
            'userRoles' => $user_roles,
            // What this user may do, answered by the same facade the REST
            // endpoints gate on. The sidebar menu and the route guard are built
            // from this rather than from their own role lists.
            'capabilities' => Permissions::grantedCapabilities(),
            // Whether each scoped resource resolves to the caller's own rows or
            // to every row. Read by the pages that shape themselves around it —
            // the Appointments table drops its Agent column only for a reader
            // limited to their own bookings.
            'scopes' => Permissions::grantedScopes(),
            'isProUser' => rox_appointment_booking_is_pro_user(),
            'agentLimit' => (int) apply_filters('rox_appointment_booking_agent_limit', 1),
            // Whether the Locations module should appear in the UI. Previously
            // computed inside AppConfig::getLocationMenuItem(); now surfaced as a
            // single boolean for the static JS sidebar config (config/sidebar.js).
            'locationModuleEnabled' => $this->isLocationModuleEnabled(),
            // Whether at least one location has actually been created. The
            // Location field on the booking form is only usable once a location
            // exists. Kept separate from the flag above so the Locations menu and
            // settings stay reachable even when there are zero locations.
            'locationsExist' => $this->hasLocations(),
            // Current-user display data for the topbar avatar, previously built
            // server-side in AppConfig::getAppConfigStructure().
            'currentUser' => [
                'src' => $userInfo->getAvatarUrl(36),
                'name' => $userInfo->getFullName(),
                'role' => $userInfo->getRoleDisplayName(),
            ],
            // Status/method enums (filterable via the PHP status hooks). Surfaced
            // for the static JS table/form configs so they don't have to refetch
            // option lists that the server already computes at boot.
            'enums' => [
                'orderStatuses'       => rox_appointment_booking_order_statuses(),
                'paymentStatuses'     => rox_appointment_booking_payment_statuses(),
                'appointmentStatuses' => rox_appointment_booking_appointment_statuses(),
                'paymentMethods'      => rox_appointment_booking_payment_methods(),
            ],
            // Settings-derived field defaults used by the static JS form configs
            // (e.g. the customer form's phone field), previously read inside the
            // form structure endpoints.
            'defaults' => $this->formFieldDefaults(),
            // Duration dropdown options for the service form (filterable via
            // rox_appointment_booking_duration_options). Generated server-side and
            // surfaced so the static JS config doesn't duplicate the ~280-entry
            // list.
            'durationOptions' => ServiceService::getDurationOptions(),
            'currencySymbol' => rox_appointment_booking__get_currency_symbol(rox_appointment_booking_payment_settings('payment_currency') ?? 'USD'),
            // White Label (Pro): an agent's sidebar shows the business logo
            // instead of the plugin's own when `enabled` is true (administrators
            // keep the plugin's logo). Answered by Pro only.
            'branding' => rox_appointment_booking_branding(),
        ];

        /**
         * Filter the admin React app config injected as
         * `window.rox_appointment_booking.config.app`. The Pro plugin uses this to
         * declare feature flags (e.g. `proFeatures.googleLogin`) so the admin UI
         * only surfaces sections a given Pro version can actually back.
         */
        return apply_filters('rox_appointment_booking_app_config_structure', $vars);
    }

    /**
     * Field default values sourced from plugin settings, surfaced for the static
     * JS form configs. Mirrors the values the form structure endpoints used to
     * read from `rox_appointment_booking_general_settings`.
     *
     * @return array
     */
    private function formFieldDefaults(): array
    {
        $general_settings = rox_appointment_booking_general_settings();

        return [
            'phoneCountryCode'  => $general_settings['default_phone_country_code'] ?? '+1',
            'phoneCountryIso'   => $general_settings['default_phone_country_iso'] ?? 'US',
            'appointmentStatus' => $general_settings['default_appointment_status'] ?? 'pending',
        ];
    }

    /**
     * Determine whether the Locations module should be exposed in the UI.
     *
     * Mirrors the logic previously embedded in
     * AppConfig::getLocationMenuItem(): the module is always available on the
     * free plan, and on Pro it depends on the location settings toggle.
     *
     * @return bool
     */
    private function isLocationModuleEnabled(): bool
    {
        $location_settings = get_option('rox_appointment_booking_location_settings', []);

        return !rox_appointment_booking_is_pro_user()
            || (isset($location_settings['location_module_enable'])
                && filter_var($location_settings['location_module_enable'], FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Whether at least one ACTIVE location record exists.
     *
     * Only Pro can create locations, so on the free plan this is always false.
     * Used to hide the (empty, unselectable) Location field on the admin booking
     * form until a location has actually been created — without hiding the
     * Locations menu, which stays gated on isLocationModuleEnabled().
     *
     * Inactive locations don't count: the form's dropdown only offers active
     * ones (GetLocation `mode=list`), so counting a disabled location here would
     * bring back the empty field this flag exists to hide.
     *
     * @return bool
     */
    private function hasLocations(): bool
    {
        if (!rox_appointment_booking_is_pro_user()) {
            return false;
        }

        return \RoxAppointmentBookingPro\Modules\Location\Data\LocationModel::query()
            ->where('status', 'active')
            ->count() > 0;
    }

    /**
     * Enqueues the required CSS and JavaScript files.
     *
     * @param string $hook The current admin page hook.
     * @return void
     */
    public function enqueueAssets($hook): void
    {


        /**
         * Register a virtual (no-src) stylesheet handle so we can attach
         * small global admin CSS via wp_add_inline_style() without loading
         * an extra .css file. This keeps trivial admin-wide tweaks inline
         * instead of creating a separate enqueued asset.
         */
        wp_register_style( 'rox-appointment-booking-admin-global', false );
        wp_enqueue_style( 'rox-appointment-booking-admin-global' );

        wp_add_inline_style(
            'rox-appointment-booking-admin-global',
            '
            #adminmenu .toplevel_page_rox-appointment-booking-dashboard div.wp-menu-image.svg {
               background-size: 16px auto;
            }
            '
        );

        // Only load on app page
        if (
            !is_admin() ||
            !current_user_can($this->capability) ||
            $hook !== 'toplevel_page_rox-appointment-booking-dashboard'
        ) {
            return;
        }

        // Customers get their own separate UI (the CustomerPanel module handles
        // their enqueue). Never load the admin or onboarding bundle for them.
        if (rox_appointment_booking_is_customer()) {
            return;
        }

        if (!$this->isOnboarded()) {
            // Onboarding is admin-only; everyone else gets the setup-incomplete
            // notice view, which needs no bundle at all.
            if (!current_user_can('manage_options')) {
                return;
            }

            $onboarding_asset_file = ROX_APPOINTMENT_BOOKING_PUBLIC_PATH . 'build/onboarding/app.asset.php';
            $onboarding_asset = file_exists($onboarding_asset_file) ? require($onboarding_asset_file) : [
                'dependencies' => ['react', 'react-dom'],
                'version' => ROX_APPOINTMENT_BOOKING_VERSION,
            ];

            // Register the shared runtime/vendors chunks first so the entry can
            // depend on them (runtime -> vendors -> entry load order).
            $onboarding_shared = Assets::enqueueSharedChunks(
                ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/',
                ROX_APPOINTMENT_BOOKING_PUBLIC_PATH . 'build/',
                $onboarding_asset['dependencies'],
                $onboarding_asset['version'],
            );

            Assets::enqueueStyle(
                'rox-appointment-booking-onboarding',
                ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/onboarding/app.css',
                array_filter([$onboarding_shared['style']]),
                $onboarding_asset['version'],
            );

            Assets::enqueueScript(
                'rox-appointment-booking-onboarding',
                ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/onboarding/app.js',
                [$onboarding_shared['script']],
                $onboarding_asset['version'],
                true,
            );

            wp_set_script_translations(
                'rox-appointment-booking-onboarding',
                'rox-appointment-booking',
                ROX_APPOINTMENT_BOOKING_PATH . 'languages'
            );

            wp_add_inline_script(
                'rox-appointment-booking-onboarding',
                'window.RoxAppointmentBooking = window.RoxAppointmentBooking || {}; ' .
                    'window.RoxAppointmentBooking.isProActive = ' . (rox_appointment_booking_is_pro_user() ? 'true' : 'false') .';' .
                    'window.RoxAppointmentBooking.siteUrl = "' . esc_url_raw(site_url()) . '";' .
                    'window.RoxAppointmentBooking.restUrl = "' . esc_url_raw(rest_url()) . '";' .
                    'window.RoxAppointmentBooking.restNonce = "' . esc_attr(wp_create_nonce('wp_rest')) . '";',
                'before'
            );

            return;
        }

        wp_enqueue_media();

        // Load the build's content-hash version (and dependencies) from the
        // auto-generated asset file so a rebuilt bundle busts the browser cache,
        // mirroring the frontend enqueue. Falls back to the static version.
        $asset_file = ROX_APPOINTMENT_BOOKING_PUBLIC_PATH . 'build/admin/app.asset.php';
        $asset = file_exists($asset_file) ? require($asset_file) : [
            'dependencies' => ['react', 'react-dom', 'wp-data', 'wp-hooks'],
            'version' => ROX_APPOINTMENT_BOOKING_VERSION,
        ];

        // Register the shared runtime/vendors chunks first so the entry can
        // depend on them (runtime -> vendors -> entry load order).
        $shared = Assets::enqueueSharedChunks(
            ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/',
            ROX_APPOINTMENT_BOOKING_PUBLIC_PATH . 'build/',
            $asset['dependencies'],
            $asset['version'],
        );

        Assets::enqueueStyle(
            'rox-appointment-booking-admin',
            ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/admin/app.css',
            array_filter([$shared['style']]),
            $asset['version'],
        );

        Assets::enqueueScript(
            'rox-appointment-booking-admin',
            ROX_APPOINTMENT_BOOKING_PUBLIC_URL . 'build/admin/app.js',
            [$shared['script']],
            $asset['version'],
            true,
        );

        wp_set_script_translations(
            'rox-appointment-booking-admin',
            'rox-appointment-booking',
            ROX_APPOINTMENT_BOOKING_PATH . 'languages'
        );

        wp_add_inline_script(
            'rox-appointment-booking-admin',
            'window.rox_appointment_booking = window.rox_appointment_booking || {}; ' .
                'window.rox_appointment_booking.config = window.rox_appointment_booking.config || {}; ' .
                'window.rox_appointment_booking.config.app = ' . json_encode($this->reactAppVars()) . ';',
            'before'
        );
    }

    /**
     * Registers the plugin's admin menu and submenu pages.
     *
     * Creates the main menu item and adds Dashboard and Widget Builder as submenus.
     *
     * @return void
     */
    public function registerMenu(): void
    {
        add_menu_page(
            $this->page_title,
            $this->menu_title,
            $this->capability,
            $this->menu_slug,
            [$this, 'renderDashboard'],
            'data:image/svg+xml;base64,' . base64_encode(file_get_contents( ROX_APPOINTMENT_BOOKING_PUBLIC_PATH . 'svgs/menu-icon.svg')),
            30
        );

        // Add Dashboard as first submenu
        add_submenu_page(
            $this->menu_slug,
            $this->dashboard_page_title,
            $this->dashboard_menu_title,
            $this->capability,
            $this->menu_slug
        );
    }

    /**
     * Renders the Dashboard page content.
     *
     * @return void
     */
    public function renderDashboard(): void
    {
        if (!$this->isOnboarded()) {
            // Onboarding is admin-only (Onboarding\Complete requires
            // manage_options), so anyone else gets a notice instead of a wizard
            // they cannot finish.
            $view_file = current_user_can('manage_options')
                ? dirname(__DIR__) . '/views/onboard.php'
                : dirname(__DIR__) . '/views/setup-incomplete.php';
        } else {
            $view_file = dirname(__DIR__) . '/views/dashboard.php';
        }

        if (file_exists($view_file)) {
            include $view_file;
        }
    }

    /**
     * Removes admin notices from other plugins on ROX Appointment Booking pages.
     *
     * @return void
     */
    public function removeOtherPluginNotices(): void
    {
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if ($page === '' || !str_starts_with($page, ROX_APPOINTMENT_BOOKING_TEXT_DOMAIN)) {
            return;
        }
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
    }

    /**
     * Redirects users to the onboard page if they haven't completed onboarding.
     * 
     * Checks if the user is in the admin area and if they have completed onboarding. If not, it redirects them to the onboard page.
     * Also handles the redirect after plugin activation for users with the appropriate capabilities.
     * 
     * @return void
     */
    public function maybeRedirectToOnboard(): void
    {
        if (!is_admin() || $this->isOnboarded()) {
            return;
        }

        if (current_user_can('manage_options') && get_transient('rox_appointment_booking_activation_redirect')) {
            delete_transient('rox_appointment_booking_activation_redirect');
            wp_safe_redirect(admin_url('admin.php?page=' . $this->menu_slug));
            exit;
        }

        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if ($page === '' || !str_starts_with($page, ROX_APPOINTMENT_BOOKING_TEXT_DOMAIN)) {
            return;
        }

        if ($page === $this->menu_slug) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=' . $this->menu_slug));
        exit;
    }

    /**
     * Checks if the onboarding process has been completed.
     *
     * @return bool True if onboarded, false otherwise.
     */
    private function isOnboarded(): bool
    {
        return (bool) get_option('rox_appointment_booking_onboarded', 0);
    }
}
