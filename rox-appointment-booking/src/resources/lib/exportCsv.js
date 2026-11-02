/**
 * CSV export helper.
 *
 * Calls a plugin export endpoint with the current filter params, receives
 * the CSV response as a Blob, and triggers a browser file download — all
 * without leaving the page. The nonce is injected automatically by
 * `@wordpress/api-fetch` middleware, so no manual header work is needed.
 */

/**
 * Download a CSV export from a plugin REST endpoint.
 *
 * @param {string} path  Path relative to the plugin namespace, e.g. "export/clients".
 * @param {object} params  Query-string params (current filter values).
 * @param {string} filename  Suggested filename for the download, e.g. "clients.csv".
 * @return {Promise<void>}
 */
export async function downloadCsv(path, params = {}, filename = "export.csv") {
  const base = window?.rox_appointment_booking?.config?.app?.restBaseUrl || "/wp-json/";
  const restBase = base.endsWith("/") ? base : `${base}/`;

  const search = new URLSearchParams();
  Object.keys(params).forEach((key) => {
    const value = params[key];
    if (value === null || value === undefined || value === "") return;
    search.set(key, value);
  });

  const query = search.toString();
  const url = `${restBase}rox-appointment-booking/v1/${path}${query ? `?${query}` : ""}`;

  // apiFetch adds the X-WP-Nonce header automatically via its nonce middleware,
  // but it also parses JSON. For a CSV response we need the raw Fetch API so
  // we can read the response as a Blob. We grab the nonce from wpApiSettings
  // (the same source apiFetch uses) and set it manually.
  const nonce =
    window?.wpApiSettings?.nonce ||
    window?.rox_appointment_booking?.config?.app?.nonce ||
    "";

  const response = await fetch(url, {
    method: "GET",
    headers: {
      "X-WP-Nonce": nonce,
    },
    credentials: "same-origin",
  });

  if (!response.ok) {
    throw new Error(`Export failed: ${response.statusText}`);
  }

  const blob = await response.blob();
  const objectUrl = URL.createObjectURL(blob);

  const link = document.createElement("a");
  link.href = objectUrl;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);

  // Free the object URL after the download kicks off.
  setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
}
