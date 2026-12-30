/* Unobtrusive prototype navigation & safe POST interception for static GitHub Pages */
(function () {
  'use strict';
  const P = window.UEMP_PROTO_PREFIX || './';

  function notify(msg, type = 'success') {
    if (window.UEMPToast && typeof window.UEMPToast.show === 'function') {
      window.UEMPToast.show(msg, type);
      return;
    }
    const bar = document.createElement('div');
    bar.textContent = msg;
    bar.style.cssText = 'position:fixed;left:50%;bottom:68px;transform:translateX(-50%);z-index:9999;padding:10px 18px;border-radius:12px;background:#1D4E89;color:#fff;font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.22);max-width:90vw;text-align:center;';
    document.body.appendChild(bar);
    setTimeout(() => bar.remove(), 3000);
  }

  // Disable native required checks so visitors can click straight through with zero password
  function relaxForms() {
    document.querySelectorAll('form').forEach(f => {
      f.setAttribute('novalidate', 'novalidate');
    });
  }

  // Intercept POST forms so visitors can click straight through with zero login/404s
  document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!form || form.tagName !== 'FORM') return;
    const action = (form.getAttribute('action') || '').toLowerCase();
    const cur = (location.pathname || '').toLowerCase();
    e.preventDefault();

    if (cur.endsWith('auth-login.html') || action.includes('login_submit')) {
      notify('Demo mode — opening Student Portal (no password required).');
      setTimeout(() => { location.href = P + 'pages/user-voting_booth.html'; }, 350);
    } else if (cur.endsWith('auth-register.html') || action.includes('register_submit')) {
      notify('Demo mode — registration simulated.');
      setTimeout(() => { location.href = P + 'pages/auth-verify_email.html'; }, 350);
    } else if (cur.endsWith('auth-forgot_password.html') || action.includes('forgot_password')) {
      notify('Demo mode — simulated 6-digit OTP sent.');
      setTimeout(() => { location.href = P + 'pages/auth-reset_password.html'; }, 350);
    } else if (cur.endsWith('auth-reset_password.html') || action.includes('reset_password')) {
      notify('Demo mode — password reset simulated.');
      setTimeout(() => { location.href = P + 'pages/auth-login.html'; }, 350);
    } else if (cur.endsWith('auth-mfa_verify.html') || action.includes('mfa_verify')) {
      notify('Demo mode — 2FA verified.');
      setTimeout(() => { location.href = P + 'pages/user-voting_booth.html'; }, 350);
    } else if (action.includes('logout')) {
      notify('Demo mode — returned to Sign In.');
      setTimeout(() => { location.href = P + 'pages/auth-login.html'; }, 300);
    } else if (cur.endsWith('user-voting_booth.html') || action.includes('vote/cast')) {
      notify('Demo mode — simulated ballot cast! Opening receipt verifier.');
      setTimeout(() => { location.href = P + 'pages/auth-verify_receipt.html'; }, 550);
    } else if (cur.endsWith('auth-verify_receipt.html') || action.includes('verify_receipt')) {
      notify('Demo mode — receipt inclusion verified ✓');
    } else if (cur.endsWith('superadmin-settings.html') || action.includes('send_test_email') || action.includes('save_mail_config')) {
      notify('Demo mode — SMTP action simulated (no real email sent).');
    } else {
      notify('Interactive preview — action simulated locally (no DB modified).');
    }
  }, true);

  // Mount compact floating role switcher dock (keeps real UEMP header & sidebar untouched!)
  function mountDock() {
    if (document.querySelector('.uemp-proto-dock')) return;
    const dock = document.createElement('div');
    dock.className = 'uemp-proto-dock';
    dock.innerHTML = `
      <div class="uemp-proto-panel" id="uemp-proto-panel" role="dialog" aria-label="Prototype role switcher">
        <div class="uemp-proto-title">Jump to Real Page (No Login)</div>
        <div class="uemp-proto-grid">
          <a class="uemp-proto-link" href="${P}index.html">Home</a>
          <a class="uemp-proto-link" href="${P}pages/auth-login.html">Sign In</a>
          <a class="uemp-proto-link" href="${P}pages/auth-register.html">Register</a>
          <a class="uemp-proto-link" href="${P}pages/auth-verify_receipt.html">Verify Receipt</a>
          <a class="uemp-proto-link" href="${P}pages/user-voting_booth.html">Student Booth</a>
          <a class="uemp-proto-link" href="${P}pages/user-profile.html">Student Profile</a>
          <a class="uemp-proto-link" href="${P}pages/user-candidates.html">Candidates</a>
          <a class="uemp-proto-link" href="${P}pages/user-results.html">Results</a>
          <a class="uemp-proto-link" href="${P}pages/admin-dashboard.html">Uni Admin</a>
          <a class="uemp-proto-link" href="${P}pages/admin-user_management.html">Users & CSV</a>
          <a class="uemp-proto-link" href="${P}pages/commissioner-dashboard.html">Commissioner</a>
          <a class="uemp-proto-link" href="${P}pages/superadmin-settings.html">Super Admin</a>
          <a class="uemp-proto-link" href="${P}pages/api-v1.html">API v1</a>
          <a class="uemp-proto-link" href="${P}pages/pages-audit_registry.html">Merkle Board</a>
        </div>
        <div class="uemp-proto-note">Real UEMP views rendered statically with demo data in the name of <strong>MD. MOHIT JAHAN SHUVO</strong>.</div>
      </div>
      <button type="button" class="uemp-proto-toggle" id="uemp-proto-toggle" aria-expanded="false">
        <span class="uemp-proto-dot"></span>
        <span>Switch Role / Page</span>
      </button>`;
    document.body.appendChild(dock);
    const btn = dock.querySelector('#uemp-proto-toggle');
    const panel = dock.querySelector('#uemp-proto-panel');
    btn.addEventListener('click', () => {
      const open = panel.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { relaxForms(); mountDock(); });
  } else {
    relaxForms();
    mountDock();
  }
})();
