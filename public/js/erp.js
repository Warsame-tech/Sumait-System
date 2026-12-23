
/*
|--------------------------------------------------------------------------
| Dr. Sumait Hospital ERP
| Shared JavaScript Utilities
|--------------------------------------------------------------------------
| Laravel Blade + Tailwind CSS + Alpine.js
| No Vite or npm dependencies
|--------------------------------------------------------------------------
*/

(function () {
    'use strict';

    const ERP = {};

    /*
    |--------------------------------------------------------------------------
    | Lucide Icons
    |--------------------------------------------------------------------------
    */

    ERP.initIcons = function () {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    };

    /*
    |--------------------------------------------------------------------------
    | CSRF Token
    |--------------------------------------------------------------------------
    */

    ERP.csrfToken = function () {
        return document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';
    };

    /*
    |--------------------------------------------------------------------------
    | Standard Notifications
    |--------------------------------------------------------------------------
    */

    ERP.notify = function (type, message) {
        if (window.Swal) {
            return Swal.fire({
                icon: type,
                title: type === 'success' ? 'Success' : 'Notification',
                text: message,
                timer: type === 'success' ? 2500 : undefined,
                showConfirmButton: type !== 'success',
                confirmButtonColor: '#163C54'
            });
        }

        // Safe fallback while SweetAlert2 has not been loaded.
        if (type === 'error') {
            console.error(message);
        } else {
            console.info(message);
        }

        return Promise.resolve();
    };

    ERP.success = function (message) {
        return ERP.notify('success', message);
    };

    ERP.error = function (message) {
        return ERP.notify('error', message);
    };

    /*
    |--------------------------------------------------------------------------
    | Delete Confirmation
    |--------------------------------------------------------------------------
    */

    ERP.confirmDelete = async function (
        message = 'Are you sure you want to delete this record?'
    ) {
        if (!window.Swal) {
            // Do not silently approve destructive operations.
            return false;
        }

        const result = await Swal.fire({
            title: 'Confirm Deletion',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#DC2626',
            cancelButtonColor: '#64748B',
            reverseButtons: true
        });

        return result.isConfirmed;
    };

    /*
    |--------------------------------------------------------------------------
    | AJAX Request Helper
    |--------------------------------------------------------------------------
    */

    ERP.request = async function (
        url,
        options = {}
    ) {
        const headers = new Headers(options.headers || {});

        headers.set('Accept', 'application/json');
        headers.set('X-Requested-With', 'XMLHttpRequest');

        const method = (options.method || 'GET').toUpperCase();

        if (!['GET', 'HEAD'].includes(method)) {
            const token = ERP.csrfToken();

            if (!token) {
                throw new Error('Missing CSRF token.');
            }

            headers.set('X-CSRF-TOKEN', token);
        }

        const isFormData = options.body instanceof FormData;

        if (options.body && !isFormData && !headers.has('Content-Type')) {
            headers.set('Content-Type', 'application/json');
        }

        let response;

        try {
            response = await fetch(url, {
                ...options,
                method,
                headers,
                credentials: 'same-origin'
            });
        } catch (error) {
            throw new Error('Network error. Please check your connection.');
        }

        const contentType = response.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {
            if (response.status === 401 || response.redirected) {
                throw new Error('Your session may have expired. Please sign in again.');
            }

            throw new Error('Unexpected server response.');
        }

        const data = await response.json();

        if (!response.ok) {
            const error = new Error(
                data.message || 'The request could not be completed.'
            );

            error.status = response.status;
            error.errors = data.errors || {};

            throw error;
        }

        return data;
    };

    /*
    |--------------------------------------------------------------------------
    | Modal Utilities
    |--------------------------------------------------------------------------
    | Works with standard modal elements.
    | Modal elements should have unique IDs.
    |--------------------------------------------------------------------------
    */

    ERP.openModal = function (modalId) {
        const modal = document.getElementById(modalId);

        if (!modal) {
            console.warn('Modal not found:', modalId);
            return;
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        modal.setAttribute('aria-hidden', 'false');

        if (typeof modal.showModal === 'function' && !modal.open) {
            modal.showModal();
        }

        const focusable = modal.querySelector(
            'input:not([disabled]), select:not([disabled]), ' +
            'textarea:not([disabled]), button:not([disabled])'
        );

        focusable?.focus();

        document.body.classList.add('overflow-hidden');
    };

    ERP.closeModal = function (modalId) {
        const modal = document.getElementById(modalId);

        if (!modal) {
            return;
        }

        if (typeof modal.close === 'function' && modal.open) {
            modal.close();
        }

        modal.classList.add('hidden');
        modal.classList.remove('flex');
        modal.setAttribute('aria-hidden', 'true');

        // Preserve scroll locking if another modal remains open.
        const hasOpenModal = document.querySelector(
            '.erp-modal-overlay.flex, dialog[open]'
        );

        if (!hasOpenModal) {
            document.body.classList.remove('overflow-hidden');
        }
    };

    /*
    |--------------------------------------------------------------------------
    | Validation Error Utilities
    |--------------------------------------------------------------------------
    | Error elements use data-error-for="field_name".
    |--------------------------------------------------------------------------
    */

    ERP.clearErrors = function (form) {
        form.querySelectorAll('.is-invalid').forEach(element => {
            element.classList.remove('is-invalid');
            element.removeAttribute('aria-invalid');
        });

        form.querySelectorAll('[data-error-for]').forEach(element => {
            element.textContent = '';
            element.classList.add('hidden');
        });
    };

    ERP.showErrors = function (form, errors = {}) {
        ERP.clearErrors(form);

        Object.entries(errors).forEach(([field, messages]) => {
            const input = Array.from(
                form.querySelectorAll('[name]')
            ).find(element => element.name === field);

            if (input) {
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
            }

            const errorElement = Array.from(
                form.querySelectorAll('[data-error-for]')
            ).find(element =>
                element.getAttribute('data-error-for') === field
            );

            if (errorElement) {
                errorElement.textContent = Array.isArray(messages)
                    ? messages[0]
                    : String(messages);

                errorElement.classList.remove('hidden');
            }
        });
    };

    /*
    |--------------------------------------------------------------------------
    | Form Submission State
    |--------------------------------------------------------------------------
    */

    ERP.setSubmitting = function (form, submitting = true) {
        const submitButton = form.querySelector('[type="submit"]');

        if (!submitButton) {
            return;
        }

        submitButton.disabled = submitting;
        submitButton.setAttribute(
            'aria-busy',
            submitting ? 'true' : 'false'
        );
    };

    /*
    |--------------------------------------------------------------------------
    | Global Modal Close Controls
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', function (event) {
        const closeButton = event.target.closest('[data-modal-close]');

        if (!closeButton) {
            return;
        }

        const modalId = closeButton.getAttribute('data-modal-close');

        if (modalId) {
            ERP.closeModal(modalId);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        const modal = Array.from(
            document.querySelectorAll('.erp-modal-overlay.flex')
        ).pop();

        if (modal?.id) {
            ERP.closeModal(modal.id);
        }
    });

    /*
    |--------------------------------------------------------------------------
    | Initialization
    |--------------------------------------------------------------------------
    */

    document.addEventListener('DOMContentLoaded', function () {
        ERP.initIcons();
    });



    /*
    |--------------------------------------------------------------------------
    | Standard Hospital ERP Logout Confirmation
    |--------------------------------------------------------------------------
    */

    window.confirmLogout = async function () {

        if (typeof Swal === 'undefined') {
            // Never bypass the required confirmation.
            console.error('Confirmation library is unavailable.');
            return;
        }

        try {

            const result = await Swal.fire({
                title: 'Sign Out?',
                text: 'Are you sure you want to log out?',
                icon: 'question',

                showCancelButton: true,

                confirmButtonText: 'Yes, Sign Out',
                cancelButtonText: 'Cancel',

                confirmButtonColor: '#163C54',
                cancelButtonColor: '#64748B',

                reverseButtons: true,
                allowOutsideClick: false
            });

            if (result.isConfirmed) {

                const form = document.getElementById('logoutForm');

                if (form) {
                    form.submit();
                }
            }

        } catch (error) {

            console.error('Logout confirmation failed.', error);

            if (window.HospitalERP) {
                HospitalERP.error(
                    'Unable to process your request. Please try again.'
                );
            }
        }
    };



    // Public namespace for future Blade modules.
    window.HospitalERP = ERP;

})();
