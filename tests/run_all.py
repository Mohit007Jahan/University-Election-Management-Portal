import subprocess
import sys
import os
import shutil
import time
import socket

PHP_BIN = os.environ.get("PHP_BIN") or shutil.which("php") or r"C:\xampp\php\php.exe"

def check_port(port):
    """Returns True if the port is open/in use."""
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        return s.connect_ex(('127.0.0.1', port)) == 0

def run_command(args, shell=False):
    """Runs a command and returns exit code, stdout, and stderr."""
    try:
        res = subprocess.run(args, capture_output=True, text=True, shell=shell)
        return res.returncode, res.stdout, res.stderr
    except Exception as e:
        return -1, "", str(e)

def main():
    print("==================================================")
    print("      UEMP AUTOMATED TEST SUITE RUNNER            ")
    print("==================================================")

    # 1. Clean up database initially
    print("Running initial database cleanup...")
    code, out, err = run_command([PHP_BIN, "tests/cleanup.php"])
    if code != 0:
        print("[WARNING] Initial database cleanup returned non-zero code:", code)
        print("Detail:", err or out)

    # Clean state file if exists
    state_file = "tests/e2e/test_state.txt"
    if os.path.exists(state_file):
        os.remove(state_file)

    # 2. Run PHP Model Tests
    model_tests = [
        "tests/models/test_user.php",
        "tests/models/test_election.php",
        "tests/models/test_message.php",
        "tests/models/test_notification.php",
        "tests/models/test_academic.php"
    ]

    results = {}
    all_passed = True

    print("\n--- Running PHP Model Integration Tests ---")
    for test in model_tests:
        print(f"Running {test}...")
        code, out, err = run_command([PHP_BIN, "tests/php_runner.php", test])
        if code == 0:
            print(f"  [PASS] {test}")
            results[test] = "PASS"
        else:
            print(f"  [FAIL] {test} (Code: {code})")
            print("--- Output ---")
            print(out)
            print(err)
            print("--------------")
            results[test] = "FAIL"
            all_passed = False

    # 3. Spin up PHP web server
    print("\n--- Starting Local PHP Web Server ---")
    if check_port(8000):
        print("[WARNING] Port 8000 is already in use. Attempting to run E2E tests anyway...")
        server_process = None
    else:
        try:
            server_log = open("tests/php_server.log", "w")
            env = os.environ.copy()
            env["PHP_CLI_SERVER_WORKERS"] = "4"
            server_process = subprocess.Popen(
                [PHP_BIN, "-S", "127.0.0.1:8000", "router.php"],
                stdout=subprocess.DEVNULL,
                stderr=server_log,
                env=env
            )
            print("Local PHP web server started on http://127.0.0.1:8000")
            # Wait for port to open
            retries = 10
            port_open = False
            while retries > 0:
                if check_port(8000):
                    port_open = True
                    break
                time.sleep(0.5)
                retries -= 1
            if not port_open:
                print("[FAIL] Local server failed to start on port 8000 in time.")
                server_process.terminate()
                sys.exit(1)
        except Exception as e:
            print("[FAIL] Failed to start PHP server process:", e)
            sys.exit(1)

    # 4. Run E2E Integration Tests
    e2e_tests = [
        ("Super Admin Flow", "tests/e2e/test_superadmin.py"),
        ("Election Commissioner Flow", "tests/e2e/test_commissioner.py"),
        ("University Admin Flow", "tests/e2e/test_uniadmin.py"),
        ("Student Voter Flow", "tests/e2e/test_student.py")
    ]

    print("\n--- Running E2E Integration Tests ---")
    for name, script in e2e_tests:
        print(f"Running {name} ({script})...")
        code, out, err = run_command([sys.executable, script])
        if code == 0:
            print(f"  [PASS] {name}")
            results[name] = "PASS"
        else:
            print(f"  [FAIL] {name} (Code: {code})")
            print("--- Output ---")
            print(out)
            print(err)
            print("--------------")
            results[name] = "FAIL"
            all_passed = False
            # Break early if E2E scripts fail as they are sequential
            print("[WARNING] Stopping E2E suite early due to dependency failure.")
            break

    # 5. Shut down server
    if server_process:
        print("\nStopping local PHP web server...")
        server_process.terminate()
        server_process.wait()
        print("PHP Web Server stopped.")

    # 6. Clean up database finally
    print("\nRunning final database cleanup...")
    code, out, err = run_command([PHP_BIN, "tests/cleanup.php"])
    if code != 0:
        print("[WARNING] Final database cleanup returned non-zero code:", code)
        print("Detail:", err or out)

    # Clean state file if exists
    if os.path.exists(state_file):
        os.remove(state_file)

    # 7. Print consolidated report
    print("\n==================================================")
    print("                TEST RESULTS SUMMARY              ")
    print("==================================================")
    for test, status in results.items():
        print(f"%-40s : %s" % (test, status))
    print("==================================================")

    if all_passed and len(results) == (len(model_tests) + len(e2e_tests)):
        print("SUCCESS: All tests completed and passed successfully!")
        sys.exit(0)
    else:
        print("FAILURE: Some tests failed or were skipped due to errors.")
        sys.exit(1)

if __name__ == "__main__":
    main()
