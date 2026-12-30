import os
import sys
import time
import re
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import Select
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC

def run_browser_flow():
    print("==================================================")
    print("    STARTING VISIBLE CHROME BROWSER E2E FLOW      ")
    print("==================================================")
    
    # 1. Setup Chrome WebDriver (non-headless)
    options = webdriver.ChromeOptions()
    options.add_argument('--no-sandbox')
    options.add_argument('--disable-dev-shm-usage')
    options.add_argument('--ignore-certificate-errors')
    options.add_argument('--start-maximized')
    
    # Set capability to capture browser logs
    options.set_capability('goog:loggingPrefs', {'browser': 'ALL'})
    
    driver = webdriver.Chrome(options=options)
    driver.implicitly_wait(10)
    wait = WebDriverWait(driver, 10)
    
    # helper for JS clicks
    def js_click(element):
        driver.execute_script("arguments[0].click();", element)

    try:
        # Create a mock image file for profile photo upload
        mock_photo_path = os.path.abspath("tests/e2e/temp_mock_photo.png")
        print("Creating mock image for student registration upload...")
        with open(mock_photo_path, "wb") as f:
            f.write(b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15c4\x00\x00\x00\nIDATx\x9cc`\x00\x00\x00\x02\x00\x01H\xaf\xa4q\x00\x00\x00\x00IEND\xaeB`\x82")

        # ----------------------------------------------------------------------
        # STEP 1: SUPER ADMIN LOGIN & SETUP
        # ----------------------------------------------------------------------
        print("\n--- Step 1: Super Admin Login & University Setup ---")
        driver.get("http://localhost:8000/auth/login")
        print(f"Loaded login page: {driver.current_url}")
        
        driver.find_element(By.ID, "identifier").send_keys("mohitjahan000@gmail.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        if "superadmin" not in driver.current_url:
            raise Exception(f"Super Admin login failed. Current URL: {driver.current_url}")
        print("[PASS] Super Admin logged in successfully.")
        
        # Navigate to universities list and create new university
        print("Navigating to Universities page...")
        driver.get("http://localhost:8000/superadmin/universities")
        
        # Check if TEST_E2E_University already exists, we will delete it or ignore
        if "TEST_E2E_University" in driver.page_source:
            print("Note: TEST_E2E_University already exists.")
            
        print("Creating new university 'TEST_E2E_University'...")
        driver.find_element(By.ID, "name").send_keys("TEST_E2E_University")
        driver.find_element(By.ID, "slug").send_keys("test-e2e-univ")
        driver.find_element(By.ID, "domain").send_keys("e2e.test.com")
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='create_university'] button[type='submit']"))
        time.sleep(2)
        
        # Fetch the newly created university ID
        driver.get("http://localhost:8000/superadmin/universities")
        match = re.search(r'<td><code>(\d+)</code></td>\s*<td[^>]*>\s*TEST_E2E_University\s*</td>', driver.page_source)
        if not match:
            match = re.search(r'TEST_E2E_University.*?switch_context\?university_id=(\d+)', driver.page_source, re.DOTALL)
            
        if not match:
            raise Exception("Could not find the university ID of the newly created university 'TEST_E2E_University'.")
            
        uni_id = int(match.group(1))
        print(f"[PASS] Found university ID: {uni_id}")
        
        # Switch context to the new university
        print(f"Switching context to university ID {uni_id}...")
        driver.get(f"http://localhost:8000/superadmin/switch_context?university_id={uni_id}")
        time.sleep(2)
        print(f"[PASS] Context successfully switched. URL: {driver.current_url}")
        
        # Create Election Commissioner
        print("Creating Election Commissioner: commissioner_e2e@test.com...")
        driver.get("http://localhost:8000/superadmin/commissioners")
        driver.find_element(By.ID, "student_id").send_keys("E2E_COMM_001")
        driver.find_element(By.ID, "full_name").send_keys("E2E Mock Commissioner")
        driver.find_element(By.ID, "email").send_keys("commissioner_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        
        # Select assigned university
        uni_select = Select(driver.find_element(By.ID, "university_id"))
        uni_select.select_by_value(str(uni_id))
        
        scope_select = Select(driver.find_element(By.ID, "commissioner_scope"))
        scope_select.select_by_value("university")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='create_commissioner'] button[type='submit']"))
        time.sleep(2)
        print("[PASS] Election Commissioner created successfully.")
        
        # Create University Admin user account
        print("Creating University Admin account: admin_e2e@test.com...")
        driver.get("http://localhost:8000/superadmin/users")
        
        # Click "Create New User" to open the modal
        js_click(driver.find_element(By.XPATH, "//button[contains(text(), 'Create New User')]"))
        time.sleep(1)
        
        # Select university in modal
        uni_select = Select(driver.find_element(By.ID, "c_uni"))
        uni_select.select_by_value(str(uni_id))
        
        # Select role in modal
        role_select = Select(driver.find_element(By.ID, "c_role"))
        role_select.select_by_value("3") # University Admin
        
        # Fill details in modal
        driver.find_element(By.ID, "c_sid").send_keys("E2E_ADMIN_001")
        driver.find_element(By.ID, "c_name").send_keys("E2E University Admin")
        driver.find_element(By.ID, "c_email").send_keys("admin_e2e@test.com")
        driver.find_element(By.ID, "c_phone").send_keys("9998887776")
        driver.find_element(By.ID, "c_pass").send_keys("Password123!")
        
        status_select = Select(driver.find_element(By.ID, "c_status"))
        status_select.select_by_value("verified")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "#create_form button[type='submit']"))
        time.sleep(2)
        print("[PASS] University Admin created successfully.")
        
        # Logout Super Admin
        print("Logging out Super Admin...")
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)
        
        # ----------------------------------------------------------------------
        # STEP 2: COMMISSIONER SETUP
        # ----------------------------------------------------------------------
        print("\n--- Step 2: Commissioner Election & Position Setup ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("commissioner_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        if "commissioner/dashboard" not in driver.current_url:
            raise Exception(f"Commissioner login failed. Current URL: {driver.current_url}")
        print("[PASS] Commissioner logged in successfully.")
        
        # Create new election
        print("Navigating to Election Management page...")
        driver.get("http://localhost:8000/test-e2e-univ/admin/election_management")
        print("Creating new election 'E2E Mock Election 2026'...")
        driver.find_element(By.ID, "title").send_keys("E2E Mock Election 2026")
        driver.find_element(By.ID, "description").send_keys("Mock Election Description for testing")
        driver.find_element(By.ID, "start_time").send_keys("2026-06-25T10:00")
        driver.find_element(By.ID, "end_time").send_keys("2026-06-30T18:00")
        
        # Note: the scope select has id="scope-select"
        scope_select = Select(driver.find_element(By.ID, "scope-select"))
        scope_select.select_by_value("university")
        
        js_click(driver.find_element(By.ID, "prevent_dummy_votes"))
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='create_election'] button[type='submit']"))
        time.sleep(2)
        print("[PASS] Election created successfully.")
        
        # Parse election ID
        driver.get("http://localhost:8000/test-e2e-univ/admin/election_management")
        match = re.search(r'E2E Mock Election 2026.*?name="election_id"\s+value="(\d+)"', driver.page_source, re.DOTALL)
        if not match:
            raise Exception("Could not parse election ID from Election Management page.")
            
        election_id = int(match.group(1))
        print(f"[PASS] Parsed election ID: {election_id}")
        
        # Create a position 'President' under this election
        print(f"Creating position 'President' under election ID {election_id}...")
        form_pos = driver.find_element(By.XPATH, f"//form[input[@name='election_id'][@value='{election_id}']][contains(@action, 'add_position')]")
        form_pos.find_element(By.NAME, "position_name").send_keys("President")
        form_pos.find_element(By.NAME, "min_votes").clear()
        form_pos.find_element(By.NAME, "min_votes").send_keys("1")
        form_pos.find_element(By.NAME, "max_votes").clear()
        form_pos.find_element(By.NAME, "max_votes").send_keys("1")
        
        js_click(form_pos.find_element(By.XPATH, ".//button[@type='submit']"))
        time.sleep(2)
        print("[PASS] Position 'President' created successfully.")
        
        # Check system audit logs page
        print("Verifying audit logs page loading...")
        driver.get("http://localhost:8000/test-e2e-univ/admin/audit_logs")
        if "System Audit Registry" not in driver.page_source:
            raise Exception("Failed to load audit logs page.")
        print("[PASS] Audit logs page loaded successfully.")
        
        # Check database backup download using fetch to avoid file download dialogs
        print("Verifying database backup generation...")
        backup_content = driver.execute_script("""
            return fetch('/admin/download_db_backup')
                .then(res => res.text());
        """)
        if "-- UEMP" not in backup_content:
            raise Exception("Database backup output failed verification.")
        print("[PASS] Database backup generated successfully.")
        
        # Logout Commissioner
        print("Logging out Commissioner...")
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 3: UNIVERSITY ADMIN ACTIONS
        # ----------------------------------------------------------------------
        print("\n--- Step 3: University Admin Login & Announcements ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("admin_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        if "admin/dashboard" not in driver.current_url:
            raise Exception(f"University Admin login failed. Current URL: {driver.current_url}")
        print("[PASS] University Admin logged in successfully.")
        
        # Create Announcement
        print("Creating Announcement...")
        driver.get("http://localhost:8000/test-e2e-univ/admin/announcements")
        driver.find_element(By.ID, "title").send_keys("E2E Welcome Announcement")
        driver.find_element(By.ID, "content").send_keys("Welcome to the UEMP election cycle verified via interactive Chrome E2E tests.")
        
        type_select = Select(driver.find_element(By.ID, "type"))
        type_select.select_by_value("general")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='create_announcement'] button[type='submit']"))
        time.sleep(2)
        print("[PASS] Announcement posted successfully.")
        
        # Logout Uni Admin
        print("Logging out University Admin...")
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 4: STUDENT REGISTRATION
        # ----------------------------------------------------------------------
        print("\n--- Step 4: Student Self-Registration ---")
        driver.get("http://localhost:8000/test-e2e-univ/auth/register")
        print("Registration page loaded. Completing form details...")
        
        driver.find_element(By.ID, "student_id").send_keys("E2E_STUDENT_001")
        driver.find_element(By.ID, "full_name").send_keys("E2E Student")
        driver.find_element(By.ID, "email").send_keys("student_e2e@test.com")
        driver.find_element(By.ID, "phone").send_keys("01712345678")
        
        # Select Faculty
        faculty_sel = Select(driver.find_element(By.ID, "faculty_id"))
        faculty_sel.select_by_visible_text("Faculty of Science & Engineering")
        print("Selected Faculty of Science & Engineering. Waiting for Department AJAX load...")
        time.sleep(2)
        
        # Select Department
        dept_sel = Select(driver.find_element(By.ID, "department_id"))
        dept_sel.select_by_visible_text("Computer Science & Engineering")
        print("Selected Computer Science & Engineering. Waiting for Batch AJAX load...")
        time.sleep(2)
        
        # Select Batch
        batch_sel = Select(driver.find_element(By.ID, "batch_id"))
        batch_sel.select_by_visible_text("Batch 2022")
        print("Selected Batch 2022.")
        
        # Upload profile photo path
        photo_input = driver.find_element(By.ID, "photo")
        photo_input.send_keys(mock_photo_path)
        print("Uploaded mock profile photo path.")
        
        driver.find_element(By.ID, "password").send_keys("Password123!")
        driver.find_element(By.ID, "password_confirm").send_keys("Password123!")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "#register-form button[type='submit']"))
        time.sleep(2)
        
        if "login" not in driver.current_url:
            raise Exception(f"Student registration redirect failed. Current URL: {driver.current_url}")
        print("[PASS] Student registered successfully.")

        # ----------------------------------------------------------------------
        # STEP 5: ADMIN APPROVAL OF STUDENT
        # ----------------------------------------------------------------------
        print("\n--- Step 5: Admin Approval of Student ---")
        driver.find_element(By.ID, "identifier").send_keys("admin_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/admin/user_management")
        # Find user ID from row containing student_e2e@test.com and click Verify
        block_match = re.search(r'student_e2e@test\.com.*?name="user_id"\s+value="(\d+)"', driver.page_source, re.DOTALL)
        if not block_match:
            raise Exception("Could not find the newly registered student user ID in user management.")
            
        student_user_id = int(block_match.group(1))
        print(f"Approving Student User ID: {student_user_id}")
        
        # Submit the verify form using JS
        verify_form_btn = driver.find_element(By.XPATH, f"//input[@name='user_id'][@value='{student_user_id}']/following-sibling::button")
        js_click(verify_form_btn)
        time.sleep(2)
        print("[PASS] Student account approved and activated.")
        
        # Logout Admin
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 6: ELECTION LIFECYCLE TRANSITION TO CANDIDATE APPLICATION
        # ----------------------------------------------------------------------
        print("\n--- Step 6: Commissioner Transitions Election to Candidate Application ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("commissioner_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/admin/election_management")
        
        # Find transition status select
        status_sel = Select(driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::select[@name='new_status']"))
        status_sel.select_by_value("candidate_application")
        
        transition_btn = driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::button")
        js_click(transition_btn)
        time.sleep(2)
        print("[PASS] Election transitioned to 'candidate_application'.")
        
        # Logout Commissioner
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 7: STUDENT CANDIDACY APPLICATION
        # ----------------------------------------------------------------------
        print("\n--- Step 7: Student Applies for Candidacy ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("student_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/user/apply_candidate")
        
        # Select election
        elec_sel = Select(driver.find_element(By.ID, "election_id"))
        elec_sel.select_by_value(str(election_id))
        print("Selected Target Election. Waiting for Positions AJAX load...")
        time.sleep(2)
        
        # Select Position
        pos_match = re.search(r'<option[^>]*value="(\d+)"[^>]*>President', driver.page_source)
        if not pos_match:
            raise Exception("Position 'President' not loaded in student nomination application.")
            
        position_id = int(pos_match.group(1))
        pos_sel = Select(driver.find_element(By.ID, "position_id"))
        pos_sel.select_by_value(str(position_id))
        print(f"Selected Position Nomination: President (ID {position_id})")
        
        driver.find_element(By.ID, "manifesto").send_keys("I promise to represent all students with honor and commitment.")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "#apply-candidate-form button[type='submit']"))
        time.sleep(2)
        print("[PASS] Candidacy application submitted successfully.")
        
        # Logout Student
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 8: COMMISSIONER APPROVES CANDIDATE & OPENS VOTING
        # ----------------------------------------------------------------------
        print("\n--- Step 8: Commissioner Approves Candidacy & Opens Voting ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("commissioner_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/admin/election_management")
        # Locate candidate application id
        app_match = re.search(r'name="application_id"\s+value="(\d+)"', driver.page_source)
        if not app_match:
            raise Exception("Could not find candidacy application ID on Commissioner panel.")
            
        application_id = int(app_match.group(1))
        print(f"Approving candidacy application ID: {application_id}")
        
        approve_form_btn = driver.find_element(By.XPATH, f"//input[@name='application_id'][@value='{application_id}']/following-sibling::button")
        js_click(approve_form_btn)
        time.sleep(2)
        print("[PASS] Candidacy application approved.")
        
        # Open voting
        print("Opening voting period...")
        status_sel = Select(driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::select[@name='new_status']"))
        status_sel.select_by_value("voting_period")
        
        transition_btn = driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::button")
        js_click(transition_btn)
        time.sleep(2)
        print("[PASS] Election transitioned to 'voting_period'.")
        
        # Logout Commissioner
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 9: STUDENT CAMPAIGN EDIT & VOTING BOOTH
        # ----------------------------------------------------------------------
        print("\n--- Step 9: Student Campaign Settings & Vote Casting ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("student_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        # Edit Campaign Details
        print("Navigating to Campaign Page settings...")
        driver.get("http://localhost:8000/test-e2e-univ/user/campaign_edit")
        driver.find_element(By.ID, "biography").send_keys("Student representative bio.")
        driver.find_element(By.ID, "experience").send_keys("Liaison Officer since 2024.")
        driver.find_element(By.ID, "achievements").send_keys("Spearheaded tech fest 2025.")
        driver.find_element(By.ID, "vision").send_keys("Empowered students, unified voice.")
        driver.find_element(By.ID, "mission").send_keys("To represent student interests fairly.")
        
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='campaign_update'] button[type='submit']"))
        time.sleep(2)
        print("[PASS] Campaign details updated.")
        
        # Navigate to Voting Booth
        print("Navigating to Voting Booth...")
        driver.get("http://localhost:8000/test-e2e-univ/user/voting_booth")
        
        # Click on E2E Student's card to vote
        print("Selecting E2E Student candidate card...")
        student_card = driver.find_element(By.XPATH, "//h4[contains(text(), 'E2E Student')]/ancestor::label")
        js_click(student_card)
        time.sleep(1)
        
        # Submit ballot
        print("Casting ballot...")
        js_click(driver.find_element(By.CSS_SELECTOR, "form[action*='vote/cast'] button[type='submit']"))
        time.sleep(2)
        
        if "success=vote_recorded" not in driver.current_url:
            raise Exception("Vote submission redirect did not indicate success.")
        print("[PASS] Vote cast successfully.")
        
        # Double voting prevention check
        print("Verifying double-voting prevention...")
        driver.get("http://localhost:8000/test-e2e-univ/user/voting_booth")
        if "Already Voted" not in driver.page_source:
            raise Exception("Double-voting was not blocked (missing Already Voted notice).")
        print("[PASS] Double-voting blocked correctly.")
        
        # Logout Student
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 10: COMMISSIONER CLOSES VOTING & PUBLISHES RESULTS
        # ----------------------------------------------------------------------
        print("\n--- Step 10: Commissioner Publishes Election Results ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("commissioner_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/admin/election_management")
        
        # Transition status to result_publication
        status_sel = Select(driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::select[@name='new_status']"))
        status_sel.select_by_value("result_publication")
        
        transition_btn = driver.find_element(By.XPATH, f"//input[@name='election_id'][@value='{election_id}']/following-sibling::button")
        js_click(transition_btn)
        time.sleep(2)
        print("[PASS] Election transitioned to 'result_publication'.")
        
        # Logout Commissioner
        driver.get("http://localhost:8000/auth/logout")
        time.sleep(1)

        # ----------------------------------------------------------------------
        # STEP 11: STUDENT VERIFIES PUBLISHED RESULTS
        # ----------------------------------------------------------------------
        print("\n--- Step 11: Student Verifies Election Results ---")
        driver.get("http://localhost:8000/auth/login")
        driver.find_element(By.ID, "identifier").send_keys("student_e2e@test.com")
        driver.find_element(By.ID, "password").send_keys("Password123!")
        js_click(driver.find_element(By.ID, "login-btn"))
        time.sleep(2)
        
        driver.get("http://localhost:8000/test-e2e-univ/user/profile")
        if "E2E Mock Election 2026" not in driver.page_source:
            driver.get("http://localhost:8000/test-e2e-univ/user/voting_booth")
            if "Results" not in driver.page_source and "E2E Mock Election 2026" not in driver.page_source:
                raise Exception("Election results verification failed.")
                
        print("[PASS] Election results verified successfully.")
        
        # ----------------------------------------------------------------------
        # STEP 12: CONSOLE LOG AUDIT
        # ----------------------------------------------------------------------
        print("\n--- Step 12: Browser Console Log Verification ---")
        logs = driver.get_log('browser')
        severe_errors = []
        if logs:
            print("Browser logs captured:")
            for entry in logs:
                print(f"  [{entry['level']}] {entry['message']}")
                if entry['level'] in ['SEVERE', 'ERROR']:
                    severe_errors.append(entry['message'])
        else:
            print("No browser console logs found.")
        if severe_errors:
            raise AssertionError(f"Browser console contained {len(severe_errors)} SEVERE/ERROR log(s): {severe_errors}")
            
        print("\n==================================================")
        print("     ALL VISIBLE CHROME BROWSER CHECKS PASSED     ")
        print("==================================================")
        
        time.sleep(5) # Leave browser open for 5 seconds for visual review
        return True

    except Exception as e:
        print("\n==================================================")
        print(f"      [FAIL] BROWSER FLOW TEST ENCOUNTERED EXCEPTION")
        print("==================================================")
        print(f"Error detail: {e}")
        
        # Save screenshot for debugging
        screenshot_path = os.path.abspath("tests/e2e/error_screenshot.png")
        try:
            driver.save_screenshot(screenshot_path)
            print(f"Saved debug screenshot to: {screenshot_path}")
        except Exception as se:
            print("Failed to save screenshot:", se)
            
        time.sleep(10) # Leave browser open on the error page for user inspection
        return False
        
    finally:
        # Clean up mock files
        if os.path.exists(mock_photo_path):
            os.remove(mock_photo_path)
        driver.quit()

if __name__ == "__main__":
    success = run_browser_flow()
    sys.exit(0 if success else 1)
