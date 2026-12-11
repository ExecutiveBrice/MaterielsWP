(() => {
    const form = document.querySelector('[data-materiels-photo]');
    if (!form) {
        return;
    }

    const file = form.elements.photo;
    const remove = form.elements.remove_photo;
    const crop = form.querySelector('[data-photo-crop]');
    const preview = crop.querySelector('img');
    const { photo_zoom: zoom, photo_x: x, photo_y: y } = form.elements;
    let previewUrl;

    function updatePreview() {
        const width = preview.naturalWidth;
        const height = preview.naturalHeight;
        const units = Math.max(1, Math.floor(Math.min(width / 4, height / 3) * 100 / zoom.valueAsNumber));
        const cropWidth = units * 4;
        const cropHeight = units * 3;
        const left = Math.round((width - cropWidth) * x.valueAsNumber / 100);
        const top = Math.round((height - cropHeight) * y.valueAsNumber / 100);

        preview.style.width = `${100 * width / cropWidth}%`;
        preview.style.height = `${100 * height / cropHeight}%`;
        preview.style.left = `${-100 * left / cropWidth}%`;
        preview.style.top = `${-100 * top / cropHeight}%`;
    }

    function loadPreview() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        crop.hidden = true;
        preview.removeAttribute('src');
        zoom.value = zoom.defaultValue;
        x.value = x.defaultValue;
        y.value = y.defaultValue;
        if (file.files.length) {
            if (remove) {
                remove.checked = false;
            }
            previewUrl = URL.createObjectURL(file.files[0]);
            preview.src = previewUrl;
        }
    }

    preview.addEventListener('load', () => {
        crop.hidden = false;
        updatePreview();
    });
    crop.addEventListener('input', updatePreview);
    file.addEventListener('change', loadPreview);
    remove?.addEventListener('change', () => {
        if (remove.checked && file.files.length) {
            file.value = '';
            loadPreview();
        }
    });
    loadPreview();
})();
