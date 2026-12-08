import { useSyncExternalStore } from "react";

// The admin's three layouts. The numbers are antd's own `md` (768) and `xl`
// (1200) breakpoints, so a layout switch made here lines up with antd's
// responsive props and with the `$bp-*` variables in scss/_variables.scss.
//
//   mobile  < 768      sidebar becomes an off-canvas drawer, drawers go full width
//   tablet  768–1199   sidebar collapses to an icon rail
//   desktop >= 1200    the full layout, unchanged
export const BREAKPOINT_TABLET = 768;
export const BREAKPOINT_DESKTOP = 1200;

const queries = {
  mobile: `(max-width: ${BREAKPOINT_TABLET - 1}px)`,
  desktop: `(min-width: ${BREAKPOINT_DESKTOP}px)`,
};

const read = () => {
  if (typeof window === "undefined" || !window.matchMedia) {
    return "desktop";
  }
  if (window.matchMedia(queries.mobile).matches) return "mobile";
  if (window.matchMedia(queries.desktop).matches) return "desktop";
  return "tablet";
};

const subscribe = (onChange) => {
  if (typeof window === "undefined" || !window.matchMedia) {
    return () => {};
  }
  const lists = Object.values(queries).map((q) => window.matchMedia(q));
  lists.forEach((list) => list.addEventListener("change", onChange));
  return () =>
    lists.forEach((list) => list.removeEventListener("change", onChange));
};

/**
 * The current admin layout tier, read synchronously on the first render (so
 * nothing flashes in the desktop layout on a phone) and kept live as the
 * window crosses a breakpoint.
 *
 * @return {{tier: "mobile"|"tablet"|"desktop", isMobile: boolean, isTablet: boolean, isDesktop: boolean}}
 */
export default function useViewport() {
  const tier = useSyncExternalStore(subscribe, read, () => "desktop");

  return {
    tier,
    isMobile: tier === "mobile",
    isTablet: tier === "tablet",
    isDesktop: tier === "desktop",
  };
}
