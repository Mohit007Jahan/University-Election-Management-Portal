<?php
/**
 * University Election Management Platform (UEMP)
 * Interactive Public API v1 Explorer & Documentation View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = $api_page_title ?? 'Public API v1';
$active_endpoint = $api_active_endpoint ?? 'v1';
$initial_json = $api_initial_json ?? null;
$elections_rows = $api_elections_rows ?? [];
?>

<style>
.api-wrap { max-width: 1080px; margin: 0 auto; padding: 32px 0 48px; }
.api-hero { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; margin-bottom: 28px; padding-bottom: 22px; border-bottom: 1px solid var(--border-color); }
.api-title { font-family: var(--font-heading); font-size: 30px; font-weight: 800; letter-spacing: -0.02em; margin: 6px 0 6px; color: var(--text-primary); }
.api-sub { color: var(--text-secondary); font-size: 14.5px; margin: 0; max-width: 640px; line-height: 1.55; }
.api-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; padding: 4px 10px; border-radius: 999px; background: rgba(59,130,246,0.12); color: #3B82F6; border: 1px solid rgba(59,130,246,0.22); text-transform: uppercase; letter-spacing: 0.05em; }
.api-health { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border-radius: 10px; background: var(--bg-surface); border: 1px solid var(--border-color); font-size: 13px; color: var(--text-secondary); }
.api-dot { width: 8px; height: 8px; border-radius: 50%; background: #9CA3AF; display: inline-block; }
.api-dot.ok { background: #10B981; box-shadow: 0 0 0 3px rgba(16,185,129,0.2); }
.api-dot.err { background: #EF4444; }
.api-grid { display: grid; grid-template-columns: 1fr; gap: 18px; }
.api-card { background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 14px; padding: 20px 22px; box-shadow: var(--shadow-sm); }
.api-card.is-focus { border-color: rgba(59,130,246,0.45); }
.api-ep-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; min-width: 0; }
.api-ep-head > div { flex-wrap: wrap; min-width: 0; max-width: 100%; }
.api-ep-sig { display: inline-flex; align-items: center; gap: 10px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 13.5px; color: var(--text-primary); word-break: break-word; overflow-wrap: anywhere; min-width: 0; max-width: 100%; }
.api-method { font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px; background: rgba(16,185,129,0.14); color: #10B981; letter-spacing: 0.04em; flex-shrink: 0; white-space: nowrap; }
.api-desc { font-size: 13.5px; color: var(--text-secondary); margin: 0 0 14px; line-height: 1.5; }
.api-controls { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
.api-controls input { padding: 7px 10px; font-size: 13px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-subtle); color: var(--text-primary); min-width: 170px; }
.api-pre { margin: 0; padding: 14px 16px; border-radius: 10px; background: rgba(2,6,23,0.72); border: 1px solid var(--border-color); color: #E2E8F0; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 12.5px; line-height: 1.55; overflow-x: auto; max-height: 360px; white-space: pre; }
html[data-theme="light"] .api-pre { background: #0F172A; color: #E2E8F0; }
.api-table { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-top: 8px; }
.api-table th { text-align: left; padding: 10px 10px; border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.05em; }
.api-table td { padding: 12px 10px; border-bottom: 1px solid var(--border-subtle); color: var(--text-primary); }
.api-badge { display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: rgba(59,130,246,0.12); color: #3B82F6; }
</style>

<div class="api-wrap">
    <div class="api-hero">
        <div>
            <span class="api-pill"><?= uemp_icon('code', 13) ?> Read-Only REST API · v1</span>
            <h1 class="api-title"><?= $active_endpoint === 'elections' ? 'Public Elections Registry' : 'UEMP Public API Explorer' ?></h1>
            <p class="api-sub">
                Verifiable, read-only JSON endpoints for election metadata, certified results, and Merkle root audit anchors.
                Send <code>Accept: application/json</code> or append <code>?format=json</code> for raw JSON responses.
            </p>
        </div>
        <div class="api-health" id="api-health-pill" aria-live="polite">
            <span class="api-dot" id="api-health-dot"></span>
            <span id="api-health-text">Checking API health...</span>
        </div>
    </div>

    <?php if ($active_endpoint === 'elections'): ?>
        <div class="api-card is-focus" style="margin-bottom: 20px;">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/elections</span></div>
                <a class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" href="<?= url('/api/elections?format=json') ?>" target="_blank" rel="noopener">Raw JSON</a>
            </div>
            <?php if (empty($elections_rows)): ?>
                <div style="padding: 28px 16px; text-align: center; color: var(--text-muted); border: 1px dashed var(--border-color); border-radius: 10px;">
                    <div style="margin-bottom: 8px; color: var(--text-muted);"><?= uemp_icon('inbox', 28) ?></div>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 4px;">No Public Elections Yet</div>
                    <div style="font-size: 13px;">Draft elections stay hidden from the public API until they enter campaign, voting, verification, published, or archive status.</div>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="api-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Title</th>
                                <th>University</th>
                                <th>Scope</th>
                                <th>Status</th>
                                <th>Window (UTC)</th>
                                <th>JSON</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($elections_rows as $er): ?>
                                <tr>
                                    <td><code>#<?= (int)$er['id'] ?></code></td>
                                    <td><strong><?= esc($er['title']) ?></strong></td>
                                    <td><code><?= esc($er['university_slug']) ?></code></td>
                                    <td><?= esc(ucwords(str_replace('_', ' ', (string)$er['scope']))) ?></td>
                                    <td><span class="api-badge"><?= esc(ucwords(str_replace('_', ' ', (string)$er['status']))) ?></span></td>
                                    <td style="font-size:12px;color:var(--text-secondary);">
                                        <?= esc(substr((string)$er['start_time'], 0, 16)) ?> → <?= esc(substr((string)$er['end_time'], 0, 16)) ?>
                                    </td>
                                    <td>
                                        <?php if (in_array((string)$er['status'], ['result_publication', 'archive'], true)): ?>
                                            <a href="<?= url('/api/results?election_id=' . (int)$er['id'] . '&format=json') ?>" target="_blank" rel="noopener" class="auth-link" style="font-size:12px;">Results</a>
                                        <?php else: ?>
                                            <span style="font-size:11.5px;color:var(--text-muted);">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="api-grid">
        <section class="api-card">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/health</span></div>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunApi('<?= url('/api/health?format=json') ?>', 'out-health')">Try It</button>
                    <a class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" href="<?= url('/api/health?format=json') ?>" target="_blank" rel="noopener">Raw JSON</a>
                </div>
            </div>
            <p class="api-desc">Checks database connectivity and returns UTC server timestamp and health status.</p>
            <pre class="api-pre" id="out-health" style="display:none;"></pre>
        </section>

        <section class="api-card<?= $active_endpoint === 'v1' ? ' is-focus' : '' ?>">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/v1</span></div>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunApi('<?= url('/api/v1?format=json') ?>', 'out-v1')">Try It</button>
                    <a class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" href="<?= url('/api/v1?format=json') ?>" target="_blank" rel="noopener">Raw JSON</a>
                </div>
            </div>
            <p class="api-desc">Versioned API discovery index listing all public read-only endpoints.</p>
            <pre class="api-pre" id="out-v1" style="<?= $initial_json !== null && $active_endpoint === 'v1' ? '' : 'display:none;' ?>"><?= $initial_json !== null && $active_endpoint === 'v1' ? esc(json_encode($initial_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '' ?></pre>
        </section>

        <section class="api-card">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/elections?university_slug={slug}&amp;page={n}</span></div>
                <a class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" href="<?= url('/api/elections?format=json') ?>" target="_blank" rel="noopener">Raw JSON</a>
            </div>
            <p class="api-desc">Lists public elections (campaign, voting, verification, published, or archived). Draft elections are excluded.</p>
            <div class="api-controls">
                <input type="text" id="in-slug" placeholder="university_slug (optional, e.g. gub)">
                <input type="number" id="in-page" value="1" min="1" style="min-width:90px;width:90px;">
                <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunElections()">Run Query</button>
            </div>
            <pre class="api-pre" id="out-elections" style="<?= $initial_json !== null && $active_endpoint === 'elections' ? '' : 'display:none;' ?>"><?= $initial_json !== null && $active_endpoint === 'elections' ? esc(json_encode($initial_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '' ?></pre>
        </section>

        <section class="api-card">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/openapi</span></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunApi('<?= url('/api/openapi') ?>', 'out-openapi')">Try It</button>
                    <button type="button" class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" onclick="window.uempCopyText && window.uempCopyText('<?= esc(absolute_url('/api/openapi')) ?>', 'OpenAPI URL copied')">Copy URL</button>
                    <a class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" href="<?= url('/api/openapi') ?>" target="_blank" rel="noopener">Raw JSON</a>
                </div>
            </div>
            <p class="api-desc">Machine-readable OpenAPI 3.1.0 specification with ETag caching (<code>304 Not Modified</code>) and read-only CORS headers.</p>
            <pre class="api-pre" id="out-openapi" aria-live="polite" style="display:none;"></pre>
        </section>

        <section class="api-card">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/results?election_id={id}</span></div>
            </div>
            <p class="api-desc">Returns certified vote tallies strictly for elections in <code>result_publication</code> or <code>archive</code> status.</p>
            <div class="api-controls">
                <input type="number" id="in-res-eid" placeholder="election_id (e.g. 1)" min="1" value="1">
                <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunApi('<?= url('/api/results?format=json&election_id=') ?>' + encodeURIComponent(document.getElementById('in-res-eid').value || '0'), 'out-results')">Run Query</button>
            </div>
            <pre class="api-pre" id="out-results" style="display:none;"></pre>
        </section>

        <section class="api-card">
            <div class="api-ep-head">
                <div class="api-ep-sig"><span class="api-method">GET</span> <span>/api/bulletin_board?election_id={id}</span></div>
            </div>
            <p class="api-desc">Returns the published Merkle root, leaf count, and HMAC signature anchoring an election's ballot registry.</p>
            <div class="api-controls">
                <input type="number" id="in-bb-eid" placeholder="election_id (e.g. 1)" min="1" value="1">
                <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="uempRunApi('<?= url('/api/bulletin_board?format=json&election_id=') ?>' + encodeURIComponent(document.getElementById('in-bb-eid').value || '0'), 'out-bb')">Run Query</button>
            </div>
            <pre class="api-pre" id="out-bb" style="display:none;"></pre>
        </section>
    </div>

    <div style="margin-top: 22px; display: flex; justify-content: space-between; font-size: 13px; color: var(--text-muted);">
        <a href="<?= url('/') ?>" class="auth-link" style="display:inline-flex;align-items:center;gap:6px;"><?= uemp_icon('arrow-left', 14) ?> Back to Home</a>
        <div style="display:flex;gap:16px;">
            <a href="<?= url('/api/v1') ?>" class="auth-link">API Index</a>
            <a href="<?= url('/api/elections') ?>" class="auth-link">Elections Registry</a>
            <a href="<?= url('/auth/verify_receipt') ?>" class="auth-link">Verify Receipt</a>
        </div>
    </div>
</div>

<script>
async function uempRunApi(endpoint, targetId) {
    const pre = document.getElementById(targetId);
    if (!pre) return;
    pre.style.display = 'block';
    pre.textContent = 'Loading...';
    try {
        const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' } });
        const text = await res.text();
        try {
            const json = JSON.parse(text);
            pre.textContent = 'HTTP ' + res.status + '\n' + JSON.stringify(json, null, 2);
        } catch {
            pre.textContent = 'HTTP ' + res.status + '\n' + text;
        }
    } catch (e) {
        pre.textContent = 'Request failed: ' + (e && e.message ? e.message : String(e));
    }
}

function uempRunElections() {
    const slug = (document.getElementById('in-slug').value || '').trim();
    const page = Math.max(1, parseInt(document.getElementById('in-page').value || '1', 10));
    const qs = new URLSearchParams({ format: 'json', page: String(page) });
    if (slug) qs.set('university_slug', slug);
    uempRunApi('<?= url('/api/elections') ?>?' + qs.toString(), 'out-elections');
}

window.runWhenReady(async () => {
    const dot = document.getElementById('api-health-dot');
    const txt = document.getElementById('api-health-text');
    try {
        const r = await fetch('<?= url('/api/health?format=json') ?>', { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        if (d && d.success) {
            dot.classList.add('ok');
            txt.textContent = 'API Healthy · ' + ((d.data && d.data.timestamp_utc) || '');
        } else {
            dot.classList.add('err');
            txt.textContent = 'API Degraded';
        }
    } catch {
        dot.classList.add('err');
        txt.textContent = 'API Unreachable';
    }
});
</script>
