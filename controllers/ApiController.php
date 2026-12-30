<?php
/**
 * University Election Management Platform (UEMP)
 * Versioned Read-Only REST API (/api/*)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/models/Vote.php';

class ApiController {
    private function enforceRateLimit(int $maxPerMinute = 120): void {
        if (!function_exists('get_client_ip') || !defined('LOG_DIR')) {
            return;
        }
        $ip = get_client_ip();
        $dir = LOG_DIR . '/api_rl';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $file = $dir . '/' . hash('sha256', $ip) . '.json';
        $now = time();
        $windowStart = $now - 60;
        $hits = [];
        $fp = @fopen($file, 'c+');
        if ($fp && @flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $hits = array_values(array_filter($decoded, static fn($ts) => is_int($ts) && $ts > $windowStart));
            }
            if (count($hits) >= $maxPerMinute) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
                header('Retry-After: 60');
                $this->emit(false, 'Rate limit exceeded. Try again shortly.', ['retry_after_seconds' => 60], 429);
            }
            $hits[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($hits));
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    private function emit(bool $success, string $message, array $data = [], int $status = 200, bool $cacheable = false): void {
        $payload = json_encode([
            'api_version' => 'v1',
            'success'     => $success,
            'message'     => $message,
            'data'        => $data,
            'request_id'  => defined('UEMP_REQUEST_ID') ? UEMP_REQUEST_ID : null,
        ], JSON_UNESCAPED_UNICODE);

        // Public read-only CORS (no credentials allowed)
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Accept, Content-Type');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: application/json; charset=utf-8');

        if ($cacheable && $status === 200 && $payload !== false) {
            // Compute ETag over canonical content excluding volatile request_id
            $etag_seed = json_encode(['s' => $success, 'm' => $message, 'd' => $data], JSON_UNESCAPED_UNICODE);
            $etag = '"' . hash('sha256', (string)$etag_seed) . '"';
            header('ETag: ' . $etag);
            header('Cache-Control: public, max-age=60');
            $if_none = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
            $if_none_norm = trim(preg_replace('/^W\//', '', $if_none) ?? $if_none, '"');
            $etag_norm = trim($etag, '"');
            if ($if_none_norm !== '' && hash_equals($etag_norm, $if_none_norm)) {
                http_response_code(304);
                exit;
            }
        } else {
            header('Cache-Control: no-store');
        }

        http_response_code($status);
        echo $payload;
        exit;
    }

    private function wantsHtml(): bool {
        $fmt = strtolower(trim((string)($_GET['format'] ?? '')));
        if ($fmt === 'json') {
            return false;
        }
        if ($fmt === 'html') {
            return true;
        }
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        return strpos($accept, 'text/html') !== false && strpos($accept, 'application/json') === false;
    }

    private function renderExplorer(string $title, string $activeEndpoint, array $payload, array $electionsRows = []): void {
        $api_page_title = $title;
        $api_active_endpoint = $activeEndpoint;
        $api_initial_json = [
            'api_version' => 'v1',
            'success'     => true,
            'message'     => $payload['message'] ?? 'OK',
            'data'        => $payload['data'] ?? [],
            'request_id'  => defined('UEMP_REQUEST_ID') ? UEMP_REQUEST_ID : null,
        ];
        $api_elections_rows = $electionsRows;
        $page_title = $title;
        require dirname(__DIR__) . '/views/templates/header.php';
        require dirname(__DIR__) . '/views/pages/api_explorer.php';
        require dirname(__DIR__) . '/views/templates/footer.php';
        exit;
    }

    /**
     * Minimal health endpoint (GET /api/health)
     */
    public function health(): void {
        $this->enforceRateLimit(120);
        try {
            $db = Database::getInstance();
            $db->query('SELECT 1')->fetchColumn();
            $this->emit(true, 'OK', ['status' => 'healthy', 'timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z')], 200);
        } catch (Throwable $e) {
            error_log('ApiController::health error: ' . $e->getMessage());
            $this->emit(false, 'Service unavailable', ['status' => 'degraded'], 503);
        }
    }

    /**
     * Versioned API index (GET /api/v1)
     */
    public function v1(): void {
        $this->enforceRateLimit(120);
        $data = [
            'endpoints' => [
                'GET /api/health',
                'GET /api/openapi',
                'GET /api/elections?university_slug={slug}&page={1..n}',
                'GET /api/results?election_id={id}',
                'GET /api/bulletin_board?election_id={id}',
            ],
            'openapi_spec' => '/api/openapi',
        ];
        if ($this->wantsHtml()) {
            $this->renderExplorer('Public API v1', 'v1', ['message' => 'UEMP Public API v1', 'data' => $data]);
        }
        $this->emit(true, 'UEMP Public API v1', $data, 200, true);
    }

    /**
     * OpenAPI 3.1.0 machine-readable specification (GET /api/openapi)
     */
    public function openapi(): void {
        $this->enforceRateLimit(120);
        $spec = [
            'openapi' => '3.1.0',
            'info'    => [
                'title'       => 'UEMP Public Read-Only API',
                'version'     => '1.0.0',
                'description' => 'Read-only REST API exposing university elections metadata, certified tallies, and Merkle root audit anchors.',
            ],
            'servers' => [['url' => function_exists('absolute_url') ? rtrim(absolute_url('/'), '/') : 'http://127.0.0.1:8000']],
            'paths'   => [
                '/api/health' => [
                    'get' => [
                        'summary'   => 'Service & DB health check',
                        'responses' => ['200' => ['description' => 'Healthy'], '503' => ['description' => 'Degraded']],
                    ],
                ],
                '/api/v1' => [
                    'get' => [
                        'summary'   => 'API discovery index',
                        'responses' => ['200' => ['description' => 'Endpoint listing']],
                    ],
                ],
                '/api/elections' => [
                    'get' => [
                        'summary'    => 'List public (non-draft) elections',
                        'parameters' => [
                            ['name' => 'university_slug', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']],
                            ['name' => 'page', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
                            ['name' => 'format', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'enum' => ['json', 'html']]],
                        ],
                        'responses' => ['200' => ['description' => 'Paginated elections list']],
                    ],
                ],
                '/api/results' => [
                    'get' => [
                        'summary'    => 'Certified tallies for published or archived elections',
                        'parameters' => [
                            ['name' => 'election_id', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ],
                        'responses' => ['200' => ['description' => 'Certified results'], '400' => ['description' => 'Invalid ID'], '404' => ['description' => 'Not published or not found']],
                    ],
                ],
                '/api/bulletin_board' => [
                    'get' => [
                        'summary'    => 'Published canonical SHA-256 Merkle root anchor',
                        'parameters' => [
                            ['name' => 'election_id', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ],
                        'responses' => ['200' => ['description' => 'Merkle root record'], '404' => ['description' => 'Not yet published']],
                    ],
                ],
            ],
        ];
        $json = json_encode($spec, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $etag = '"' . hash('sha256', (string)$json) . '"';
        header('Access-Control-Allow-Origin: *');
        header('Content-Type: application/json; charset=utf-8');
        header('ETag: ' . $etag);
        header('Cache-Control: public, max-age=300');
        $if_none_norm = trim(preg_replace('/^W\//', '', trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''))) ?? '', '"');
        if ($if_none_norm !== '' && hash_equals(trim($etag, '"'), $if_none_norm)) {
            http_response_code(304);
            exit;
        }
        echo $json;
        exit;
    }

    /**
     * GET /api/elections?university_slug=gub&page=1
     */
    public function elections(): void {
        $this->enforceRateLimit(120);
        $slug = trim(strtolower((string)($_GET['university_slug'] ?? '')));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        try {
            $db = Database::getInstance();
            if ($slug !== '') {
                $st = $db->prepare("
                    SELECT e.id, e.title, e.status, e.scope, e.start_time, e.end_time, u.slug AS university_slug
                    FROM elections e
                    JOIN universities u ON e.university_id = u.id
                    WHERE LOWER(u.slug) = :slug AND u.status = 'active'
                      AND e.status IN ('campaign_period','voting_period','result_verification','result_publication','archive')
                    ORDER BY e.start_time DESC
                    LIMIT :lim OFFSET :off
                ");
                $st->bindValue(':slug', $slug, PDO::PARAM_STR);
            } else {
                $st = $db->prepare("
                    SELECT e.id, e.title, e.status, e.scope, e.start_time, e.end_time, u.slug AS university_slug
                    FROM elections e
                    JOIN universities u ON e.university_id = u.id
                    WHERE u.status = 'active'
                      AND e.status IN ('campaign_period','voting_period','result_verification','result_publication','archive')
                    ORDER BY e.start_time DESC
                    LIMIT :lim OFFSET :off
                ");
            }
            $st->bindValue(':lim', $limit, PDO::PARAM_INT);
            $st->bindValue(':off', $offset, PDO::PARAM_INT);
            $st->execute();
            $rows = $st->fetchAll() ?: [];
            $data = [
                'page'      => $page,
                'per_page'  => $limit,
                'elections' => $rows,
            ];
            if ($this->wantsHtml()) {
                $this->renderExplorer('Public Elections Registry', 'elections', ['message' => 'Elections retrieved', 'data' => $data], $rows);
            }
            $this->emit(true, 'Elections retrieved', $data, 200, true);
        } catch (Throwable $e) {
            error_log('ApiController::elections error: ' . $e->getMessage());
            $this->emit(false, 'Failed to fetch elections', [], 500);
        }
    }

    /**
     * GET /api/results?election_id={id} — strictly published or archived elections only
     */
    public function results(): void {
        $this->enforceRateLimit(60);
        $eid = (int)($_GET['election_id'] ?? 0);
        if ($eid <= 0) {
            $this->emit(false, 'Valid election_id required', [], 400);
        }
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT id, title, status, university_id FROM elections WHERE id = :id LIMIT 1");
            $st->execute(['id' => $eid]);
            $elec = $st->fetch();
            if (!$elec || !in_array($elec['status'], ['result_publication', 'archive'], true)) {
                $this->emit(false, 'Published results not found for this election', [], 404);
            }
            $tallies = Vote::getResultsByElection($eid);
            $this->emit(true, 'Results retrieved', [
                'election_id' => $eid,
                'title'       => $elec['title'],
                'status'      => $elec['status'],
                'tallies'     => array_map(fn($r) => [
                    'position'  => $r['position_name'],
                    'candidate' => $r['full_name'],
                    'votes'     => (int)$r['votes_count'],
                ], $tallies),
            ], 200, true);
        } catch (Throwable $e) {
            error_log('ApiController::results error: ' . $e->getMessage());
            $this->emit(false, 'Failed to fetch results', [], 500);
        }
    }

    /**
     * GET /api/bulletin_board?election_id={id} — public Merkle root verification anchor
     */
    public function bulletin_board(): void {
        $this->enforceRateLimit(60);
        $eid = (int)($_GET['election_id'] ?? 0);
        if ($eid <= 0) {
            $this->emit(false, 'Valid election_id required', [], 400);
        }
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT election_id, merkle_root, leaf_count, signature_hmac, published_at FROM election_merkle_roots WHERE election_id = :id LIMIT 1");
            $st->execute(['id' => $eid]);
            $root = $st->fetch();
            if (!$root) {
                $this->emit(false, 'No published Merkle root for this election', [], 404);
            }
            $this->emit(true, 'Merkle root retrieved', $root, 200, true);
        } catch (Throwable $e) {
            error_log('ApiController::bulletin_board error: ' . $e->getMessage());
            $this->emit(false, 'Failed to fetch bulletin board', [], 500);
        }
    }
}
