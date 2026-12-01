/* Smart Municipality - client-side behaviour.
   All checks here are for convenience only; the server validates everything again. */
(function () {
    'use strict';

    // Bootstrap form validation styling
    document.querySelectorAll('form.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                var first = form.querySelector(':invalid');
                if (first) first.focus();
            }
            form.classList.add('was-validated');
        });
    });

    // Prevent double submission
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (form.classList.contains('needs-validation') && !form.checkValidity()) return;
            form.querySelectorAll('button[type=submit]').forEach(function (btn) {
                if (btn.dataset.noDisable) return;
                setTimeout(function () { btn.disabled = true; }, 0);
                if (btn.dataset.loading) btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>' + btn.dataset.loading;
            });
        });
    });

    // Confirm dangerous actions: <button data-confirm="Are you sure?">
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            if (!window.confirm(el.dataset.confirm)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        });
    });

    // Check file size and type as soon as a file is chosen
    var MAX = 2 * 1024 * 1024;
    var OK = ['pdf', 'jpg', 'jpeg', 'png'];
    document.querySelectorAll('input[type=file][data-doc]').forEach(function (input) {
        input.addEventListener('change', function () {
            var file = input.files[0];
            var msg = '';
            if (file) {
                var ext = file.name.split('.').pop().toLowerCase();
                if (OK.indexOf(ext) === -1) msg = 'Only PDF, JPG and PNG files are accepted.';
                else if (file.size > MAX) msg = 'This file is ' + (file.size / 1048576).toFixed(1) + ' MB. The limit is 2 MB.';
            }
            input.setCustomValidity(msg);
            var fb = input.parentElement.querySelector('.invalid-feedback');
            if (fb && msg) fb.textContent = msg;
            if (msg) input.reportValidity();
        });
    });

    // Password match check
    var pw = document.getElementById('password');
    var pw2 = document.getElementById('password_confirm');
    if (pw && pw2) {
        var check = function () { pw2.setCustomValidity(pw2.value && pw.value !== pw2.value ? 'Passwords do not match.' : ''); };
        pw.addEventListener('input', check);
        pw2.addEventListener('input', check);
    }

    // Show / hide password
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.togglePassword);
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = '<i class="bi bi-eye' + (show ? '-slash' : '') + '"></i>';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    // Admin: reason box is required only for some actions
    var actionSelect = document.getElementById('decision_action');
    if (actionSelect) {
        var remarks = document.getElementById('decision_remarks');
        var hint = document.getElementById('remarks_hint');
        var sync = function () {
            var needs = ['rejected', 'documents_required'].indexOf(actionSelect.value) !== -1;
            remarks.required = needs;
            hint.textContent = needs ? 'Required: the citizen will see this message.' : 'Optional: the citizen will see this message.';
        };
        actionSelect.addEventListener('change', sync);
        sync();
    }
})();
