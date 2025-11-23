// auth.js

// ---------- Modal helpers ----------
function openModal(modalType) {
  const modal        = document.getElementById('auth-modal');
  const loginForm    = document.getElementById('login-form');
  const registerForm = document.getElementById('register-form');
  const msg          = document.getElementById('verification-message');
  const regBtn       = document.getElementById('register-button');
  const verifyBtn    = document.getElementById('verify-button');

  if (!modal) return;

  // reset UI
  if (loginForm)    loginForm.reset();
  if (registerForm) registerForm.reset();
  if (msg)          msg.textContent = '';
  if (regBtn)       regBtn.disabled = true;
  if (verifyBtn)    verifyBtn.disabled = true;
  isCodeVerified = false;

  modal.style.display = 'block';
  if (modalType === 'login') {
    if (loginForm)    loginForm.style.display = 'block';
    if (registerForm) registerForm.style.display = 'none';
  } else {
    if (loginForm)    loginForm.style.display = 'none';
    if (registerForm) registerForm.style.display = 'block';
  }
}

function closeModal() {
  const loginForm    = document.getElementById('login-form');
  const registerForm = document.getElementById('register-form');
  const msg          = document.getElementById('verification-message');
  const regBtn       = document.getElementById('register-button');
  const verifyBtn    = document.getElementById('verify-button');
  const modal        = document.getElementById('auth-modal');

  if (loginForm)    loginForm.reset();
  if (registerForm) registerForm.reset();
  if (msg)          msg.textContent = '';
  if (regBtn)       regBtn.disabled = true;
  if (verifyBtn)    verifyBtn.disabled = true;
  isCodeVerified = false;

  if (modal) modal.style.display = 'none';
}

// ---------- Global state for email verification ----------
let isCodeVerified = false;
let currentEmail   = '';

function showMessage(message, color) {
  const msgElement = document.getElementById('verification-message');
  if (!msgElement) return;
  msgElement.textContent = message;
  msgElement.style.color = color || '#333';
}

// ---------- Utility: fetch JSON safely ----------
async function fetchJSON(url, options = {}) {
  const res = await fetch(url, options);
  const text = await res.text();
  let data;
  try {
    data = JSON.parse(text);
  } catch (e) {
    throw new Error(`Unexpected server response from ${url}:\n\n${text}`);
  }
  if (!res.ok || data.success === false) {
    throw new Error(data.message || `${res.status} ${res.statusText}`);
  }
  return data;
}

// ---------- Send verification code ----------
function sendCode() {
  // ✅ Get email specifically from the REGISTER form
  const registerForm = document.getElementById('register-form');
  let emailInput = null;

  if (registerForm) {
    // Prefer input[name="email"] inside the register form
    emailInput = registerForm.querySelector('input[name="email"]');
  }

  // Fallback: global #email if needed
  if (!emailInput) {
    emailInput = document.getElementById('email');
  }

  const email = emailInput ? emailInput.value.trim() : '';

  if (!email) {
    alert('Please enter your email');
    return;
  }

  currentEmail = email;

  fetchJSON('PHP/sendcode.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `email=${encodeURIComponent(email)}`
  })
    .then(data => {
      showMessage(data.message || 'Verification code sent to your email!', 'green');
    })
    .catch(err => {
      showMessage(err.message || 'Failed to send code', 'red');
    });
}

// ---------- Verify code ----------
function verifyCode() {
  const codeInput = document.getElementById('verification-code');
  const code = codeInput ? codeInput.value.trim() : '';

  if (!currentEmail || !code) {
    showMessage('Please enter both email and verification code', 'red');
    return;
  }

  fetchJSON('PHP/verify.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `email=${encodeURIComponent(currentEmail)}&code=${encodeURIComponent(code)}`
  })
    .then(data => {
      showMessage(data.message || 'Email verified!', 'green');
      const regBtn = document.getElementById('register-button');
      if (regBtn) regBtn.disabled = false;
      isCodeVerified = true;
    })
    .catch(err => {
      showMessage(err.message || 'Verification failed.', 'red');
      const regBtn = document.getElementById('register-button');
      if (regBtn) regBtn.disabled = true;
      isCodeVerified = false;
    });
}

