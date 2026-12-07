/**
 * Unified Form Handler for Danfrost Website
 * Handles all contact form submissions via PHP backend
 */

(function() {
    'use strict';

    // Configuration
    const CONFIG = {
        // Use absolute path for XAMPP - adjust folder name if needed
        apiEndpoint: '/backend/send-email.php',
        thankYouPage: '/thank-you'
    };

    /**
     * Show loading state on button
     */
    function setButtonLoading(button, isLoading) {
        if (isLoading) {
            button.dataset.originalText = button.textContent;
            button.textContent = 'Sending...';
            button.disabled = true;
            button.style.opacity = '0.6';
            button.style.cursor = 'wait';
        } else {
            button.textContent = button.dataset.originalText || 'Send Message';
            button.disabled = false;
            button.style.opacity = '1';
            button.style.cursor = 'pointer';
        }
    }

    /**
     * Show success message
     */
    function showMessage(message, type = 'success') {
        // Remove any existing messages
        const existingMsg = document.querySelector('.form-message');
        if (existingMsg) {
            existingMsg.remove();
        }

        const messageDiv = document.createElement('div');
        messageDiv.className = `form-message form-message-${type}`;
        messageDiv.textContent = message;
        messageDiv.style.cssText = `
            padding: 15px 20px;
            margin: 15px 0;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            text-align: center;
            animation: slideDown 0.3s ease;
            ${type === 'success' 
                ? 'background: #d4edda; color: #155724; border: 1px solid #c3e6cb;' 
                : 'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;'
            }
        `;

        return messageDiv;
    }

    /**
     * Validate form data
     */
    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }

    function isValidPhone(phone) {
        if (!phone) return false;
        const digits = phone.replace(/\D/g, '');
        if (digits.length < 10) return false;
        const last10 = digits.slice(-10);
        return /^[0-9]{10}$/.test(last10);
    }

    function validateFormData(data) {
        const errors = [];

        // Email
        if (!data.email || !data.email.trim()) {
            errors.push('Email is required');
        } else if (!isValidEmail(data.email.trim())) {
            errors.push('Please enter a valid email address');
        }
        if (!data.name || !data.name.trim()) {
            errors.push('Name is required');
        }

        // Phone: allow +91 or leading 0; ensure last 10 digits valid
        const rawPhone = (data.phone || '').toString().trim();
        const digits = rawPhone.replace(/\D/g, '');
        if (!digits || digits.length < 10) {
            errors.push('Mobile number must contain 10 digits');
        } else {
            const last10 = digits.slice(-10);
            if (!/^[0-9]{10}$/.test(last10)) {
                errors.push('Please enter a valid 10 digit mobile number');
            } else {
                // normalize phone to last 10 digits
                data.phone = last10;
            }
        }

        // No message length validation (only phone and email required)

        return errors;
    }

    /**
     * Extract form data
     */
    function extractFormData(form) {
        const formData = new FormData(form);
        const query = new URLSearchParams(window.location.search);
        const data = {};

        // Try to get data from named inputs
        data.name = formData.get('name') || form.querySelector('input[type="text"]')?.value || 
                    form.querySelector('input[placeholder*="Name" i]')?.value || '';
        data.email = formData.get('email') || form.querySelector('input[type="email"]')?.value || 
                     form.querySelector('input[placeholder*="Email" i]')?.value || '';
        data.phone = formData.get('phone') || form.querySelector('input[type="tel"]')?.value || 
                     form.querySelector('input[placeholder*="Phone" i], input[placeholder*="Mobile" i]')?.value || '';
        data.message = formData.get('message') || form.querySelector('textarea')?.value || '';
        data.subject = formData.get('subject') || form.querySelector('select[name="subject"]')?.value || 
                       form.querySelector('input[name="subject"]')?.value || 'Contact Form Submission';
        data.company = formData.get('company') || '';
        data.product = formData.get('product') || formData.get('productName')
            || form.dataset.product || query.get('product') || '';
        const requestedSourcePage = form.dataset.sourcePage || query.get('sourcePage') || '';
        const sourcePage = /^\/[a-z0-9/_-]+$/i.test(requestedSourcePage)
            && requestedSourcePage.indexOf('//') === -1
            && requestedSourcePage.indexOf('..') === -1
            ? requestedSourcePage
            : '';
        data.productId = form.dataset.productId || query.get('productId')
            || formData.get('product_id') || formData.get('productId') || '';
        data.source = form.dataset.enquirySource || (data.productId || data.product
            ? 'Product enquiry'
            : (form.id === 'contactForm' ? 'Contact Us' : (form.id === 'enquiryForm' ? 'Product enquiry' : (form.name || 'Website form'))));
        data.page = sourcePage || window.location.pathname;
        data.pageUrl = window.location.origin + data.page;
        return data;
    }

    /**
     * Submit form data to backend
     */
    async function submitForm(formData) {
        try {
            const response = await fetch(CONFIG.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(formData)
            });

            const result = await response.json().catch(() => ({}));

            if (!response.ok) {
                // prefer server-side validation errors if provided
                if (result && result.errors && Array.isArray(result.errors) && result.errors.length) {
                    throw new Error(result.errors.join('\n'));
                }
                throw new Error(result.message || 'Failed to send message');
            }

            return result;
        } catch (error) {
            console.error('Form submission error:', error);
            throw error;
        }
    }

    /**
     * Handle form submission
     */
    async function handleFormSubmit(event) {
        event.preventDefault();

        const form = event.target;
        const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');

        console.log('Form submission started - OTP verified status:', form.dataset.otpVerified);

        try {
            // Extract form data
            const formData = extractFormData(form);

            // Client-side validation
            const errors = validateFormData(formData);
            // OTP verification check - ensure the user has verified the number
            if (form.dataset.otpVerified !== 'true') {
                errors.push('Please verify your mobile number with OTP');
                console.warn('Form submission blocked - OTP not verified');
            }
            if (errors.length) {
                const err = showMessage(errors.join('\n'), 'error');
                form.insertBefore(err, form.firstChild);
                setTimeout(() => err.remove(), 5000);
                return;
            }

            console.log('Validation passed, submitting form...');

            // Show loading state
            setButtonLoading(submitButton, true);

            // Submit form
            await submitForm(formData);

            // Redirect to thank you page immediately
            window.location.href = CONFIG.thankYouPage;

        } catch (error) {
            console.error('Form submission error:', error);
            // Show error message
            const errorMessage = showMessage(
                error.message || 'Failed to send message. Please try again.',
                'error'
            );
            form.insertBefore(errorMessage, form.firstChild);
            setTimeout(() => errorMessage.remove(), 5000);

        } finally {
            // Reset button state
            setButtonLoading(submitButton, false);
        }
    }

    function ensureCompanyField(form) {
        if (form.querySelector('[name="company"]')
            || !form.querySelector('input[type="email"]')
            || !form.querySelector('input[name="name"], input[placeholder*="name" i]')) {
            return;
        }
        const label = document.createElement('label');
        label.className = 'form-group';
        const caption = document.createElement('span');
        caption.textContent = 'Company name (optional)';
        const input = document.createElement('input');
        input.type = 'text';
        input.name = 'company';
        input.maxLength = 200;
        input.autocomplete = 'organization';
        input.placeholder = 'Company name';
        label.append(caption, input);
        const productField = form.querySelector('[name="product"]');
        const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
        const insertBefore = productField ? productField.closest('.form-group, .form-row') : submitButton;
        if (insertBefore && insertBefore.parentNode === form) {
            form.insertBefore(label, insertBefore);
        } else if (submitButton && submitButton.parentNode) {
            submitButton.parentNode.insertBefore(label, submitButton);
        } else {
            form.appendChild(label);
        }
    }

    function applyProductContext(form) {
        const query = new URLSearchParams(window.location.search);
        const productId = query.get('productId');
        const productName = query.get('product');
        const sourcePage = query.get('sourcePage');
        if (productId) form.dataset.productId = productId;
        if (productName) form.dataset.product = productName;
        if (sourcePage && sourcePage.charAt(0) === '/') form.dataset.sourcePage = sourcePage;
        const productField = form.querySelector('select[name="product"]');
        if (productField && productName) {
            const existing = Array.from(productField.options).find(function (option) {
                return option.value === productName;
            });
            if (existing) {
                productField.value = productName;
            } else {
                const option = document.createElement('option');
                option.value = productName;
                option.textContent = productName;
                productField.appendChild(option);
                productField.value = productName;
            }
        }
    }

    async function handleSpecialFormSubmit(event) {
        const form = event.target;
        if (!form || (form.id !== 'enquiryForm' && form.id !== 'contactForm')) return;

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
        const formData = extractFormData(form);
        const errors = validateFormData(formData);
        if (form.id !== 'enquiryForm' && form.dataset.otpVerified !== 'true') {
            errors.push('Please verify your mobile number with OTP');
        }
        if (errors.length) {
            const errorMessage = showMessage(errors.join('\n'), 'error');
            form.insertBefore(errorMessage, form.firstChild);
            setTimeout(() => errorMessage.remove(), 5000);
            return;
        }

        try {
            if (submitButton) setButtonLoading(submitButton, true);
            await submitForm(formData);
            window.location.href = CONFIG.thankYouPage;
        } catch (error) {
            const errorMessage = showMessage(error.message || 'Failed to send your enquiry. Please try again.', 'error');
            form.insertBefore(errorMessage, form.firstChild);
            setTimeout(() => errorMessage.remove(), 5000);
        } finally {
            if (submitButton) setButtonLoading(submitButton, false);
        }
    }

    /**
     * Initialize form handlers
     */
    function initializeForms() {
        // Find all forms on the page
        const forms = document.querySelectorAll('form');

        console.log(`🔍 Found ${forms.length} form(s) on page`);

        forms.forEach(form => {
            applyProductContext(form);
            ensureCompanyField(form);
            // Skip if already initialized
            if (form.dataset.danfrostInitialized) {
                console.log('⏭️ Form already initialized:', form.id || form.className);
                return;
            }

            // These forms keep their existing OTP controls; submission is handled by the delegated listener.
            if (form.id === 'enquiryForm' || form.id === 'contactForm') {
                form.dataset.danfrostInitialized = 'true';
                console.log('⏭️ Skipping ' + form.id + ' (has own handlers)');
                return;
            }

            console.log('✅ Initializing form:', form.id || form.className);

            // Add name attributes to inputs if missing
            const nameInput = form.querySelector('input[type="text"]');
            const emailInput = form.querySelector('input[type="email"]');
            const phoneInput = form.querySelector('input[type="tel"]');
            const messageInput = form.querySelector('textarea');

            if (nameInput && !nameInput.name) nameInput.name = 'name';
            if (emailInput && !emailInput.name) emailInput.name = 'email';
            if (phoneInput && !phoneInput.name) phoneInput.name = 'phone';
            if (messageInput && !messageInput.name) messageInput.name = 'message';

            // Setup OTP behaviour if phone field exists
            if (phoneInput) {
                console.log('📱 Setting up OTP for form:', form.id || form.className);
                setupOtpForForm(form, phoneInput);
            } else {
                console.log('⚠️ No phone input found in form:', form.id || form.className);
            }

            // Attach submit handler
            form.addEventListener('submit', handleFormSubmit);
            form.dataset.danfrostInitialized = 'true';
        });

        console.log(`✅ Initialized ${forms.length} form(s) with Danfrost email handler`);
    }

    document.addEventListener('submit', handleSpecialFormSubmit, true);

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeForms);
    } else {
        initializeForms();
    }

    // Re-initialize after a delay to catch dynamically loaded forms (header/footer)
    setTimeout(initializeForms, 500);
    setTimeout(initializeForms, 1500);

    // OTP helpers
    async function sha256Hex(text) {
        const enc = new TextEncoder();
        const data = enc.encode(text);
        const hashBuffer = await crypto.subtle.digest('SHA-256', data);
        const hashArray = Array.from(new Uint8Array(hashBuffer));
        return hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
    }

    // Setup OTP UI and logic for a form's phone input
    function setupOtpForForm(form, phoneInput) {
        // Initialize OTP verification flag
        form.dataset.otpVerified = 'false';
        
        // create container if not already present
        let container = form.querySelector('.otp-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'otp-container form-group';
            container.innerHTML = `
                <button type="button" class="send-otp-btn">Send OTP</button>
                <div class="otp-section" style="display:none;">
                    <input type="text" class="otp-input" name="otp" placeholder="Enter 4-digit OTP" maxlength="4" autocomplete="one-time-code">
                    <button type="button" class="verify-otp-btn">Verify OTP</button>
                    <button type="button" class="resend-otp-btn" style="display:none;">Resend OTP</button>
                </div>
                <span class="otp-status"></span>
            `;
            phoneInput.parentNode.insertBefore(container, phoneInput.nextSibling);
        }

        const sendBtn    = container.querySelector('.send-otp-btn');
        const otpSection = container.querySelector('.otp-section');
        const otpInput   = container.querySelector('.otp-input');
        const verifyBtn  = container.querySelector('.verify-otp-btn');
        const resendBtn  = container.querySelector('.resend-otp-btn');
        const statusSpan = container.querySelector('.otp-status');
        let currentOtp   = '';

        function setStatus(msg, color) {
            statusSpan.textContent = msg;
            statusSpan.style.color = color || '#555';
        }

        function doSend() {
            const phoneVal = phoneInput.value.trim();
            if (!isValidPhone(phoneVal)) {
                setStatus('Enter a valid 10-digit number', '#e53e3e');
                return;
            }
            currentOtp = '';
            form.dataset.otpVerified = 'false';
            sendBtn.disabled    = true;
            sendBtn.textContent = 'Sending...';
            resendBtn.disabled  = true;
            setStatus('', '');

            const digits = phoneVal.replace(/\D/g, '').slice(-10);
            currentOtp   = String(Math.floor(1000 + Math.random() * 9000));
            const url    = `/backend/send-otp.php?number=${encodeURIComponent(digits)}&message=${encodeURIComponent(currentOtp)}`;

            fetch(url)
                .then(r => {
                    if (!r.ok) {
                        throw new Error(`HTTP error! status: ${r.status}`);
                    }
                    return r.json();
                })
                .then(data => {
                    if (data && data.success) {
                        sendBtn.style.display    = 'none';
                        otpSection.style.display = 'flex';
                        resendBtn.style.display  = 'inline-block';
                        resendBtn.disabled       = false;
                        otpInput.value           = '';
                        otpInput.focus();
                        setStatus('OTP sent to ' + phoneVal, '#38a169');
                    } else {
                        throw new Error(data.error || 'Failed to send OTP');
                    }
                })
                .catch(err => {
                    console.error('OTP send error:', err);
                    currentOtp             = '';
                    sendBtn.disabled       = false;
                    sendBtn.textContent    = 'Send OTP';
                    resendBtn.disabled     = false;
                    setStatus('Failed to send OTP: ' + err.message, '#e53e3e');
                });
        }

        sendBtn.addEventListener('click', doSend);

        resendBtn.addEventListener('click', () => {
            verifyBtn.disabled         = false;
            verifyBtn.textContent      = 'Verify OTP';
            verifyBtn.style.background = '';
            doSend();
        });

        verifyBtn.addEventListener('click', () => {
            const entered = otpInput.value.trim();
            if (!currentOtp) { setStatus('Send OTP first', '#e53e3e'); return; }
            if (entered.length !== 4) { setStatus('Enter the 4-digit OTP', '#e53e3e'); return; }
            if (entered === currentOtp) {
                setStatus('Mobile verified!', '#38a169');
                form.dataset.otpVerified   = 'true';
                verifyBtn.disabled         = true;
                verifyBtn.textContent      = 'Verified';
                verifyBtn.style.background = '#38a169';
                resendBtn.style.display    = 'none';
            } else {
                otpInput.value = '';
                otpInput.focus();
                setStatus('Incorrect OTP. Try again or resend.', '#e53e3e');
            }
        });

        phoneInput.addEventListener('input', () => {
            currentOtp = '';
            form.dataset.otpVerified   = 'false';
            otpSection.style.display   = 'none';
            sendBtn.style.display      = '';
            sendBtn.disabled           = false;
            sendBtn.textContent        = 'Send OTP';
            resendBtn.style.display    = 'none';
            verifyBtn.disabled         = false;
            verifyBtn.textContent      = 'Verify OTP';
            verifyBtn.style.background = '';
            otpInput.value             = '';
            setStatus('', '');
        });
    }

    // Make init function globally available for manual initialization
    window.initDanfrostForms = initializeForms;

})();
