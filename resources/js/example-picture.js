/**
 * A picture someone pastes or picks to show what they mean, as a data URL
 * small enough to send with the note. Null when it isn't a picture the
 * browser can read. Plain script, no imports or exports, like element-pick:
 * the inline review inlines it as it is.
 */
window.rmPicture = async (file, side = 1400, limit = 600_000) => {
    const bitmap = file?.type?.startsWith('image/') ? await createImageBitmap(file).catch(() => null) : null;
    if (! bitmap) return null;

    const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    const context = canvas.getContext('2d');
    context.fillStyle = 'white';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

    for (const quality of [0.85, 0.7, 0.5, 0.3]) {
        const url = canvas.toDataURL('image/jpeg', quality);
        if (url.length < limit) return url;
    }

    return side > 500 ? window.rmPicture(file, side / 2, limit) : null;
};
