/**
 * Style 2's Order Details step — the review that sits between Information and
 * Payment in the step list.
 *
 * Every action here is the engine's, not this file's: removing a booking,
 * opening the extra-services picker, dropping an extra, adding another booking
 * and the totals are the same handlers Style 1's SummarySidebar calls, so the
 * two designs can never disagree about what a click does. This file only
 * decides how the review looks.
 */

import dayjs from "dayjs";
import { Fragment } from "@wordpress/element";
import { useSelect } from "@wordpress/data";
import { __, sprintf } from "@wordpress/i18n";
import { sanitize } from "../../../components/common/Sanitize.js";
import { panelText } from "../../../lib/panelContent.js";
import { formatPrice, formatPriceChange, hidePriceWhenFree, priceAdjustmentDelta, priceAdjustmentNote, priceValue } from "../../../lib/price.js";
import { calculateAttendeePrice, attendeePriceNote } from "../../../lib/attendeePrice.js";
import { formatTimeOfDay } from "../../../lib/locale.js";
import { useBookingStore } from "../../../redux/booking-store-context.js";


// The two "add" marks. Inline rather than from the icon set: at this size each
// is a couple of line segments, and matching the design's weight matters more
// than the indirection. The bare cross adds a line to something already on the
// order; the ringed one starts a whole booking, and reads as the heavier of
// the two because it is.
const PlusIcon = () => (
	<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true">
		<path
			d="M6 1.5V10.5M10.5 6H1.5"
			stroke="currentColor"
			strokeWidth="1.6"
			strokeLinecap="round"
		/>
	</svg>
);

const PlusCircleIcon = () => (
	<svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
		<circle cx="9" cy="9" r="7.25" stroke="currentColor" strokeWidth="1.5" />
		<path
			d="M9 5.75V12.25M12.25 9H5.75"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
		/>
	</svg>
);

const CloseIcon = () => (
	<svg width="10" height="10" viewBox="0 0 10 10" fill="none" aria-hidden="true">
		<path
			d="M9 1L1 9M1 1L9 9"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
		/>
	</svg>
);