// ---------- Register ----------
function registerUser(e) {
  e.preventDefault();

  if (!isCodeVerified) {
    showMessage('Please verify your email first', 'red');
    return;
  }

  const form = document.getElementById('register-form');
  if (!form) {
    showMessage('Registration form not found.', 'red');
    return;
  }

  const formData = new FormData(form);

  fetchJSON('PHP/register.php', {
    method: 'POST',
    body: formData
  })
    .then(data => {
      alert(data.message || 'Registered successfully.');
      closeModal();
      if (data.redirect) window.open(data.redirect, '_blank');
    })
    .catch(err => {
      console.error('Register error:', err);
      showMessage(err.message || 'An error occurred during registration.', 'red');
    });
}

// ---------- Close modal when clicking overlay ----------
window.addEventListener('click', (event) => {
  const modal = document.getElementById('auth-modal');
  if (event.target === modal) closeModal();
});

// ---------- Wire up UI on load ----------
document.addEventListener('DOMContentLoaded', () => {
  // “Book Now” smooth scroll (if you still use it)
  document.querySelectorAll('.book-now-button').forEach(btn => {
    btn.addEventListener('click', () => {
      const booking = document.getElementById('booking');
      if (booking) booking.scrollIntoView({ behavior: 'smooth' });
    });
  });

  // Enable “Verify” button only at 6 chars
  const codeInput = document.getElementById('verification-code');
  const verifyBtn = document.getElementById('verify-button');
  if (codeInput && verifyBtn) {
    verifyBtn.disabled = true;
    codeInput.addEventListener('input', () => {
      verifyBtn.disabled = codeInput.value.trim().length !== 6;
    });
  }

  // Register form
  const registerForm = document.getElementById('register-form');
  if (registerForm) registerForm.addEventListener('submit', registerUser);

  // Simple contact form toast
  const contactForm = document.querySelector('.contact-form');
  if (contactForm) {
    contactForm.addEventListener('submit', (e) => {
      e.preventDefault();
      alert('Thank you for your message! We will get back to you soon.');
      contactForm.reset();
    });
  }

  // Booking form guard (login required)
  const bookingForm = document.querySelector('.booking-form');
  if (bookingForm) {
    bookingForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const isLoggedIn = sessionStorage.getItem('userLoggedIn');
      if (!isLoggedIn) {
        alert('Please login before booking.');
        openModal('login');
      } else {
        alert('Booking request submitted! We will confirm your reservation shortly.');
        bookingForm.reset();
      }
    });
  }

  // ✅ LOGIN — normalize role, save email/username, redirect
  const loginForm = document.getElementById('login-form');
  if (loginForm) {
    loginForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const formData = new FormData(loginForm);

      fetchJSON('PHP/login.php', { method: 'POST', body: formData })
        .then((data) => {
          if (!data || !data.success) {
            alert((data && data.message) || 'Invalid email or password.');
            return;
          }

          // Persist login flag
          sessionStorage.setItem('userLoggedIn', 'true');

          // Get email to store for PayPal / bookings
          const fallbackEmail = formData.get('email') || formData.get('login_email') || '';
          const emailToStore  = data.email || fallbackEmail || '';

          if (emailToStore) {
            sessionStorage.setItem('email', emailToStore);
          }

          // Username for greeting
          sessionStorage.setItem('username', data.username || emailToStore);

          // Normalize role and enforce destination
          const role = (data.role || '').toString().trim().toLowerCase() || 'user';
          sessionStorage.setItem('role', role);

          console.log('login.php → role:', role, 'email:', emailToStore);

          closeModal();

          if (role === 'admin') {
            window.location.assign('PHP/admin_dashboard.php');
          } else {
            window.location.assign('Unisan2.html');
          }
        })
        .catch((err) => {
          console.error('Login error:', err);
          alert(err.message || 'An error occurred during login.');
        });
    });
  }
});
