// Keep the preview next to its button, including when a row wraps on a phone.
function positionPreview(button, dialog) {
    const anchor = button.getBoundingClientRect();
    const gap = 8;
    const left = Math.min(anchor.left, window.innerWidth - dialog.offsetWidth - gap);
    let top = anchor.bottom + gap;
    if (top + dialog.offsetHeight + gap > window.innerHeight) {
        top = anchor.top - dialog.offsetHeight - gap;
    }

    dialog.style.left = Math.max(gap, left) + 'px';
    dialog.style.top = Math.max(gap, Math.min(top, window.innerHeight - dialog.offsetHeight - gap)) + 'px';
}

async function copyPrompt(field) {
    try {
        await navigator.clipboard.writeText(field.value);
        return true;
    } catch {
        // HTTP test sites and browsers with clipboard access disabled.
        if (!field.closest('dialog').open) {
            return false;
        }
        field.focus({ preventScroll: true });
        field.select();
        try {
            return document.execCommand('copy');
        } catch {
            return false;
        }
    }
}

document.querySelectorAll('[data-swj-agent-prompt]').forEach((button) => {
    const dialog = button.nextElementSibling;
    const field = dialog.querySelector('textarea');
    const status = dialog.querySelector('[role="status"]');
    const reposition = () => positionPreview(button, dialog);

    button.addEventListener('click', async () => {
        status.textContent = '';
        dialog.showModal();
        reposition();
        window.addEventListener('resize', reposition);
        const copied = await copyPrompt(field);
        if (dialog.open) {
            status.textContent = copied ? status.dataset.copied : status.dataset.manual;
            reposition();
        }
    });

    dialog.querySelector('.btn-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => window.removeEventListener('resize', reposition));
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            const box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
                dialog.close();
            }
        }
    });
});
