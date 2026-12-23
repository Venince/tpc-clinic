// Shrinks phone photos in the browser before they are uploaded.
// PDF and Word files, and anything that cannot be processed, pass through unchanged.

const MAX_SIDE = 2000; // longest edge in pixels; keeps small print readable
const QUALITY = 0.8; // JPEG quality

export default async function compressImage(file) {
    if (!file || !['image/jpeg', 'image/png'].includes(file.type)) return file;

    try {
        // 'from-image' keeps phone photos the right way up.
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');
        context.fillStyle = '#fff'; // transparent PNG areas would otherwise turn black
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));

        // Keep the original if compressing failed or did not help.
        if (!blob || blob.size >= file.size) return file;

        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';

        return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified });
    } catch {
        return file;
    }
}
