// A dropdown whose last choice is "not listed": picking it shows a box to
// type the value in. Without scripts the box is simply always there.
const OTHER = '__other';

document.querySelectorAll('select[data-other-box]').forEach((select) => {
    const box = document.getElementById(select.dataset.otherBox);

    if (!box) {
        return;
    }

    const sync = (focus) => {
        const typing = select.value === OTHER;

        box.hidden = !typing;

        if (typing && focus) {
            box.querySelector('input')?.focus();
        }
    };

    select.addEventListener('change', () => sync(true));
    sync(false);
});
