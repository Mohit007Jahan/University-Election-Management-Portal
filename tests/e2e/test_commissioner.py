import sys
import os
import re
# Add parent dir to path so we can import e2e_helper
sys.path.append(os.path.dirname(__file__))
from e2e_helper import UEMPSession

def run_test():
    print("=== Running Election Commissioner E2E Tests ===")
    
    # Read university ID and slug from state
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

    # 1. Login as Election Commissioner
    print("Logging in as Election Commissioner...")
    res = session.login("commissioner_e2e@test.com", "Password123!")
    if "commissioner/dashboard" not in res.url:
        print("[FAIL] Commissioner login failed. Landed on:", res.url)
        return False
    print("[PASS] Commissioner logged in successfully.")

    # 2. Load Election Management page to check layout
    print("Loading Election Management page...")
    res = session.get(session.get_url("test-e2e-univ/admin/election_management"))
    if "E2E Mock Election 2026" in res.text:
        print("Note: E2E Mock Election 2026 already exists. Continuing...")

    # 3. Create a new Election
    print("Creating new election: E2E Mock Election 2026...")
    election_form = {
        "title": "E2E Mock Election 2026",
        "description": "Mock Election Description for testing",
        "start_time": "2026-06-25T10:00",
        "end_time": "2026-06-30T18:00",
        "scope": "university",
        "prevent_dummy_votes": "1"
    }
    
    res = session.post_form("admin/create_election", election_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=election_created" not in loc and "error=election_exists" not in loc:
        print("[FAIL] Create Election failed. Status code:", res.status_code)
        print("Redirect Location header:", loc)
        print("Response Headers:", res.headers)
        print("Response Text:", res.text[:2000]) # Print first 2000 chars
        return False
    print("[PASS] Election created or already exists.")

    # 4. Parse the newly created election ID from the election management page
    res = session.get(session.get_url("test-e2e-univ/admin/election_management"))
    # Match the election_id hidden input associated with our election title card
    match = re.search(r'E2E Mock Election 2026.*?name="election_id"\s+value="(\d+)"', res.text, re.DOTALL)

    if not match:
        print("[FAIL] Could not find the election ID of the newly created election 'E2E Mock Election 2026' on the page.")
        return False

    election_id = int(match.group(1))
    print(f"[PASS] Found election ID: {election_id}")

    # 5. Create a Position under this election
    print(f"Creating position 'President' for election ID {election_id}...")
    position_form = {
        "election_id": election_id,
        "position_name": "President",
        "min_votes": "1",
        "max_votes": "1"
    }
    res = session.post_form("admin/add_position", position_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=position_added" not in loc:
        print("[FAIL] Create Position failed. Redirected to:", loc)
        return False
    print("[PASS] Position 'President' created successfully.")

    # 6. Parse position ID from the election management page
    res = session.get(session.get_url("test-e2e-univ/admin/election_management"))
    # Match the position_id hidden input associated with our position 'President'
    match = re.search(r'President.*?name="position_id"\s+value="(\d+)"', res.text, re.DOTALL)
    if not match:
        match = re.search(r'position_id=(\d+)', res.text)
        
    if not match:
        print("[FAIL] Could not find the position ID of the newly created position on the page.")
        return False

    position_id = int(match.group(1))
    print(f"[PASS] Found position ID: {position_id}")

    # Append to state file
    with open("tests/e2e/test_state.txt", "a") as f:
        f.write(f"election_id={election_id}\n")
        f.write(f"position_id={position_id}\n")

    # 7. Check audit logs page
    print("Checking audit logs page...")
    res = session.get(session.get_url("test-e2e-univ/admin/audit_logs"))
    if "System Audit Registry" not in res.text:
        print("[FAIL] Audit logs page failed to load.")
        return False
    print("[PASS] Audit logs page loaded successfully.")

    # 8. Trigger Database Backup
    print("Triggering database backup...")
    res = session.get(session.get_url("admin/download_db_backup"))
    if res.status_code != 200 or "-- UEMP" not in res.text:
        print("[FAIL] Database backup download failed. Status code:", res.status_code)
        return False
    print("[PASS] Database backup generated and downloaded successfully.")

    print("=== Election Commissioner E2E Tests Completed Successfully ===\n")
    return True

if __name__ == "__main__":
    success = run_test()
    sys.exit(0 if success else 1)
