<?php

namespace RoxAppointmentBooking\Modules\Email;

use RoxAppointmentBooking\Supports\Abstracts\AbstractLoader;

/**
 * Class Provider
 *
 * @package RoxAppointmentBooking\Modules\Email
 * @description Registers the e-mail notification module.
 */
class Provider extends AbstractLoader
{
    /**
     * Provider constructor.
     *
     * Loads module service and REST classes. In Services/ only
     * EmailEventDispatcher is $loadable; the rest are static helpers.
     *
     * @return void
     */
    public function __construct()
    {
        $this->classLoader([
            plugin_dir_path(__FILE__) . 'Services',
            plugin_dir_path(__FILE__) . 'REST',
        ]);
    }
}