const OrderDetailsStep = ({
	bookings,
	total,
	appliedCouponData,
	onDeleteBooking,
	onShowExtraServices,
	onDeleteExtraService,
	onAddNewBooking,
	canAddBooking,
	// The summary row labels an editor can rewrite. Style 1 applies the same
	// two keys in its SummarySidebar, which is the panel this screen replaces.
	panelContent,
}) => {
	const bookingServiceStore = useBookingStore();
	const content = useSelect(
		(select) => select(bookingServiceStore).getContent(),
		[bookingServiceStore],
	);
	const currencySymbol = content.currencySymbol || "$";

	const list = sanitize(bookings, "array");

	// The discount comes off the running total the same way the payment step
	// applies it, and is floored at zero — a coupon worth more than the basket
	// must not read as money owed back.
	const discount = appliedCouponData
		? priceValue(appliedCouponData.discountAmount)
		: 0;
	const grandTotal = Math.max(0, priceValue(total) - discount);

	// Nothing priced means no total worth printing; a paid extra service lifts
	// it off zero and brings the row back.
	//
	// Read before the discount, deliberately: the setting is about bookings
	// that are free, not about bills a coupon cleared. Reading `grandTotal`
	// would take the Total Price AND the Discount row off a 100%-coupon order,
	// hiding the very saving the customer just earned.
	const hideTotal = hidePriceWhenFree(content.hidePriceWhenFree, priceValue(total));

	const row = (label, value) =>
		value ? (
			<div className="rbs1-order__row" key={label}>
				<span className="rbs1-order__label">{label}</span>
				<span className="rbs1-order__value">{value}</span>
			</div>
		) : null;

	return (
		<div className="rbs1-pane rbs1-order">
		<div className="rbs1-order__sheet">
			{list.map((booking, index) => {
				const date = booking.date
					? dayjs(
							booking.date instanceof Date
								? booking.date
								: new Date(booking.date),
						)
					: null;
				const extras = sanitize(booking.extraServices, "array");
				// Judged on this service's own price, so a free service keeps
				// its price lines hidden however much is added to it — only the
				// extra services' amounts and the order total show.
				const hidePrices = hidePriceWhenFree(
					content.hidePriceWhenFree,
					calculateAttendeePrice(booking.service, booking.attendees),
				);

				return (
					<Fragment key={booking.id ?? index}>
					<div className="rbs1-order__card">
						<div className="rbs1-order__head">
							<div className="rbs1-order__heading">
								<p className="rbs1-order__service">
									{booking.service?.name ||
										__("Appointment", "rox-appointment-booking")}
								</p>
								{date && (
									<p className="rbs1-order__when">
										{date.format("dddd, MMM D")}
										{booking.start_time
											? `, ${formatTimeOfDay(booking.start_time)}`
											: ""}
									</p>
								)}
							</div>
							{/* On every booking, the first included: taking the last one
							    out is allowed and drops the visitor back at the start of
							    the flow (see the engine's handleDeleteBooking). */}
							<button
								type="button"
								className="rbs1-order__remove"
								onClick={() => onDeleteBooking?.(booking.id)}
							>
								{__("Remove", "rox-appointment-booking")}
								<CloseIcon />
							</button>
						</div>

						<div className="rbs1-order__body">
							{/* Hidden outright when the surface says so, the same
							    switch Style 1's summary reads. */}
							{!panelContent?.summaryAgentLabelHidden &&
								row(
									panelText(
										panelContent,
										"summaryAgentLabel",
										__("Agent", "rox-appointment-booking"),
									),
									booking.employee?.name,
								)}
							{row(
								__("Location", "rox-appointment-booking"),
								booking.location?.name,
							)}
							{/* Only a group-capacity service tracks a headcount, and only
							    then is it worth a line of its own. */}
							{booking.service?.capacity === "group" &&
								row(
									__("Attendees", "rox-appointment-booking"),
									String(booking.attendees || 1),
								)}
							{booking.service?.duration > 0 &&
								row(
									__("Duration", "rox-appointment-booking"),
									sprintf(
										/* translators: %s: service duration in minutes */
										__("%s min", "rox-appointment-booking"),
										booking.service.duration,
									),
								)}
							{!hidePrices && !booking.service?.hide_price_booking_panel && (() => {
								const serviceTotal = calculateAttendeePrice(booking.service, booking.attendees);
								const note = attendeePriceNote(booking.service, booking.attendees, currencySymbol);
								const isAdjusted = Math.abs(serviceTotal - priceValue(booking.service?.price)) > 0.001;
								const displayPrice = isAdjusted
									? serviceTotal
									: (priceAdjustmentDelta(booking.service) !== 0 ? booking.service.base_price : booking.service?.price);
								return (
									<>
										<div className="rbs1-order__row">
											<span className="rbs1-order__label">
												{__("Price", "rox-appointment-booking")}
											</span>
											<span className="rbs1-order__value">
												{formatPrice(displayPrice, currencySymbol)}
											</span>
										</div>
										{note && (
											<div className="rbs1-order__group-note" style={{ marginTop: -4 }}>
												{note}
											</div>
										)}
										{priceAdjustmentDelta(booking.service) !== 0 && (
											<div className="rbs1-order__row">
												<span className="rbs1-order__label">
													{priceAdjustmentNote(booking.service) || __("Price adjustment", "rox-appointment-booking")}
												</span>
												<span className="rbs1-order__value">{formatPriceChange(priceAdjustmentDelta(booking.service), currencySymbol)}</span>
											</div>
										)}
									</>
								);
							})()}
						</div>
					</div>

					{/* A card of its own rather than a band on the booking's: the
					    extras are what can still be changed about it, and the design
					    sets them apart from the appointment they hang off. Its header
					    carries the "add" link when there are extras to head; with none,
					    the link stands alone rather than announcing an empty list. */}
					<div className="rbs1-order__card rbs1-order__extras">
							<div className="rbs1-order__row rbs1-order__row--head">
								{extras.length > 0 && (
									<span className="rbs1-order__label">
										{__("Extra Services", "rox-appointment-booking")}
									</span>
								)}
								<button
									type="button"
									className="rbs1-order__add"
									onClick={() =>
										onShowExtraServices?.(booking.service, booking.id)
									}
								>
									<PlusIcon />
									{__("Add Extra Service", "rox-appointment-booking")}
								</button>
							</div>

							{extras.map((extra) => (
								<div className="rbs1-order__row" key={extra.id}>
									<span className="rbs1-order__label">
										{extra.name}
										{extra.duration && ` (${extra.duration})`}
									</span>
									<span className="rbs1-order__extra-value">
										{/* Judged on the add-on's own price, not the
										    booking's: a free extra service says nothing
										    about money either, while a paid one keeps
										    its amount even on a free service. */}
										{!hidePriceWhenFree(content.hidePriceWhenFree, extra.price) && (
											<span className="rbs1-order__value">
												{formatPrice(extra.price, currencySymbol)}
											</span>
										)}
										<button
											type="button"
											className="rbs1-order__drop"
											onClick={() =>
												onDeleteExtraService?.(booking.id, extra.id)
											}
											aria-label={__("Remove", "rox-appointment-booking")}
										>
											<CloseIcon />
										</button>
									</span>
								</div>
							))}
					</div>
					</Fragment>
				);
			})}

			{/* The closing card: what can still be added to the order, then what
			    it comes to. */}
			<div className="rbs1-order__card rbs1-order__foot">
				{/* Same rule as Style 1's sidebar: another booking can only be
				    started once this one has a date and a time on it. */}
				{canAddBooking && (
					<button
						type="button"
						className="rbs1-order__new"
						onClick={() => onAddNewBooking?.()}
					>
						<PlusCircleIcon />
						{__("Add a New Booking", "rox-appointment-booking")}
					</button>
				)}

				{!hideTotal && appliedCouponData && (
					<div className="rbs1-order__total-row">
						<span className="rbs1-order__label">
							<bdi>{__("Discount:", "rox-appointment-booking")}</bdi>
						</span>
						<span className="rbs1-order__value">
							{formatPrice(discount, currencySymbol)}
							{appliedCouponData.discountType === "percentage" &&
								` (${appliedCouponData.discountValue}%)`}
						</span>
					</div>
				)}
				{!hideTotal && (
					<div className="rbs1-order__total-row rbs1-order__total-row--grand">
						<span>{__("Total Price", "rox-appointment-booking")}</span>
						<span>{formatPrice(grandTotal, currencySymbol)}</span>
					</div>
				)}
			</div>
		</div>
		</div>
	);
};

export default OrderDetailsStep;
