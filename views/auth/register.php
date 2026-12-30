<?php
/**
 * University Election Management Platform (UEMP)
 * Student Registration Page (Split-Screen Institutional v2)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Register';
$extra_css = ['auth'];

try {
    $db = Database::getInstance();
    $universities_list = $db->query("SELECT id, name, slug FROM universities WHERE status = 'active' ORDER BY name ASC")->fetchAll() ?: [];
} catch (Exception $e) {
    $universities_list = [];
}

$uni_id = (int)($_SESSION['university_id'] ?? 0);
$faculties_list = [];
if ($uni_id > 0) {
    try {
        $st = Database::getInstance()->prepare("SELECT id, name FROM faculties WHERE university_id = :uni_id AND is_archived = FALSE ORDER BY name ASC");
        $st->execute(['uni_id' => $uni_id]);
        $faculties_list = $st->fetchAll() ?: [];
    } catch (Exception $e) {
        $faculties_list = [];
    }
}

$error_msg = '';
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'csrf_validation_failed': $error_msg = 'Security token verification failed. Please retry.'; break;
        case 'missing_fields':         $error_msg = 'Please complete all required fields.'; break;
        case 'terms_required':         $error_msg = 'You must agree to the Terms of Service & Privacy Policy.'; break;
        case 'invalid_fields':         $error_msg = 'Please check your name, email, student ID, and phone number format.'; break;
        case 'invalid_department':     $error_msg = 'Selected department does not exist.'; break;
        case 'invalid_batch':          $error_msg = 'Selected batch does not belong to the chosen department.'; break;
        case 'password_mismatch':      $error_msg = 'Passwords do not match.'; break;
        case 'weak_password':          $error_msg = 'Password must be 8–72 characters with uppercase, lowercase, a number, and a symbol.'; break;
        case 'invalid_file_type':      $error_msg = 'Only JPEG and PNG profile photos are allowed.'; break;
        case 'file_too_large':         $error_msg = 'Profile photo must be 2 MB or smaller.'; break;
        case 'file_upload_failed':     $error_msg = 'Failed to upload profile photo. Please try again.'; break;
        case 'photo_required':         $error_msg = 'A profile photo is required for student verification.'; break;
        case 'student_id_exists':      $error_msg = 'This Student ID is already registered at that university.'; break;
        case 'email_exists':           $error_msg = 'This email address is already registered at that university.'; break;
        case 'registration_failed':    $error_msg = 'Registration failed. Please check your details and try again.'; break;
        default:                       $error_msg = 'An error occurred during registration. Please try again.';
    }
}
?>

<div class="auth-wrapper">
    <div class="auth-split wide">
        <aside class="auth-aside">
            <div>
                <div class="auth-aside-badge">Student Onboarding</div>
                <h2 class="auth-aside-title">Join Your Campus Election Portal</h2>
                <p class="auth-aside-copy">Register with your official student credentials and a clear ID photo. Administrators verify accounts before ballot access opens.</p>
                <ul class="auth-trust-list">
                    <li class="auth-trust-item"><span class="auth-trust-icon">1</span><span>Fill in your student details &amp; academic unit</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">2</span><span>Verify your email via the link we send you</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">3</span><span>Wait for university admin verification approval</span></li>
                </ul>
            </div>
            <div class="auth-aside-footer">
                <span>Protected by UEMP</span>
                <span>100% Anonymous Ballots</span>
            </div>
        </aside>

        <div class="auth-card in-split">
            <div class="auth-header">
                <h1 class="auth-title">Create Student Account</h1>
                <p class="auth-subtitle">All fields marked required must match your university record</p>
            </div>

            <?php if ($error_msg !== ''): ?>
                <div class="auth-status status-error"><span>!</span><span><?php echo esc($error_msg); ?></span></div>
            <?php endif; ?>

            <div id="client-error-container" class="auth-status status-error" style="display: none;">
                <span>!</span><span id="client-error-msg"></span>
            </div>

            <form action="<?= url('/auth/register_submit') ?>" method="POST" enctype="multipart/form-data" id="register-form">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px;">
                    <div class="form-group">
                        <label for="student_id" class="form-label">Student ID</label>
                        <input type="text" name="student_id" id="student_id" class="form-input" value="<?php echo esc(old('student_id')); ?>" placeholder="e.g. CSE-2201" maxlength="50" required>
                    </div>
                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="full_name" class="form-input" value="<?php echo esc(old('full_name')); ?>" placeholder="e.g. Mohit Jahan" maxlength="150" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px;">
                    <div class="form-group">
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" name="email" id="email" class="form-input" value="<?php echo esc(old('email')); ?>" placeholder="student@univ.edu" maxlength="150" required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" name="phone" id="phone" class="form-input" value="<?php echo esc(old('phone')); ?>" placeholder="+8801700000000" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="university_search" class="form-label">University</label>
                    <input type="search" id="university_search" class="form-input" placeholder="Search by name or acronym (e.g. DU, BUET, GUB, NSU)..." style="margin-bottom: 6px; padding: 8px 12px; font-size: 13px;" autocomplete="off">
                    <select name="university_id" id="university_id" class="form-input" required>
                        <option value="">Select University</option>
                        <?php foreach ($universities_list as $uni): ?>
                            <option value="<?php echo (int)$uni['id']; ?>" data-slug="<?php echo esc($uni['slug'] ?? ''); ?>" <?php echo ($uni_id === (int)$uni['id']) ? 'selected' : ''; ?>>
                                <?php echo esc($uni['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px;">
                    <div class="form-group">
                        <label for="faculty_id" class="form-label">Faculty</label>
                        <select name="faculty_id" id="faculty_id" class="form-input" required <?php echo $uni_id > 0 ? '' : 'disabled'; ?>>
                            <option value="">Select Faculty</option>
                            <?php foreach ($faculties_list as $fac): ?>
                                <option value="<?php echo (int)$fac['id']; ?>"><?php echo esc($fac['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="department_id" class="form-label">Department</label>
                        <select name="department_id" id="department_id" class="form-input" required disabled>
                            <option value="">Select Department</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="batch_id" class="form-label" style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                        <span>Batch / Session</span>
                        <span id="batch-term-badge" style="display:none;font-family:var(--font-mono);font-size:10px;font-weight:600;padding:3px 9px;border-radius:999px;background:var(--neo-bg);box-shadow:var(--neo-inset-sm);color:rgb(var(--color-primary-rgb));letter-spacing:0.06em;text-transform:uppercase;"></span>
                    </label>
                    <select name="batch_id" id="batch_id" class="form-input" required disabled>
                        <option value="">Select Batch / Session</option>
                    </select>
                </div>

                <div class="photo-upload-container">
                    <label for="photo" class="photo-preview-box" id="photo-preview-content" title="Click to choose photo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--text-muted);">
                            <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                            <circle cx="12" cy="13" r="4"></circle>
                        </svg>
                    </label>
                    <div class="photo-upload-meta">
                        <span class="photo-upload-label">Profile Photo (Required)</span>
                        <span class="photo-upload-hint">JPEG or PNG, max 2 MB. Used by admins for identity review.</span>
                        <div style="display: flex; gap: 8px; margin-top: 4px;">
                            <label for="photo" class="btn btn-secondary" style="padding: 5px 10px; font-size: 12px; cursor: pointer;">Choose Photo</label>
                            <button type="button" id="photo-reset-btn" class="btn btn-secondary" style="padding: 5px 10px; font-size: 12px; display: none;">Remove</button>
                        </div>
                    </div>
                    <input type="file" name="photo" id="photo" accept="image/jpeg,image/png" required style="display: none;">
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px;">
                    <div class="form-group">
                        <label for="password" class="form-label">Password</label>
                        <div class="password-input-container">
                            <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                        </div>
                        <div class="pw-strength-wrap">
                            <div class="pw-strength-bar"><div class="pw-strength-fill" id="pw-fill"></div></div>
                            <div class="pw-strength-label"><span>8+ chars, Aa, 0-9, symbol</span><span id="pw-score"></span></div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm" class="form-label">Confirm Password</label>
                        <div class="password-input-container">
                            <input type="password" name="password_confirm" id="password_confirm" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                        </div>
                        <small id="pw-match-hint" style="display: none; font-size: 11.5px; margin-top: 4px;"></small>
                    </div>
                </div>

                <label style="display: flex; align-items: flex-start; gap: 10px; font-size: 12.5px; color: var(--text-secondary); margin: 4px 0 18px; cursor: pointer;">
                    <input type="checkbox" name="terms_accepted" id="terms_accepted" value="1" required style="margin-top: 2px; accent-color: rgb(var(--color-primary-rgb));">
                    <span>I agree to the <a href="<?= url('/pages/terms') ?>" class="auth-link" target="_blank">Terms of Service</a> and <a href="<?= url('/pages/privacy_policy') ?>" class="auth-link" target="_blank">Privacy Policy</a>, and confirm my student information is accurate.</span>
                </label>

                <button type="submit" class="btn btn-primary btn-block">Create Account</button>
            </form>

            <div class="auth-footer-links" style="justify-content: center;">
                <span style="color: var(--text-muted);">Already registered? <a href="<?= url('/auth/login') ?>" class="auth-link">Sign In</a></span>
            </div>
        </div>
    </div>
</div>

<script>
window.runWhenReady(() => {
    const errBox = document.getElementById('client-error-container');
    const errMsg = document.getElementById('client-error-msg');
    function showErr(msg) {
        if (!errBox || !errMsg) return;
        errMsg.textContent = msg;
        errBox.style.display = 'flex';
    }

    // Searchable university picker (supports name, slug & acronyms like BUET, DU, GUB, NSU)
    const uniSearch = document.getElementById('university_search');
    const uniSelect = document.getElementById('university_id');
    if (typeof window.uempBindUniversitySearch === 'function') {
        window.uempBindUniversitySearch(uniSearch, uniSelect);
    }

    // Photo preview, drag-and-drop zone & client-side validation + reset
    const photoInput = document.getElementById('photo');
    const photoZone = document.querySelector('.photo-upload-container');
    const previewBox = document.getElementById('photo-preview-content');
    const resetBtn = document.getElementById('photo-reset-btn');
    const defaultIcon = previewBox.innerHTML;
    if (photoZone && photoInput) {
        ['dragenter', 'dragover'].forEach(evt => photoZone.addEventListener(evt, e => {
            e.preventDefault();
            photoZone.classList.add('is-dragover');
        }));
        ['dragleave', 'drop'].forEach(evt => photoZone.addEventListener(evt, e => {
            e.preventDefault();
            photoZone.classList.remove('is-dragover');
        }));
        photoZone.addEventListener('drop', e => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                photoInput.files = e.dataTransfer.files;
                photoInput.dispatchEvent(new Event('change'));
            }
        });
    }
    photoInput.addEventListener('change', () => {
        const file = photoInput.files[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png'].includes(file.type)) {
            showErr('Please select a JPEG or PNG image.');
            photoInput.value = '';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            showErr('Profile photo must be 2 MB or smaller.');
            photoInput.value = '';
            return;
        }
        if (errBox) errBox.style.display = 'none';
        const reader = new FileReader();
        reader.onload = e => {
            previewBox.innerHTML = '';
            const img = document.createElement('img');
            img.src = e.target.result;
            img.alt = 'Preview';
            previewBox.appendChild(img);
            resetBtn.style.display = 'inline-flex';
        };
        reader.readAsDataURL(file);
    });
    resetBtn.addEventListener('click', () => {
        photoInput.value = '';
        previewBox.innerHTML = defaultIcon;
        resetBtn.style.display = 'none';
    });

    // Password strength + match indicator
    const pw = document.getElementById('password');
    const pw2 = document.getElementById('password_confirm');
    const fill = document.getElementById('pw-fill');
    const scoreEl = document.getElementById('pw-score');
    const matchHint = document.getElementById('pw-match-hint');
    pw.addEventListener('input', () => {
        const v = pw.value;
        let s = 0;
        if (v.length >= 8) s++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
        if (/[0-9]/.test(v)) s++;
        if (/[^A-Za-z0-9\s]/.test(v)) s++;
        const colors = ['#EF4444', '#F59E0B', '#3B82F6', '#10B981'];
        const labels = ['Weak', 'Fair', 'Good', 'Strong'];
        fill.style.width = (s * 25) + '%';
        fill.style.background = v ? colors[Math.max(0, s - 1)] : 'transparent';
        scoreEl.textContent = v ? labels[Math.max(0, s - 1)] : '';
    });
    const checkMatch = () => {
        if (!pw2.value) { matchHint.style.display = 'none'; return; }
        matchHint.style.display = 'block';
        const ok = pw.value === pw2.value;
        matchHint.style.color = ok ? '#10B981' : '#EF4444';
        matchHint.textContent = ok ? 'Passwords match' : 'Passwords do not match';
    };
    pw.addEventListener('input', checkMatch);
    pw2.addEventListener('input', checkMatch);

    // Dynamic cascade: University -> Faculty -> Department -> Batch
    const facSelect = document.getElementById('faculty_id');
    const deptSelect = document.getElementById('department_id');
    const batchSelect = document.getElementById('batch_id');

    function populateSelect(sel, url, placeholder, emptyLabel, onData) {
        sel.disabled = true;
        sel.innerHTML = `<option value="">Loading...</option>`;
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (typeof onData === 'function') onData(data);
                sel.innerHTML = `<option value="">${placeholder}</option>`;
                if (data.success && Array.isArray(data.data) && data.data.length > 0) {
                    data.data.forEach(item => {
                        const o = document.createElement('option');
                        o.value = item.id;
                        o.textContent = item.name;
                        sel.appendChild(o);
                    });
                    sel.disabled = false;
                } else {
                    sel.innerHTML = `<option value="">${emptyLabel}</option>`;
                }
            })
            .catch(() => {
                sel.innerHTML = `<option value="">Error loading</option>`;
            });
    }

    const termBadge = document.getElementById('batch-term-badge');
    uniSelect.addEventListener('change', () => {
        deptSelect.innerHTML = '<option value="">Select Department</option>'; deptSelect.disabled = true;
        batchSelect.innerHTML = '<option value="">Select Batch / Session</option>'; batchSelect.disabled = true;
        if (termBadge) { termBadge.style.display = 'none'; termBadge.textContent = ''; }
        if (!uniSelect.value) { facSelect.innerHTML = '<option value="">Select Faculty</option>'; facSelect.disabled = true; return; }
        populateSelect(
            facSelect,
            "<?= url('/auth/get_faculties') ?>?university_id=" + encodeURIComponent(uniSelect.value),
            'Select Faculty',
            'No faculties found',
            (res) => {
                if (termBadge && res && res.academic_term) {
                    termBadge.textContent = res.academic_term;
                    termBadge.style.display = 'inline-flex';
                }
            }
        );
    });

    facSelect.addEventListener('change', () => {
        batchSelect.innerHTML = '<option value="">Select Batch / Session</option>'; batchSelect.disabled = true;
        if (!facSelect.value) { deptSelect.innerHTML = '<option value="">Select Department</option>'; deptSelect.disabled = true; return; }
        populateSelect(deptSelect, "<?= url('/auth/get_departments') ?>?faculty_id=" + encodeURIComponent(facSelect.value), 'Select Department', 'No departments found');
    });

    deptSelect.addEventListener('change', () => {
        if (!deptSelect.value) { batchSelect.innerHTML = '<option value="">Select Batch / Session</option>'; batchSelect.disabled = true; return; }
        populateSelect(batchSelect, "<?= url('/auth/get_batches') ?>?department_id=" + encodeURIComponent(deptSelect.value), 'Select Batch / Session', 'No batches found');
    });
});
</script>
