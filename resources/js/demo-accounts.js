// On a trial install the sign-in page lists the sample accounts.
// Picking one fills in the form; the person still presses Sign in.
document.querySelectorAll('[data-demo-account]').forEach((button) => {
    button.addEventListener('click', () => {
        document.getElementById('email').value = button.dataset.demoAccount;
        document.getElementById('password').value = 'password';
        document.getElementById('password').focus();
    });
});
