@once
@push('head')
<style>
    .photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; margin-bottom: 12px; }
    .photo { margin: 0; border: 1px solid var(--line); border-radius: var(--radius); overflow: hidden; background: var(--panel); }
    .photo img { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; background: var(--bg-soft); }
    .photo figcaption { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 6px 8px; font-size: 13px; color: var(--muted); word-break: break-word; }
    .photo figcaption form { margin: 0; }
    .photo-delete { width: 36px; height: 36px; min-height: 36px; padding: 0; justify-content: center; }
    .photo-upload { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .visually-hidden-file { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; }
    .visually-hidden-file:focus + * , .photo-upload label.btn:focus-within { outline: 2px solid var(--brand); }
</style>
@endpush
<script>
// Shrinks chosen photos to at most 1600px before upload. Phone photos are
// 3–8 MB and shared hosting often refuses large uploads. If the browser
// can't shrink a photo, the original is sent and the server resizes it.
(function () {
    var MAX = 1600;
    function shrink(file) {
        return new Promise(function (resolve) {
            if (!file.type || !/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) { resolve(file); return; }
            createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
                var scale = Math.min(1, MAX / Math.max(bitmap.width, bitmap.height));
                if (scale === 1 && file.size < 1500000) { resolve(file); return; }
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    resolve(blob ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
                }, 'image/jpeg', 0.85);
            }).catch(function () { resolve(file); });
        });
    }
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!input.matches || !input.matches('[data-shrink-photos]') || !input.files.length || !window.DataTransfer) { return; }
        var status = input.form && input.form.querySelector('[data-photo-status]');
        if (status) { status.textContent = 'Preparing ' + input.files.length + ' photo' + (input.files.length > 1 ? 's' : '') + '…'; }
        Promise.all(Array.prototype.map.call(input.files, shrink)).then(function (files) {
            var transfer = new DataTransfer();
            files.forEach(function (f) { transfer.items.add(f); });
            input.files = transfer.files;
            if (status) { status.textContent = files.length + ' photo' + (files.length > 1 ? 's' : '') + ' ready to upload.'; }
        });
    });
})();
</script>
@endonce
