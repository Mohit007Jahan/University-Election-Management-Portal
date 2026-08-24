import requests
import re
import os
from urllib.parse import urlparse, parse_qs

BASE_URL = "http://localhost:8000"

class UEMPSession(requests.Session):
    def __init__(self, base_url=BASE_URL):
        super().__init__()
        self.base_url = base_url
        self.headers.update({
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36"
        })

    def get_url(self, path):
        if path.startswith("http"):
            return path
            
        # Read test state to check for active university slug
        slug = ""
        state_path = "tests/e2e/test_state.txt"
        if os.path.exists(state_path):
            with open(state_path, "r") as f:
                for line in f:
                    if line.startswith("uni_slug="):
                        slug = line.split("=")[-1].strip()
        
        path_clean = path.lstrip('/')
        segments = path_clean.split('/')
        
        # If it's a global superadmin/auth path or already starts with slug, don't prefix it
        if segments[0] in ['superadmin', 'auth'] or (slug and segments[0] == slug):
            return f"{self.base_url}/{path_clean}"
            
        if slug:
            return f"{self.base_url}/{slug}/{path_clean}"
            
        return f"{self.base_url}/{path_clean}"

    def fetch_csrf_token(self, path):
        """Fetches the page and extracts the CSRF token from the input tag."""
        res = self.get(self.get_url(path))
        # Search for csrf_token value
        match = re.search(r'name="csrf_token"\s+value="([^"]+)"', res.text)
        if not match:
            # Try alternate ordering
            match = re.search(r'value="([^"]+)"\s+name="csrf_token"', res.text)
        return match.group(1) if match else ""

    def login(self, identifier, password):
        """Attempts to log in the user and redirects to the landing page."""
        csrf_token = self.fetch_csrf_token("auth/login")
        data = {
            "csrf_token": csrf_token,
            "identifier": identifier,
            "password": password
        }
        res = self.post(self.get_url("auth/login_submit"), data=data, allow_redirects=True)
        return res

    def switch_context(self, university_id):
        """Super Admin switches active context to target university ID."""
        res = self.get(self.get_url(f"superadmin/switch_context?university_id={university_id}"), allow_redirects=True)
        return res

    def post_form(self, path, data, fetch_token_from=None):
        """Automatically fetches a CSRF token (if fetch_token_from specified) and submits a form."""
        if fetch_token_from:
            csrf_token = self.fetch_csrf_token(fetch_token_from)
            data["csrf_token"] = csrf_token
        elif "csrf_token" not in data:
            # Fallback: get token from the path we are posting to if it renders a form
            csrf_token = self.fetch_csrf_token(path)
            data["csrf_token"] = csrf_token

        res = self.post(self.get_url(path), data=data, allow_redirects=False)
        return res
