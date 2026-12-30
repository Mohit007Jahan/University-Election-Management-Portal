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

def run_command(args):
    """Runs a command and returns exit code, stdout, and stderr."""
    try:
        res = subprocess.run(args, capture_output=True, text=True)
        return res.returncode, res.stdout, res.stderr
    except Exception as e:
        return -1, "", str(e)

def main():
    print("==================================================")
    print("      UEMP VISIBLE BROWSER TEST RUNNER            ")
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

    # 2. Spin up PHP web server
    print("\n--- Starting Local PHP Web Server ---")
    if check_port(8000):
        print("[WARNING] Port 8000 is already in use. Attempting to run browser tests anyway...")
        server_process = None
    else:
        try:
            server_log = open("tests/php_server_browser.log", "w")
            env = os.environ.copy()
            if os.name != "nt":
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

    # 3. Run E2E Browser Test Flow
    print("\n--- Running Interactive Browser E2E Test ---")
    print("Launching visible Google Chrome window...")
    
    # We execute test_browser_flow.py in unbuffered mode
    res = subprocess.run([sys.executable, "-u", "tests/e2e/test_browser_flow.py"])
    success = (res.returncode == 0)

    # 4. Shut down server
    if server_process:
        print("\nStopping local PHP web server...")
        server_process.terminate()
        server_process.wait()
        print("PHP Web Server stopped.")

    # 5. Clean up database finally
    print("\nRunning final database cleanup...")
    code, out, err = run_command([PHP_BIN, "tests/cleanup.php"])
    if code != 0:
        print("[WARNING] Final database cleanup returned non-zero code:", code)
        print("Detail:", err or out)

    if os.path.exists(state_file):
        os.remove(state_file)

    # Clean up server log
    if os.path.exists("tests/php_server_browser.log"):
        try:
            os.remove("tests/php_server_browser.log")
        except Exception:
            pass

    print("\n==================================================")
    if success:
        print("SUCCESS: Visible browser E2E test completed successfully!")
        sys.exit(0)
    else:
        print("FAILURE: Visible browser E2E test failed or was aborted.")
        sys.exit(1)

if __name__ == "__main__":
    main()
