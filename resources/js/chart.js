// Hover read-out for bar charts. The column behind each bar is the hit
// target, so thin bars and empty days are still easy to point at.
document.querySelectorAll('[data-chart]').forEach((chart) => {
    const tooltip = chart.querySelector('[data-tooltip]');
    const frame = tooltip.parentElement;

    chart.addEventListener('pointermove', (event) => {
        const bar = event.target.closest('[data-bar]');

        if (!bar) {
            tooltip.classList.add('hidden');
            return;
        }

        tooltip.textContent = `${bar.dataset.label}: ${bar.dataset.value}`;
        tooltip.classList.remove('hidden');

        const bounds = frame.getBoundingClientRect();
        const x = event.clientX - bounds.left;
        const half = tooltip.offsetWidth / 2;

        tooltip.style.left = `${Math.min(Math.max(x - half, 0), bounds.width - tooltip.offsetWidth)}px`;
    });

    chart.addEventListener('pointerleave', () => tooltip.classList.add('hidden'));
});
