import sys
import os
import re
# Add parent dir to path so we can import e2e_helper
sys.path.append(os.path.dirname(__file__))
from e2e_helper import UEMPSession

def run_test():
    print("=== Running University Admin E2E Tests ===")
    
    # Read university ID from state
    uni_id = 0
    if os.path.exists("tests/e2e/test_state.txt"):
        with open("tests/e2e/test_state.txt", "r") as f:
            for line in f:
                if line.startswith("uni_id="):
                    uni_id = int(line.split("=")[-1].strip())
                    
    if uni_id == 0:
        print("[FAIL] Missing uni_id from state. Run test_superadmin.py first.")
        return False

    session = UEMPSession()

    # 1. Login as Super Admin to create a University Admin
    print("Logging in as Super Admin to create a University Admin...")
    session.login("mohitjahan000@gmail.com", "Password123!")
    
    # 2. Switch Context to the test university
    session.switch_context(uni_id)

    # 3. Create University Admin user via Super Admin users panel
    print("Creating University Admin: admin_e2e@test.com...")
    admin_form = {
        "university_id": uni_id,
        "student_id": "E2E_ADMIN_001",
        "full_name": "E2E University Admin",
        "email": "admin_e2e@test.com",
        "phone": "9998887776",
        "role_id": "3",  # University Admin role
        "status": "verified",
        "password": "Password123!",
        "department_id": "0",
        "batch_id": "0"
    }
    
    res = session.post_form("superadmin/create_user", admin_form, fetch_token_from="superadmin/users")
    loc = res.headers.get("Location", "")
    if "success=user_created" not in loc and "error=user_already_exists" not in loc:
        print("[FAIL] Create University Admin failed. Redirected to:", loc)
        return False
    print("[PASS] University Admin user account created successfully.")

    # 4. Logout Super Admin
    session.get(session.get_url("auth/logout"))

    # 5. Login as the newly created University Admin
    print("Logging in as University Admin...")
    res = session.login("admin_e2e@test.com", "Password123!")
    if "admin/dashboard" not in res.url:
        print("[FAIL] University Admin login failed. Landed on:", res.url)
        return False
    print("[PASS] University Admin logged in successfully.")

    # 6. Load Admin Dashboard
    print("Loading University Admin Dashboard...")
    res = session.get(session.get_url("test-e2e-univ/admin/dashboard"))
    if "TEST_E2E_University" not in res.text:
        print("[FAIL] Dashboard title doesn't display correct university tenant name.")
        return False
    print("[PASS] Dashboard loaded and tenant isolation verified.")

    # 7. Create Announcement
    print("Creating Announcement...")
    ann_form = {
        "title": "E2E Welcome Announcement",
        "content": "Welcome to the UEMP election cycle verified via automated E2E tests.",
        "type": "general"
    }
    res = session.post_form("admin/create_announcement", ann_form, fetch_token_from="test-e2e-univ/admin/announcements")
    loc = res.headers.get("Location", "")
    if "success=announcement_created" not in loc:
        print("[FAIL] Create Announcement failed. Redirected to:", loc)
        return False
    print("[PASS] Announcement posted successfully.")

    # 8. Parse announcement ID from page
    res = session.get(session.get_url("test-e2e-univ/admin/announcements"))
    match = re.search(r'name="announcement_id"\s+value="(\d+)"', res.text)
    if not match:
        match = re.search(r'announcement_id=(\d+)', res.text)
        
    if match:
        ann_id = int(match.group(1))
        print(f"[PASS] Found announcement ID: {ann_id}")
        with open("tests/e2e/test_state.txt", "a") as f:
            f.write(f"announcement_id={ann_id}\n")
    else:
        print("Note: Could not find announcement ID on page (might not display delete button if permissions differ). Continuing...")

    print("=== University Admin E2E Tests Completed Successfully ===\n")
    return True

if __name__ == "__main__":
    success = run_test()
    sys.exit(0 if success else 1)
