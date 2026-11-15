import React from "react";
import * as antd from "antd";
import dayjs from "dayjs";
import { __, sprintf } from "@wordpress/i18n";
import { applyFilters, addFilter } from "@wordpress/hooks";

export function exposeModules() {
  if (typeof window === "undefined") {
    return;
  }
  window.rox_appointment_booking = window.rox_appointment_booking || {};
  window.rox_appointment_booking.modules = {
    React,
    antd,
    // The same copy antd's pickers are set up with, so Pro's dates work in them.
    dayjs,
    wpI18n: { __, sprintf },
    wpHooks: { applyFilters, addFilter },
  };
}
