<?php
/**
 * University Election Management Platform (UEMP)
 * User Registration Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Register';
$extra_css = ['auth'];

// Fetch all active universities
try {
    $db = Database::getInstance();
    $universities_stmt = $db->query("SELECT id, name FROM universities WHERE status = 'active' ORDER BY name ASC");
    $universities_list = $universities_stmt->fetchAll();
} catch (Exception $e) {
    $universities_list = [];
}

// Fetch faculties dynamically for the active university context
$uni_id = $_SESSION['university_id'] ?? 0;
try {
    $db = Database::getInstance();
    $faculties_list = [];
    if ($uni_id > 0) {
        $faculties = $db->prepare("SELECT id, name FROM faculties WHERE university_id = :uni_id ORDER BY name ASC");
        $faculties->execute(['uni_id' => $uni_id]);
        $faculties_list = $faculties->fetchAll();
    }
} catch (Exception $e) {
    $faculties_list = [];
}

// Process error or success query alerts
$error_msg = '';
$success_msg = '';

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'csrf_validation_failed':
            $error_msg = 'CSRF security token verification failed.';
            break;
        case 'missing_fields':
            $error_msg = 'Please fill in all required fields.';
            break;
        case 'password_mismatch':
            $error_msg = 'Passwords do not match.';
            break;
        case 'weak_password':
            $error_msg = 'Password is too weak. It must be at least 8 characters and contain uppercase, lowercase, numbers, and special characters.';
            break;
        case 'invalid_file_type':
            $error_msg = 'Invalid file type. Only JPEG and PNG images are allowed.';
            break;
        case 'file_too_large':
            $error_msg = 'Profile photo file size is too large (max 2MB).';
            break;
        case 'file_upload_failed':
            $error_msg = 'Failed to upload profile photo to server.';
            break;
        case 'photo_required':
            $error_msg = 'Profile photo is required for student registration verification.';
            break;
        case 'student_id_exists':
            $error_msg = 'This Student ID is already registered.';
            break;
        case 'email_exists':
            $error_msg = 'This Email Address is already registered.';
            break;
        case 'registration_failed':
            $error_msg = 'Registration failed. Student ID or email may already be registered.';
            break;
        default:
            $error_msg = 'An error occurred during registration. Please try again.';
    }
}
?>

<div class="auth-wrapper">
    <div class="auth-card" style="max-width: 550px;">
        <div class="auth-header">
            <h1 class="auth-title">Register Account</h1>
            <p class="auth-subtitle">Create your student credential to participate in elections</p>
        </div>

        <!-- System Alerts -->
        <?php if (!empty($error_msg)): ?>
            <div class="auth-status status-error" style="margin-bottom: 20px; padding: 10px 14px; border-radius: 8px; font-size: 13px; display: flex; align-items: center; gap: 8px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <span><?php echo esc($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <!-- Client-side validation alert box -->
        <div id="client-error-container" class="auth-status status-error" style="margin-bottom: 20px; padding: 10px 14px; border-radius: 8px; font-size: 13px; display: none; align-items: center; gap: 8px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <span id="client-error-msg"></span>
        </div>

        <form action="<?= url('/auth/register_submit') ?>" method="POST" enctype="multipart/form-data" id="register-form">
            <!-- CSRF Token Input -->
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label for="student_id" class="form-label">Student ID</label>
                    <input type="text" name="student_id" id="student_id" class="form-input" placeholder="e.g. CSE-2201" required>
                </div>

                <div class="form-group">
                    <label for="full_name" class="form-label">Full Name</label>
                    <input type="text" name="full_name" id="full_name" class="form-input" placeholder="e.g. Mohit Jahan" required>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" name="email" id="email" class="form-input" placeholder="student@univ.edu" required>
                </div>

                <div class="form-group">
                    <label for="phone" class="form-label">Phone Number</label>
                    <input type="tel" name="phone" id="phone" class="form-input" placeholder="+8801700000000" required>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label for="university_id" class="form-label">University</label>
                    <select name="university_id" id="university_id" class="form-input" required style="background-color: var(--bg-surface-opaque);">
                        <option value="">Select University</option>
                        <?php foreach ($universities_list as $uni): ?>
                            <option value="<?php echo $uni['id']; ?>" <?php echo ($uni_id === (int)$uni['id']) ? 'selected' : ''; ?>>
                                <?php echo esc($uni['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="faculty_id" class="form-label">Faculty</label>
                    <select name="faculty_id" id="faculty_id" class="form-input" required style="background-color: var(--bg-surface-opaque);" <?php echo ($uni_id > 0) ? '' : 'disabled'; ?>>
                        <option value="">Select Faculty</option>
                        <?php foreach ($faculties_list as $fac): ?>
                            <option value="<?php echo $fac['id']; ?>"><?php echo esc($fac['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="department_id" class="form-label">Department</label>
                    <select name="department_id" id="department_id" class="form-input" required style="background-color: var(--bg-surface-opaque);" disabled>
                        <option value="">Select Department</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="batch_id" class="form-label">Batch</label>
                    <select name="batch_id" id="batch_id" class="form-input" required style="background-color: var(--bg-surface-opaque);" disabled>
                        <option value="">Select Batch</option>
                    </select>
                </div>
            </div>

            <!-- Profile Photo Upload -->
            <div class="photo-upload-container">
                <span class="photo-upload-label">Profile Photo (JPEG/PNG, max 2MB)</span>
                <label for="photo" class="photo-preview-box">
                    <div id="photo-preview-content" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--text-muted); flex-shrink: 0;">
                            <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                            <circle cx="12" cy="13" r="4"></circle>
                        </svg>
                    </div>
                </label>
                <input type="file" name="photo" id="photo" accept="image/jpeg,image/png" required style="display: none;">
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="password-input-container">
                        <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required>
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password_confirm" class="form-label">Confirm Password</label>
                    <div class="password-input-container">
                        <input type="password" name="password_confirm" id="password_confirm" class="form-input" placeholder="••••••••" required>
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top: 12px;">Create Account</button>
        </form>

        <div class="auth-footer-links" style="justify-content: center; gap: 6px;">
            <span style="color: var(--text-muted);">Already registered? <a href="<?= url('/auth/login') ?>" class="auth-link">Sign In</a></span>
        </div>
    </div>
</div>

<script>
// 1. Profile image upload preview logic (keeps input intact in DOM)
document.getElementById('photo').addEventListener('change', function(event) {
    const file = event.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const previewContent = document.getElementById('photo-preview-content');
            previewContent.innerHTML = `<img src="${e.target.result}" alt="Preview" style="width: 100%; height: 100%; object-fit: cover;">`;
        }
        reader.readAsDataURL(file);
    }
});

// 2. Dynamic AJAX University -> Faculty -> Department -> Batch selection cascade
document.getElementById('university_id').addEventListener('change', function() {
    const uniId = this.value;
    const facSelect = document.getElementById('faculty_id');
    const deptSelect = document.getElementById('department_id');
    const batchSelect = document.getElementById('batch_id');
    
    // Reset child dropdowns
    facSelect.innerHTML = '<option value="">Select Faculty</option>';
    facSelect.disabled = true;
    deptSelect.innerHTML = '<option value="">Select Department</option>';
    deptSelect.disabled = true;
    batchSelect.innerHTML = '<option value="">Select Batch</option>';
    batchSelect.disabled = true;
    
    if (!uniId) return;
    
    facSelect.innerHTML = '<option value="">Loading faculties...</option>';
    
    fetch("<?= url('/auth/get_faculties') ?>?university_id=" + uniId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                facSelect.innerHTML = '<option value="">Select Faculty</option>';
                if (data.data.length === 0) {
                    facSelect.innerHTML = '<option value="">No faculties found</option>';
                } else {
                    data.data.forEach(fac => {
                        const option = document.createElement('option');
                        option.value = fac.id;
                        option.textContent = fac.name;
                        facSelect.appendChild(option);
                    });
                    facSelect.disabled = false;
                }
            } else {
                facSelect.innerHTML = '<option value="">Failed to load faculties</option>';
            }
        })
        .catch(err => {
            console.error('Error loading faculties:', err);
            facSelect.innerHTML = '<option value="">Error loading faculties</option>';
        });
});

document.getElementById('faculty_id').addEventListener('change', function() {
    const facId = this.value;
    const deptSelect = document.getElementById('department_id');
    const batchSelect = document.getElementById('batch_id');
    
    // Reset child dropdowns
    deptSelect.innerHTML = '<option value="">Select Department</option>';
    deptSelect.disabled = true;
    batchSelect.innerHTML = '<option value="">Select Batch</option>';
    batchSelect.disabled = true;
    
    if (!facId) return;
    
    deptSelect.innerHTML = '<option value="">Loading departments...</option>';
    
    fetch("<?= url('/auth/get_departments') ?>?faculty_id=" + facId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                deptSelect.innerHTML = '<option value="">Select Department</option>';
                if (data.data.length === 0) {
                    deptSelect.innerHTML = '<option value="">No departments found</option>';
                } else {
                    data.data.forEach(dept => {
                        const option = document.createElement('option');
                        option.value = dept.id;
                        option.textContent = dept.name;
                        deptSelect.appendChild(option);
                    });
                    deptSelect.disabled = false;
                }
            } else {
                deptSelect.innerHTML = '<option value="">Failed to load departments</option>';
            }
        })
        .catch(err => {
            console.error('Error loading departments:', err);
            deptSelect.innerHTML = '<option value="">Error loading departments</option>';
        });
});

document.getElementById('department_id').addEventListener('change', function() {
    const deptId = this.value;
    const batchSelect = document.getElementById('batch_id');
    
    // Reset batch dropdown
    batchSelect.innerHTML = '<option value="">Select Batch</option>';
    batchSelect.disabled = true;
    
    if (!deptId) return;
    
    batchSelect.innerHTML = '<option value="">Loading batches...</option>';
    
    fetch("<?= url('/auth/get_batches') ?>?department_id=" + deptId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                batchSelect.innerHTML = '<option value="">Select Batch</option>';
                if (data.data.length === 0) {
                    batchSelect.innerHTML = '<option value="">No batches found</option>';
                } else {
                    data.data.forEach(batch => {
                        const option = document.createElement('option');
                        option.value = batch.id;
                        option.textContent = batch.name;
                        batchSelect.appendChild(option);
                    });
                    batchSelect.disabled = false;
                }
            } else {
                batchSelect.innerHTML = '<option value="">Failed to load batches</option>';
            }
        })
        .catch(err => {
            console.error('Error loading batches:', err);
            batchSelect.innerHTML = '<option value="">Error loading batches</option>';
        });
});

// Trigger change on page load if university is preselected (e.g. via slug) and faculty is empty
const initialUniId = document.getElementById('university_id').value;
if (initialUniId && document.getElementById('faculty_id').options.length <= 1) {
    document.getElementById('university_id').dispatchEvent(new Event('change'));
}

// 3. Client-side Form Validation
document.getElementById('register-form').addEventListener('submit', function(event) {
    const password = document.getElementById('password').value;
    const passwordConfirm = document.getElementById('password_confirm').value;
    const errorContainer = document.getElementById('client-error-container');
    const errorMessage = document.getElementById('client-error-msg');
    
    // Hide previous errors
    errorContainer.style.display = 'none';
    errorMessage.textContent = '';
    
    // 1. Password confirmation check
    if (password !== passwordConfirm) {
        errorMessage.textContent = 'Passwords do not match.';
        errorContainer.style.display = 'flex';
        event.preventDefault();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }
    
    // 2. Password strength validation
    const hasUppercase = /[A-Z]/.test(password);
    const hasLowercase = /[a-z]/.test(password);
    const hasNumber = /[0-9]/.test(password);
    const hasSpecial = /[^A-Za-z0-9]/.test(password);
    
    if (password.length < 8 || !hasUppercase || !hasLowercase || !hasNumber || !hasSpecial) {
        errorMessage.textContent = 'Password is too weak. It must be at least 8 characters and contain uppercase, lowercase, numbers, and special characters.';
        errorContainer.style.display = 'flex';
        event.preventDefault();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }
});
</script>
