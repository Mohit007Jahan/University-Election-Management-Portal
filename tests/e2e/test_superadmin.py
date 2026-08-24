import sys
import os
import re
# Add parent dir to path so we can import e2e_helper
sys.path.append(os.path.dirname(__file__))
from e2e_helper import UEMPSession

def run_test():
    print("=== Running Super Admin E2E Tests ===")
    session = UEMPSession()

    # 1. Login as Super Admin
    print("Logging in as Super Admin...")
    res = session.login("mohitjahan000@gmail.com", "Password123!")
    if "superadmin" not in res.url:
        print("[FAIL] Super Admin login failed. Landed on:", res.url)
        return False
    print("[PASS] Super Admin logged in successfully.")

    # 2. Load Universities list
    print("Loading Universities list page...")
    res = session.get(session.get_url("superadmin/universities"))
    if "TEST_E2E_University" in res.text:
        print("Note: TEST_E2E_University already exists. Continuing...")
    
    # 3. Create a new University
    print("Creating new university: TEST_E2E_University...")
    form_data = {
        "name": "TEST_E2E_University",
        "slug": "test-e2e-univ",
        "domain": "e2e.test.com"
    }
    # Submit form
    res = session.post_form("superadmin/create_university", form_data, fetch_token_from="superadmin/universities")
    loc = res.headers.get("Location", "")
    if "success=university_created" not in loc and "error=slug_exists" not in loc:
        print("[FAIL] Create University failed. Redirected to:", loc)
        return False
    print("[PASS] University created or already exists.")

    # 4. Fetch the new university ID by loading the page and finding it
    res = session.get(session.get_url("superadmin/universities"))
    # Match ID preceding the university name in table
    match = re.search(r'<td><code>(\d+)</code></td>\s*<td[^>]*>\s*TEST_E2E_University\s*</td>', res.text)
    if not match:
        # Fallback: Match switch_context link inside the same row following TEST_E2E_University
        match = re.search(r'TEST_E2E_University.*?switch_context\?university_id=(\d+)', res.text, re.DOTALL)
            
    if not match:
        print("[FAIL] Could not find the university ID of the newly created university 'TEST_E2E_University' on the page.")
        return False

    uni_id = int(match.group(1))
    print(f"[PASS] Found university ID for 'TEST_E2E_University': {uni_id}")

    # Save uni ID globally for subsequent tests
    with open("tests/e2e/test_state.txt", "w") as f:
        f.write(f"uni_id={uni_id}\n")
        f.write(f"uni_slug=test-e2e-univ\n")

    # 5. Switch Context to the new university
    print(f"Switching context to university ID {uni_id}...")
    res = session.switch_context(uni_id)
    if "dashboard" not in res.url:
        print("[FAIL] Switching context failed. Landed on:", res.url)
        return False
    print(f"[PASS] Context successfully switched to university ID {uni_id}.")

    # 6. Create Election Commissioner under this university context
    print("Creating Election Commissioner: E2E Mock Commissioner...")
    comm_form = {
        "university_id": uni_id,
        "student_id": "E2E_COMM_001",
        "full_name": "E2E Mock Commissioner",
        "email": "commissioner_e2e@test.com",
        "password": "Password123!",
        "commissioner_scope": "university"
    }
    
    # We load the commissioners management page to fetch a valid CSRF token
    res = session.post_form("superadmin/create_commissioner", comm_form, fetch_token_from="superadmin/commissioners")
    loc = res.headers.get("Location", "")
    if "success=commissioner_created" not in loc and "error=user_exists" not in loc:
        print("[FAIL] Create Commissioner failed. Redirected to:", loc)
        return False
    print("[PASS] Election Commissioner created successfully.")
    
    print("=== Super Admin E2E Tests Completed Successfully ===\n")
    return True

if __name__ == "__main__":
    success = run_test()
    sys.exit(0 if success else 1)
