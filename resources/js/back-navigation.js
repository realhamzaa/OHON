document.addEventListener('click', event => {
    const link = event.target.closest('a[data-parent-back]');
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
    if (!document.referrer || history.length < 2) return;
    const previous = new URL(document.referrer);
    const parent = new URL(link.href);
    if (previous.origin !== location.origin || previous.pathname !== parent.pathname || previous.href === location.href) return;
    event.preventDefault();
    history.back();
});
