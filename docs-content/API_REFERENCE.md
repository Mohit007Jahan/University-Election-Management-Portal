# UEMP Public REST API v1 Reference

Versioned, read-only REST API implemented in [`controllers/ApiController.php`](../controllers/ApiController.php) and interactively browsable at `/api/v1` (HTML explorer rendered via `views/pages/api_explorer.php`).

---

## 1. Conventions

- **Base URL (local):** `http://127.0.0.1:8000`
- **Methods:** `GET` (and `OPTIONS` preflight). Strictly read-only — no write endpoints exist in v1.
- **CORS:** `Access-Control-Allow-Origin: *`, `Access-Control-Allow-Methods: GET, OPTIONS`, `Access-Control-Allow-Headers: Accept, Content-Type` (no credentials allowed).
- **Security Headers:** `X-Content-Type-Options: nosniff`, `X-Request-Id`.
- **Rate Limiting:** Sliding 60-second window per client IP (respects `TRUSTED_PROXIES`), stored under `storage/logs/api_rl/<sha256(ip)>.json`. Exceeding the limit returns HTTP `429` with `Retry-After: 60`.
- **Content Negotiation:** `/api/v1` and `/api/elections` serve the interactive HTML explorer when `Accept: text/html` is sent (or `?format=html`), and JSON when `Accept: application/json` or `?format=json` is used.
- **Caching & Conditional Requests:** Cacheable `200` responses include a quoted SHA-256 `ETag` computed over canonical payload content (excluding volatile `request_id`). Matching `If-None-Match` (weak `W/` prefixes and quotes normalized) returns `304 Not Modified`.

### Standard JSON Envelope
*(Applies to all endpoints except `/api/openapi`, which returns raw OpenAPI 3.1.0 JSON.)*

```json
{
  "api_version": "v1",
  "success": true,
  "message": "Elections retrieved",
  "data": {},
  "request_id": "a1b2c3d4e5f60708"
}
```

### HTTP Status Code Summary

| Code | Meaning | Returned By |
| :---: | :--- | :--- |
| `200` | Request succeeded | All endpoints |
| `304` | Not Modified (matching `If-None-Match` ETag) | `/api/v1`, `/api/openapi`, `/api/elections`, `/api/results`, `/api/bulletin_board` |
| `400` | Missing or invalid `election_id` | `/api/results`, `/api/bulletin_board` |
| `404` | Election not published / Merkle root not published | `/api/results`, `/api/bulletin_board` |
| `429` | Per-IP rate limit exceeded (`Retry-After: 60`) | All endpoints |
| `500` | Unexpected server/query failure | `/api/elections`, `/api/results`, `/api/bulletin_board` |
| `503` | Database unreachable (fail-closed) | `/api/health` |

---

## 2. Endpoints

### `GET /api/health`
Liveness and database connectivity check.
- **Rate limit:** `120 / min` · **Cache:** `no-store`
- **Responses:** `200` (`healthy` + `timestamp_utc`) or `503` (`degraded`).

### `GET /api/v1`
Discovery index listing all public endpoints and `/api/openapi`.
- **Rate limit:** `120 / min` · **Cache:** `ETag`, `Cache-Control: public, max-age=60`
- **Browser behavior:** Renders interactive HTML explorer (`views/pages/api_explorer.php`).

### `GET /api/openapi`
Machine-readable **OpenAPI 3.1.0** specification (raw JSON, not envelope-wrapped).
- **Rate limit:** `120 / min` · **Cache:** `ETag`, `Cache-Control: public, max-age=300`

### `GET /api/elections`
Paginated list of public elections for active universities (`campaign_period`, `voting_period`, `result_verification`, `result_publication`, `archive`). Drafts and nomination stages are excluded.
- **Rate limit:** `120 / min` · **Cache:** `ETag`, `Cache-Control: public, max-age=60`
- **Query Params:** `university_slug` *(optional, case-insensitive)*, `page` *(optional, default `1`, `20` per page)*, `format` *(`json` | `html`)*.

```json
{
  "api_version": "v1",
  "success": true,
  "message": "Elections retrieved",
  "data": {
    "page": 1,
    "per_page": 20,
    "elections": [
      {
        "id": 1,
        "title": "Sample Campus Council Election",
        "status": "voting_period",
        "scope": "university",
        "start_time": "2026-12-20T03:00:00+00:00",
        "end_time": "2026-12-25T11:00:00+00:00",
        "university_slug": "gub"
      }
    ]
  },
  "request_id": "..."
}
```

### `GET /api/results`
Certified tallies for **strictly published or archived** elections (`result_publication` or `archive`), calculated directly from `COUNT(votes.id)`.
- **Rate limit:** `60 / min` · **Cache:** `ETag`, `Cache-Control: public, max-age=60`
- **Query Params:** `election_id` *(required, integer ≥ 1)*.

```json
{
  "api_version": "v1",
  "success": true,
  "message": "Results retrieved",
  "data": {
    "election_id": 1,
    "title": "Sample Campus Council Election",
    "status": "result_publication",
    "tallies": [
      { "position": "President", "candidate": "Candidate Name", "votes": 120 }
    ]
  },
  "request_id": "..."
}
```

### `GET /api/bulletin_board`
Published canonical SHA-256 Merkle root and HMAC signature from `election_merkle_roots`.
- **Rate limit:** `60 / min` · **Cache:** `ETag`, `Cache-Control: public, max-age=60`
- **Query Params:** `election_id` *(required, integer ≥ 1)*.

```json
{
  "api_version": "v1",
  "success": true,
  "message": "Merkle root retrieved",
  "data": {
    "election_id": 1,
    "merkle_root": "<64-char-hex-sha256>",
    "leaf_count": 420,
    "signature_hmac": "<64-char-hex-hmac-sha256>",
    "published_at": "2026-12-26T00:00:00+00:00"
  },
  "request_id": "..."
}
```

---

## 3. Client Code Examples

### cURL (including Conditional `304` Check)
```bash
curl -H "Accept: application/json" "http://127.0.0.1:8000/api/elections?university_slug=gub&page=1"

ETAG=$(curl -sI "http://127.0.0.1:8000/api/openapi" | awk -F': ' 'tolower($1)=="etag"{print $2}' | tr -d '\r')
curl -i -H "If-None-Match: $ETAG" "http://127.0.0.1:8000/api/openapi"   # expects 304 Not Modified
```

### JavaScript (`fetch`)
```javascript
const res = await fetch('http://127.0.0.1:8000/api/elections?format=json', {
  headers: { Accept: 'application/json' },
});
if (!res.ok) throw new Error(`HTTP ${res.status}`);
const { data } = await res.json();
console.log(data.elections);
```

### Python (`requests`)
```python
import requests

r = requests.get("http://127.0.0.1:8000/api/bulletin_board", params={"election_id": 1}, timeout=10)
if r.status_code == 200:
    print(r.json()["data"]["merkle_root"])
elif r.status_code == 404:
    print("Merkle root not yet published")
```
