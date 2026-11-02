/**
 * Price coercion for the booking panel.
 *
 * A price does not arrive in one shape. WordPress serialises the DECIMAL
 * columns behind service/extra-service prices as strings ("25.00") on some
 * routes and as numbers on others, and an unset one comes through as null.
 * That matters in two places, both of which used to take the raw value:
 *
 *   - rendering, where `price.toFixed(2)` on a string throws *inside render*
 *     and unmounts the whole panel, leaving the customer a blank frame;
 *   - the running total, where `total += "25.00"` concatenates instead of
 *     adding, so the amount handed to the payment gateway is wrong.
 */

/**
 * The price as a number that is always safe to do arithmetic on.
 *
 * @param {*} value Raw price from the API, in whatever shape it arrived.
 * @return {number} The price, or 0 when it is missing or unparseable.
 */
export const priceValue = (value) => {
  const number = typeof value === "number" ? value : parseFloat(value);

  return Number.isFinite(number) ? number : 0;
};

/**
 * The price as it should be displayed, symbol included.
 *
 * @param {*}      value  Raw price from the API.
 * @param {string} symbol Currency symbol to prefix.
 * @return {string} e.g. "$25.00".
 */
export const formatPrice = (value, symbol = "$") =>
  `${symbol}${priceValue(value).toFixed(2)}`;

/**
 * The name of a booked service's price adjustment line, e.g. "Adjustment".
 *
 * @param {object} service Service on a booking in progress.
 * @return {string} Adjustment titles joined by commas, or "" when no line is shown.
 */
export const priceAdjustmentNote = (service) =>
  (Array.isArray(service?.price_adjustments) ? service.price_adjustments : [])
    .map((adjustment) => adjustment?.title)
    .filter(Boolean)
    .join(", ");

/**
 * How much the adjustments moved a booked service's price, e.g. -30 or 27.
 *
 * @param {object} service Service on a booking in progress (quoted price on `price`, catalogue price on `base_price`).
 * @return {number} The change, or 0 when the base price applies.
 */
export const priceAdjustmentDelta = (service) => {
  if (!Array.isArray(service?.price_adjustments) || service.price_adjustments.length === 0) {
    return 0;
  }

  return Math.round((priceValue(service.price) - priceValue(service.base_price)) * 100) / 100;
};

/**
 * A price change with its sign, e.g. "+$27.00" or "-$30.00".
 *
 * @param {number} value  The change.
 * @param {string} symbol Currency symbol to prefix.
 * @return {string}
 */
export const formatPriceChange = (value, symbol = "$") =>
  `${priceValue(value) < 0 ? "-" : "+"}${symbol}${Math.abs(priceValue(value)).toFixed(2)}`;
