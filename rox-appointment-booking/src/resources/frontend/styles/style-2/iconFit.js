/**
 * `onLoad` for a card icon's <img>: a photo fills the round frame (`cover`),
 * but an upload with transparent pixels is an icon, and cropping it cuts the
 * drawing itself — so its frame gets `rbs1-card__icon--contain` and the whole
 * icon is shown instead.
 *
 * A cross-origin image the browser will not let us read throws on
 * getImageData; it then simply keeps `cover`.
 */

const SAMPLE_SIZE = 32;

export const fitIconOnLoad = (event) => {
	const img = event.currentTarget;
	const frame = img.parentElement;

	try {
		const canvas = document.createElement("canvas");
		canvas.width = SAMPLE_SIZE;
		canvas.height = SAMPLE_SIZE;
		const context = canvas.getContext("2d");
		context.drawImage(img, 0, 0, SAMPLE_SIZE, SAMPLE_SIZE);
		const { data } = context.getImageData(0, 0, SAMPLE_SIZE, SAMPLE_SIZE);

		for (let i = 3; i < data.length; i += 4) {
			if (data[i] < 255) {
				frame?.classList.add("rbs1-card__icon--contain");
				return;
			}
		}
	} catch (error) {
		// Unreadable (cross-origin) — leave it on `cover`.
	}

	frame?.classList.remove("rbs1-card__icon--contain");
};
