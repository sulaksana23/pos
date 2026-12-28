const SIDE = 480;

// Foto dari kamera bisa beberapa MB, jadi dipotong persegi dan dikecilkan sebelum dikirim.
async function shrink(file) {
    const source = await createImageBitmap(file);
    const side = Math.min(source.width, source.height);
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = Math.min(SIDE, side);
    canvas.getContext('2d').drawImage(
        source, (source.width - side) / 2, (source.height - side) / 2, side, side, 0, 0, canvas.width, canvas.height,
    );
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.82));

    return new File([blob], 'foto', { type: blob.type });
}

export default function productPhoto(current) {
    return {
        preview: current,
        removed: false,
        error: '',

        async pick(input) {
            const [file] = input.files;
            if (!file) return;

            this.error = '';

            try {
                const small = await shrink(file);
                const files = new DataTransfer();
                files.items.add(small);
                input.files = files.files;
                this.preview = URL.createObjectURL(small);
                this.removed = false;
            } catch (error) {
                input.value = '';
                this.error = 'File ini bukan gambar yang bisa dibaca.';
            }
        },

        remove(input) {
            input.value = '';
            this.preview = null;
            this.removed = true;
        },
    };
}
