const SIDE = 480;

/** Crops a picture to a square and shrinks it, because phone photos are several megabytes. */
export async function shrinkPhoto(file: File): Promise<string> {
    const source = await createImageBitmap(file);
    const side = Math.min(source.width, source.height);
    const canvas = document.createElement('canvas');
    canvas.width = Math.min(SIDE, side);
    canvas.height = canvas.width;
    canvas
        .getContext('2d')
        ?.drawImage(
            source,
            (source.width - side) / 2,
            (source.height - side) / 2,
            side,
            side,
            0,
            0,
            canvas.width,
            canvas.height,
        );

    return canvas.toDataURL('image/webp', 0.82);
}
