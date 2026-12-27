// Two things every form gets.
//
// A button or form with data-confirm asks before it goes ahead, so one
// stray tap cannot remove a payment or cancel an invoice.
//
// A form that is already on its way is not sent again, so a double click
// does not record two payments or send two emails.
document.addEventListener('submit', (event) => {
    // Another script has already stopped this one, for example a missing signature.
    if (event.defaultPrevented) {
        return;
    }

    const form = event.target;
    const message = event.submitter?.dataset.confirm ?? form.dataset.confirm;

    if (form.dataset.sending === 'yes') {
        event.preventDefault();
        return;
    }

    if (message && !window.confirm(message)) {
        event.preventDefault();
        return;
    }

    form.dataset.sending = 'yes';
    event.submitter?.setAttribute('aria-busy', 'true');

    // A download leaves the page where it is, so let go after a moment.
    window.setTimeout(() => release(form), 4000);
});

// Coming back with the browser's Back button restores the page as it was.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-sending]').forEach(release);
});

function release(form) {
    delete form.dataset.sending;
    form.querySelectorAll('[aria-busy]').forEach((button) => button.removeAttribute('aria-busy'));
}
