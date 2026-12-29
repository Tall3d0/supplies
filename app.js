document.addEventListener('DOMContentLoaded', function () {
    var dashboardBack = document.getElementById('dashboard-back');
    if (dashboardBack) {
        dashboardBack.addEventListener('click', function () {
            var previousPage = document.referrer;
            if (previousPage && new URL(previousPage).origin === window.location.origin) {
                window.history.back();
            } else {
                window.location.href = 'index.php';
            }
        });
    }

    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        var passwordInput = document.getElementById(button.dataset.togglePassword);
        if (!passwordInput) {
            return;
        }

        button.addEventListener('click', function () {
            var showing = passwordInput.type === 'password';
            passwordInput.type = showing ? 'text' : 'password';
            button.textContent = showing ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', showing ? 'true' : 'false');
            button.setAttribute(
                'aria-label',
                (showing ? 'Hide ' : 'Show ') + button.dataset.passwordLabel
            );
        });
    });

    var profileForm = document.querySelector('.profile-form');
    if (profileForm) {
        var currentPassword = profileForm.querySelector('input[name="current_password"]');
        var newPassword = profileForm.querySelector('input[name="new_password"]');
        var confirmNewPassword = profileForm.querySelector('input[name="confirm_new_password"]');
        var validatePasswordChange = function () {
            var changingPassword = currentPassword.value !== ''
                || newPassword.value !== ''
                || confirmNewPassword.value !== '';
            currentPassword.required = changingPassword;
            newPassword.required = changingPassword;
            confirmNewPassword.required = changingPassword;
            confirmNewPassword.setCustomValidity(
                confirmNewPassword.value && confirmNewPassword.value !== newPassword.value
                    ? 'New passwords do not match.'
                    : ''
            );
        };
        [currentPassword, newPassword, confirmNewPassword].forEach(function (input) {
            input.addEventListener('input', validatePasswordChange);
        });
    }

    var mobileNumber = document.querySelector('input[name="mobile_number"]');
    if (mobileNumber) {
        mobileNumber.addEventListener('input', function () {
            var digits = mobileNumber.value.replace(/\D/g, '').slice(0, 11);
            if (mobileNumber.value !== digits) {
                mobileNumber.value = digits;
            }
        });
    }

    var checkoutForm = document.getElementById('checkout-form');
    var deliveryAddress = document.getElementById('delivery-address');

    if (checkoutForm && deliveryAddress) {
        var fulfillmentOptions = checkoutForm.querySelectorAll('input[name="fulfillment"]');
        var updateAddressVisibility = function () {
            var selected = checkoutForm.querySelector('input[name="fulfillment"]:checked');
            deliveryAddress.classList.toggle('is-visible', selected && selected.value === 'delivery');
        };
        fulfillmentOptions.forEach(function (option) {
            option.addEventListener('change', updateAddressVisibility);
        });
        updateAddressVisibility();
    }

    var signupForm = document.getElementById('signup-form');
    if (signupForm) {
        var password = signupForm.querySelector('input[name="password"]');
        var confirmation = signupForm.querySelector('input[name="confirm_password"]');
        var validatePasswords = function () {
            confirmation.setCustomValidity(
                confirmation.value && confirmation.value !== password.value
                    ? 'Passwords do not match.'
                    : ''
            );
        };
        password.addEventListener('input', validatePasswords);
        confirmation.addEventListener('input', validatePasswords);
    }
});
