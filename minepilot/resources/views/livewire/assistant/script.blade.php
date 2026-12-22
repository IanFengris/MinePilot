{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Drag-and-drop, paste and file upload; keeps dashboard sections open and follows new messages while polling. --}}
@script
<script>
    const root = $wire.$el;
    const composer = () => root.querySelector('[data-mp-composer]');
    const inComposer = (event) => event.target.closest && event.target.closest('[data-mp-composer]');

    const upload = async (files) => {
        const box = composer();
        if (! box || ! files.length) return;

        const body = new FormData();
        Array.from(files).forEach((file) => body.append('files[]', file));
        box.classList.add('mp-composer--uploading');

        try {
            const response = await fetch(box.dataset.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': box.dataset.csrf, Accept: 'application/json' },
                body,
            });
            const data = await response.json().catch(() => ({}));
            if (data.attachments?.length) await $wire.registerUploads(data.attachments);
            const errors = data.errors ?? (data.message ? [data.message] : []);
            if (errors.length || ! response.ok) await $wire.reportUploadErrors(errors);
        } catch (error) {
            await $wire.reportUploadErrors([]);
        } finally {
            composer()?.classList.remove('mp-composer--uploading');
        }
    };

    root.addEventListener('change', (event) => {
        if (! event.target.matches('[data-mp-file]')) return;
        upload(event.target.files).then(() => { event.target.value = ''; });
    });
    root.addEventListener('dragover', (event) => {
        if (! inComposer(event)) return;
        event.preventDefault();
        composer().classList.add('mp-composer--dragging');
    });
    root.addEventListener('dragleave', (event) => {
        if (! composer()?.contains(event.relatedTarget)) composer()?.classList.remove('mp-composer--dragging');
    });
    root.addEventListener('drop', (event) => {
        if (! inComposer(event)) return;
        event.preventDefault();
        composer().classList.remove('mp-composer--dragging');
        upload(event.dataTransfer.files);
    });
    root.addEventListener('paste', (event) => {
        if (! inComposer(event) || ! event.clipboardData?.files.length) return;
        event.preventDefault();
        upload(event.clipboardData.files);
    });

    const offUpdating = Livewire.hook('morph.updating', ({ el, toEl, component }) => {
        if (component.id === $wire.$id && el.tagName === 'DETAILS' && el.open) toEl.setAttribute('open', '');
    });

    let seen = null;
    const follow = () => {
        const list = root.querySelector('[data-mp-count]');
        if (! list || list.dataset.mpCount === seen) return;
        seen = list.dataset.mpCount;
        list.scrollTop = list.scrollHeight;
    };
    const offMorphed = Livewire.hook('morphed', ({ component }) => {
        if (component.id === $wire.$id) follow();
    });
    // Panels run in SPA mode: without this the hooks would pile up with every visit of the page.
    document.addEventListener('livewire:navigating', () => { offUpdating?.(); offMorphed?.(); }, { once: true });
    follow();
</script>
@endscript
