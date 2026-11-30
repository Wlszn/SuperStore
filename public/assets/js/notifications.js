(() => {
    const toast = document.getElementById('notice');
    const text = document.getElementById('notice-message');
    const dismiss = document.getElementById('notice-dismiss');
    if (!toast || !text || !dismiss) return;
    let timeout;

    function hide() {
        clearTimeout(timeout);
        toast.hidden = true;
    }

    dismiss.addEventListener('click', hide);
    window.clearNotification = message => {
        if (text.dataset.i18n === message) hide();
    };
    window.showNotification = (message, isError = false) => {
        clearTimeout(timeout);
        const changed = toast.hidden || text.dataset.i18n !== message || toast.classList.contains('error') !== isError;
        toast.classList.toggle('error', isError);
        text.setAttribute('role', isError ? 'alert' : 'status');
        toast.hidden = false;
        if (changed) {
            if (window.setLocalizedText) window.setLocalizedText(text, message);
            else { text.textContent = message; text.dataset.i18n = message; }
        }
        if (!isError) timeout = setTimeout(hide, 4500);
    };
})();

