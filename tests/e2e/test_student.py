import sys
import os
import re
# Add parent dir to path so we can import e2e_helper
sys.path.append(os.path.dirname(__file__))
from e2e_helper import UEMPSession

def run_test():
    print("=== Running Student E2E Tests ===")
    
    # Read university ID and election/position IDs from state
    uni_id = 0
    election_id = 0
    position_id = 0
    if os.path.exists("tests/e2e/test_state.txt"):
        with open("tests/e2e/test_state.txt", "r") as f:
            for line in f:
                if line.startswith("uni_id="):
                    uni_id = int(line.split("=")[-1].strip())
                elif line.startswith("election_id="):
                    election_id = int(line.split("=")[-1].strip())
                elif line.startswith("position_id="):
                    position_id = int(line.split("=")[-1].strip())
                    
    if uni_id == 0 or election_id == 0 or position_id == 0:
        print("[FAIL] Missing IDs from state. Run previous E2E scripts first.")
        return False

    session = UEMPSession()

    # 1. Fetch registration page to get dynamic faculty, department and batch IDs
    print("Loading registration page to fetch faculty, department and batch options...")
    res = session.get(session.get_url("test-e2e-univ/auth/register"))
    
    # Parse faculty ID from options
    fac_match = re.search(r'<option[^>]*value="(\d+)"[^>]*>Faculty of Science', res.text)
    if not fac_match:
        print("[FAIL] Could not locate Faculty of Science option in HTML registration page.")
        print("Status code:", res.status_code)
        print("Response Text:", res.text[:2000])
        return False
        
    fac_id = int(fac_match.group(1))
    print(f"[PASS] Found faculty ID: {fac_id}")
    
    # Fetch departments under this faculty via AJAX endpoint
    dept_url = f"test-e2e-univ/auth/get_departments?faculty_id={fac_id}"
    print(f"Fetching departments from {dept_url}...")
    res_dept = session.get(session.get_url(dept_url))
    if res_dept.status_code != 200:
        print(f"[FAIL] Failed to fetch departments. Status: {res_dept.status_code}")
        return False
        
    try:
        dept_data = res_dept.json()
        if not dept_data.get("success") or not dept_data.get("data"):
            print("[FAIL] Invalid departments response:", res_dept.text)
            return False
            
        # Find Computer Science & Engineering department
        dept_id = None
        for dept in dept_data["data"]:
            if "Computer Science" in dept["name"]:
                dept_id = dept["id"]
                break
                
        if not dept_id:
            print("[FAIL] Computer Science department not found in list:", dept_data)
            return False
    except Exception as e:
        print(f"[FAIL] Error parsing departments JSON: {e}")
        print("Response:", res_dept.text)
        return False
        
    print(f"[PASS] Found department ID: {dept_id}")
    
    # Fetch batches under this department via AJAX endpoint
    batch_url = f"test-e2e-univ/auth/get_batches?department_id={dept_id}"
    print(f"Fetching batches from {batch_url}...")
    res_batch = session.get(session.get_url(batch_url))
    if res_batch.status_code != 200:
        print(f"[FAIL] Failed to fetch batches. Status: {res_batch.status_code}")
        return False
        
    try:
        batch_data = res_batch.json()
        if not batch_data.get("success") or not batch_data.get("data"):
            print("[FAIL] Invalid batches response:", res_batch.text)
            return False
            
        # Find Batch 2022
        batch_id = None
        for batch in batch_data["data"]:
            if "Batch 2022" in batch["name"]:
                batch_id = batch["id"]
                break
                
        if not batch_id:
            print("[FAIL] Batch 2022 not found in list:", batch_data)
            return False
    except Exception as e:
        print(f"[FAIL] Error parsing batches JSON: {e}")
        print("Response:", res_batch.text)
        return False
        
    print(f"[PASS] Found batch ID: {batch_id}")

    # 2. Register a new student
    print("Registering new student: student_e2e@test.com...")
    csrf_token = session.fetch_csrf_token("test-e2e-univ/auth/register")
    
    register_data = {
        "csrf_token": csrf_token,
        "student_id": "E2E_STUDENT_001",
        "full_name": "E2E Student",
        "email": "student_e2e@test.com",
        "phone": "01712345678",
        "faculty_id": str(fac_id),
        "department_id": str(dept_id),
        "batch_id": str(batch_id),
        "password": "Password123!",
        "password_confirm": "Password123!"
    }
    
    # Create fake photo file content
    photo_file = ("photo.png", b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15c4\x00\x00\x00\nIDATx\x9cc`\x00\x00\x00\x02\x00\x01H\xaf\xa4q\x00\x00\x00\x00IEND\xaeB`\x82", "image/png")
    files = {"photo": photo_file}
    
    res = session.post(session.get_url("auth/register_submit"), data=register_data, files=files, allow_redirects=False)
    loc = res.headers.get("Location", "")
    if "success=registered" not in loc and "error=student_id_exists" not in loc:
        print("[FAIL] Student registration failed. Redirected to:", loc)
        return False
    print("[PASS] Student registered successfully.")

    # 3. Login as University Admin to approve the registered student
    print("Logging in as University Admin to verify student...")
    session.login("admin_e2e@test.com", "Password123!")
    
    # Load user management to parse user ID
    res = session.get(session.get_url("test-e2e-univ/admin/user_management"))
    # Match user_id hidden input near student_e2e@test.com
    # We find the index of student_e2e@test.com and search user_id inside that row context
    block_match = re.search(r'student_e2e@test\.com.*?name="user_id"\s+value="(\d+)"', res.text, re.DOTALL)
    if not block_match:
        print("[FAIL] Could not locate the newly registered student user ID on the Admin User Management panel.")
        return False
        
    student_user_id = int(block_match.group(1))
    print(f"[PASS] Parsed student user ID: {student_user_id}")
    
    # Verify student
    verify_form = {
        "user_id": student_user_id
    }
    res = session.post_form("admin/verify_user", verify_form, fetch_token_from="test-e2e-univ/admin/user_management")
    loc = res.headers.get("Location", "")
    if "success=user_verified" not in loc:
        print("[FAIL] Verification of student failed. Redirected to:", loc)
        return False
    print("[PASS] Student account verified and activated.")
    
    # Logout Admin
    session.get(session.get_url("auth/logout"))

    # 4. Login as Commissioner to transition election to 'candidate_application'
    print("Logging in as Commissioner to transition election status...")
    session.login("commissioner_e2e@test.com", "Password123!")
    
    transition_form = {
        "election_id": election_id,
        "new_status": "candidate_application"
    }
    res = session.post_form("admin/transition_election", transition_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=status_updated" not in loc:
        print("[FAIL] Transitioning election to candidate_application failed. Redirected to:", loc)
        return False
    print("[PASS] Election transitioned to 'candidate_application'.")
    
    # Logout Commissioner
    session.get(session.get_url("auth/logout"))

    # 5. Login as Student to Apply for Candidacy
    print("Logging in as Student to apply for candidacy...")
    session.login("student_e2e@test.com", "Password123!")
    
    candidacy_form = {
        "election_id": election_id,
        "position_id": position_id,
        "manifesto": "I promise to build an amazing platform for all students."
    }
    res = session.post_form("candidate/apply", candidacy_form, fetch_token_from="test-e2e-univ/user/apply_candidate")
    loc = res.headers.get("Location", "")
    if "success=application_submitted" not in loc:
        print("[FAIL] Candidacy application submission failed. Redirected to:", loc)
        return False
    print("[PASS] Candidacy application submitted successfully.")
    
    # Logout Student
    session.get(session.get_url("auth/logout"))

    # 6. Login as Commissioner to approve candidate application
    print("Logging in as Commissioner to approve candidate application...")
    session.login("commissioner_e2e@test.com", "Password123!")
    
    # Parse candidate application ID
    res = session.get(session.get_url("test-e2e-univ/admin/election_management"))
    app_match = re.search(r'name="application_id"\s+value="(\d+)"', res.text)
    if not app_match:
        print("[FAIL] Could not locate candidate application ID in Commissioner panel.")
        return False
        
    application_id = int(app_match.group(1))
    print(f"[PASS] Found candidate application ID: {application_id}")
    
    # Approve candidate
    approve_form = {
        "application_id": application_id
    }
    res = session.post_form("admin/approve_candidate", approve_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=candidate_approved" not in loc:
        print("[FAIL] Candidate application approval failed. Redirected to:", loc)
        return False
    print("[PASS] Candidacy application approved.")
    
    # Logout Commissioner
    session.get(session.get_url("auth/logout"))

    # 7. Login as Student to edit Campaign Page
    print("Logging in as Student to edit campaign details...")
    session.login("student_e2e@test.com", "Password123!")
    
    campaign_form = {
        "biography": "Student representative bio.",
        "experience": "Liaison Officer since 2024.",
        "manifesto": "Action-oriented manifesto.",
        "achievements": "Spearheaded tech fest 2025.",
        "vision": "Empowered students, unified voice.",
        "mission": "To represent student interests fairly."
    }
    
    res = session.post_form("user/campaign_update", campaign_form, fetch_token_from="test-e2e-univ/user/campaign_edit")
    loc = res.headers.get("Location", "")
    if "success=campaign_updated" not in loc:
        print("[FAIL] Updating campaign page failed. Redirected to:", loc)
        return False
    print("[PASS] Campaign page edited successfully.")
    
    # Logout Student
    session.get(session.get_url("auth/logout"))

    # 8. Login as Commissioner to transition election to 'voting_period'
    print("Logging in as Commissioner to open voting...")
    session.login("commissioner_e2e@test.com", "Password123!")
    
    transition_form = {
        "election_id": election_id,
        "new_status": "voting_period"
    }
    res = session.post_form("admin/transition_election", transition_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=status_updated" not in loc:
        print("[FAIL] Opening voting failed. Redirected to:", loc)
        return False
    print("[PASS] Election transitioned to 'voting_period'.")
    
    # Logout Commissioner
    session.get(session.get_url("auth/logout"))

    # 9. Login as Student to cast ballot in the voting booth
    print("Logging in as Student to cast ballot...")
    session.login("student_e2e@test.com", "Password123!")
    
    # Load voting booth to find the candidate option ID (our candidate ID)
    res = session.get(session.get_url("test-e2e-univ/user/voting_booth"))
    
    # Find candidate ID from input radio structure
    cand_match = re.search(r'name="votes\[\d+\]"\s+value="(\d+)"[^>]*>.*?E2E Student', res.text, re.DOTALL)
    if not cand_match:
        # Check alternate regex matches
        cand_match = re.search(r'value="(\d+)"[^>]*>E2E Student', res.text)
        if not cand_match:
            # Match value inside votes array radio buttons
            cand_match = re.search(r'name="votes\[' + str(position_id) + r'\]"\s+value="(\d+)"', res.text)
            
    if not cand_match:
        print("[FAIL] Could not locate candidate ID for 'E2E Student' in voting booth HTML.")
        return False
        
    candidate_id = int(cand_match.group(1))
    print(f"[PASS] Parsed candidate ID: {candidate_id}")
    
    # Cast vote
    vote_form = {
        "election_id": election_id,
        f"votes[{position_id}]": candidate_id
    }
    res = session.post_form("vote/cast", vote_form, fetch_token_from="test-e2e-univ/user/voting_booth")
    loc = res.headers.get("Location", "")
    if "success=vote_recorded" not in loc:
        print("[FAIL] Casting vote failed. Redirected to:", loc)
        return False
    print("[PASS] Vote cast successfully.")

    # 10. Attempt to vote again (verifies double vote prevention)
    print("Attempting to double vote (should block/fail)...")
    res = session.post_form("vote/cast", vote_form, fetch_token_from="test-e2e-univ/user/voting_booth")
    loc = res.headers.get("Location", "")
    if "error=vote_cast_failed" in loc or "error=not_eligible" in loc or "error=election_inactive" in loc or loc == "":
        print("[PASS] Double-voting blocked correctly.")
    else:
        print("[FAIL] Double-voting was NOT blocked. Redirected to:", loc)
        return False

    # Logout Student
    session.get(session.get_url("auth/logout"))

    # 11. Login as Commissioner to close voting and publish results
    print("Logging in as Commissioner to publish results...")
    session.login("commissioner_e2e@test.com", "Password123!")
    
    transition_form = {
        "election_id": election_id,
        "new_status": "result_publication"
    }
    res = session.post_form("admin/transition_election", transition_form, fetch_token_from="test-e2e-univ/admin/election_management")
    loc = res.headers.get("Location", "")
    if "success=status_updated" not in loc:
        print("[FAIL] Publishing results failed. Redirected to:", loc)
        return False
    print("[PASS] Election transitioned to 'result_publication'.")
    
    # Logout Commissioner
    session.get(session.get_url("auth/logout"))

    # 12. Login as Student and verify results are visible
    print("Logging in as Student to check results page...")
    session.login("student_e2e@test.com", "Password123!")
    res = session.get(session.get_url("test-e2e-univ/user/profile"))
    if "E2E Mock Election 2026" not in res.text:
        # Load dashboard / election management just to verify result is shown
        res = session.get(session.get_url("test-e2e-univ/user/voting_booth"))
        if "Results" not in res.text and "E2E Mock Election 2026" not in res.text:
            print("[FAIL] Could not verify results publication on student interface.")
            return False
            
    print("[PASS] Election results verified on student interface.")
    print("=== Student E2E Tests Completed Successfully ===\n")
    return True

if __name__ == "__main__":
    success = run_test()
    sys.exit(0 if success else 1)
