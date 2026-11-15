import { applyFilters } from "@wordpress/hooks";
import { priceValue } from "./price.js";

export const calculateAttendeePrice = (service, attendees) => {
  const unitPrice = priceValue(service?.price);
  const count = service?.capacity === "group" ? Math.max(1, attendees || 1) : 1;

  return applyFilters(
    "roxAppointmentBooking.attendeeServiceTotal",
    unitPrice,
    service,
    count,
  );
};

export const attendeePriceNote = (service, attendees, currencySymbol) => {
  const count = service?.capacity === "group" ? Math.max(1, attendees || 1) : 1;
  const sym = currencySymbol || "$";

  return applyFilters(
    "roxAppointmentBooking.attendeePriceNote",
    "",
    service,
    count,
    sym,
  );
};

export const attendeeExtraRow = (service, attendees, currencySymbol) => {
  const count = service?.capacity === "group" ? Math.max(1, attendees || 1) : 1;
  const sym = currencySymbol || "$";

  return applyFilters(
    "roxAppointmentBooking.attendeeExtraRow",
    null,
    service,
    count,
    sym,
  );
};

export const attendeePriceDisplay = (service, attendees) => {
  const count = service?.capacity === "group" ? Math.max(1, attendees || 1) : 1;

  return applyFilters(
    "roxAppointmentBooking.attendeePriceDisplay",
    null,
    service,
    count,
  );
};

export const attendeePriceBreakdown = (service, attendees, currencySymbol) => {
  const count = service?.capacity === "group" ? Math.max(1, attendees || 1) : 1;
  const sym = currencySymbol || "$";

  return applyFilters(
    "roxAppointmentBooking.attendeePriceBreakdown",
    "",
    service,
    count,
    sym,
  );
};
