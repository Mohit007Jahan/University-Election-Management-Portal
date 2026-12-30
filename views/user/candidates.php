<?php
/**
 * University Election Management Platform (UEMP)
 * Candidate Directory and Campaign Comparison Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Candidates Registry';
$extra_css = ['auth'];
?>

<div style="max-width: 1000px; margin: 0 auto; padding: 20px 0;">
    <div style="margin-bottom: 32px; text-align: center;">
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, var(--text-primary), var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Candidates Registry</h1>
        <p style="color: var(--text-secondary); font-size: 15px;">Discover the manifesto, experience, and vision of election nominees.</p>
    </div>

    <!-- Selection & Filter Bar -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 32px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; box-shadow: var(--shadow-sm);">
        <form action="<?= url('/user/candidates') ?>" method="GET" style="display: flex; align-items: center; gap: 12px;">
            <label for="election_id" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Select Election:</label>
            <select name="election_id" id="election_id" onchange="this.form.submit()" class="form-input" style="width: auto; padding: 8px 14px; font-size: 13.5px; cursor: pointer;">
                <?php foreach ($elections as $elec): ?>
                    <option value="<?php echo $elec['id']; ?>" <?php echo $elec['id'] == $selected_election_id ? 'selected' : ''; ?>>
                        <?php echo esc($elec['title']); ?> (<?php echo esc(ucwords(str_replace('_', ' ', $elec['status']))); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <form action="<?= url('/user/candidates') ?>" method="GET" style="display: flex; gap: 8px; flex-grow: 1; max-width: 460px;">
            <input type="hidden" name="election_id" value="<?php echo (int)$selected_election_id; ?>">
            <input type="search" name="search" id="candidate-search" class="form-input" value="<?php echo esc($search_query ?? ''); ?>" placeholder="Search all candidates by name, position, or dept..." aria-label="Search candidates" style="padding: 8px 14px; font-size: 13.5px; flex: 1;">
            <button type="submit" class="btn btn-primary" style="padding: 8px 14px; font-size: 13px; white-space: nowrap;">Search</button>
            <?php if (!empty($search_query)): ?>
                <a href="?election_id=<?php echo (int)$selected_election_id; ?>" class="btn btn-secondary" style="padding: 8px 12px; font-size: 13px; white-space: nowrap;">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($candidates_list)): ?>
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="width: 52px; height: 52px; border-radius: 14px; background: var(--bg-subtle); border: 1px solid var(--border-color); color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 18px;"><?= uemp_icon('users', 24) ?></div>
            <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">No Candidates Listed</h3>
            <p style="color: var(--text-muted); font-size: 14px; max-width: 450px; margin: 0 auto; line-height: 1.6;">
                There are no approved candidates registered for this election cycle yet. Candidates will populate here once their application matches the verification standards.
            </p>
        </div>
    <?php else: ?>
        <!-- Candidates Grid Grouped by Position -->
        <?php
        $grouped = [];
        foreach ($candidates_list as $cand) {
            $grouped[$cand['position_name']][] = $cand;
        }
        ?>

        <?php foreach ($grouped as $pos_name => $list): ?>
            <div class="position-group" style="margin-bottom: 40px;">
                <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; border-left: 4px solid rgb(var(--color-secondary-rgb)); padding-left: 12px; margin-bottom: 20px; color: var(--text-primary);"><?php echo esc($pos_name); ?></h3>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 24px;">
                    <?php foreach ($list as $cand): ?>
                        <div class="candidate-card" data-name="<?php echo esc(strtolower($cand['full_name'])); ?>" data-dept="<?php echo esc(strtolower($cand['dept_name'])); ?>" data-pos="<?php echo esc(strtolower($cand['position_name'])); ?>" style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; overflow: hidden; box-shadow: var(--shadow-sm); transition: transform 0.2s, box-shadow 0.2s; position: relative;">
                            
                            <!-- Compare Checkbox at Top-Right -->
                            <?php
                            $safe_banner = (!empty($cand['campaign']['banner']) && preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp)$/i', $cand['campaign']['banner']))
                                ? $cand['campaign']['banner'] : '';
                            $safe_photo = (!empty($cand['user_photo']) && preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp)$/i', $cand['user_photo']))
                                ? $cand['user_photo'] : '';
                            $cand_json = json_encode($cand, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            ?>
                            <div style="position: absolute; top: 12px; right: 12px; z-index: 10; background: rgba(0,0,0,0.5); padding: 6px 10px; border-radius: 8px; display: flex; align-items: center; gap: 6px;">
                                <input type="checkbox" class="compare-checkbox" id="comp-chk-<?= (int)$cand['id'] ?>" data-id="<?= (int)$cand['id'] ?>" data-cand="<?= esc($cand_json) ?>" style="cursor: pointer; width: 15px; height: 15px;">
                                <label for="comp-chk-<?= (int)$cand['id'] ?>" style="color: white; font-size: 11px; font-weight: 600; cursor: pointer; user-select: none;">Compare</label>
                            </div>

                            <!-- Banner area -->
                            <div style="height: 90px; background: <?php echo $safe_banner !== '' ? 'url(' . esc(asset_url('/Public/uploads/' . $safe_banner)) . ') center/cover' : 'linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))'; ?>;">
                            </div>
                            
                            <!-- Card Content -->
                            <div style="padding: 24px; position: relative; margin-top: -45px; text-align: center;">
                                <?php if ($safe_photo !== ''): ?>
                                    <img src="<?= esc(asset_url('/Public/uploads/' . $safe_photo)) ?>" alt="<?php echo esc($cand['full_name']); ?>" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 4px solid var(--bg-surface); margin: 0 auto 12px auto; display: block; box-shadow: var(--shadow-md);">
                                <?php else: ?>
                                    <div style="width: 80px; height: 80px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 4px solid var(--bg-surface); margin: 0 auto 12px auto; font-size: 24px; box-shadow: var(--shadow-md);">
                                        <?php echo esc(mb_strtoupper(mb_substr($cand['full_name'] ?? '?', 0, 1))); ?>
                                    </div>
                                <?php endif; ?>

                                <h4 style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 6px 0;"><?php echo esc($cand['full_name']); ?></h4>
                                <span style="font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; display: block; margin-bottom: 12px;">Dept: <?php echo esc($cand['dept_name']); ?> | Batch: <?php echo esc($cand['batch_name']); ?></span>
                                
                                <div style="background: var(--bg-subtle); border: 1px solid var(--border-subtle); border-radius: 10px; padding: 12px; min-height: 80px; margin-bottom: 20px; font-size: 13px; color: var(--text-secondary); line-height: 1.5; font-style: italic;">
                                    "<?php echo esc(strlen($cand['manifesto']) > 110 ? substr($cand['manifesto'], 0, 107) . '...' : $cand['manifesto']); ?>"
                                </div>

                                <button data-candidate="<?= esc($cand_json) ?>" onclick="showCampaignModal(this)" class="btn btn-secondary" style="width: 100%; padding: 10px; font-size: 13px; font-weight: 600; border-radius: 8px;">View Campaign Profile</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Server-side Pagination Controls -->
        <?php if ($total_pages > 1): ?>
            <div style="display: flex; justify-content: center; align-items: center; gap: 16px; margin-top: 32px; background: var(--bg-surface); padding: 14px; border: 1px solid var(--border-color); border-radius: 12px;">
                <?php if ($page > 1): ?>
                    <a href="?election_id=<?= (int)$selected_election_id ?>&page=<?= $page - 1 ?><?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="btn btn-secondary" style="text-decoration: none; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">← Previous</a>
                <?php endif; ?>
                <span style="font-size: 14px; color: var(--text-secondary);">Page <?= $page ?> of <?= $total_pages ?></span>
                <?php if ($page < $total_pages): ?>
                    <a href="?election_id=<?= (int)$selected_election_id ?>&page=<?= $page + 1 ?><?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="btn btn-secondary" style="text-decoration: none; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">Next →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<!-- Floating Nominees Comparison Tray -->
<div id="compare-tray" style="position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%); background: var(--bg-surface-opaque); border: 1px solid var(--border-color); border-radius: 14px; padding: 14px 22px; display: none; align-items: center; gap: 18px; box-shadow: var(--shadow-lg); z-index: 999; animation: modalSlide 0.25s ease;">
    <span id="compare-count" style="color: var(--text-primary); font-size: 14px; font-weight: 600;">0 candidates selected</span>
    <button onclick="openComparison()" class="btn btn-primary" style="font-size: 13px; padding: 9px 16px;">
        Compare Nominees
    </button>
</div>

<!-- Side-by-Side Comparison Matrix Modal -->
<div id="compare-modal" class="uemp-modal-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.85); backdrop-filter: blur(8px); display: none; justify-content: center; align-items: center; z-index: 1001; padding: 20px;">
    <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 20px; width: 95%; max-width: 1100px; max-height: 90vh; overflow-y: auto; box-shadow: var(--shadow-xl); padding: 32px; position: relative; animation: modalSlide 0.3s ease;">
        <button onclick="closeComparison()" aria-label="Close comparison modal" style="position: absolute; top: 16px; right: 16px; width: 34px; height: 34px; border-radius: 50%; background: var(--bg-subtle); border: 1px solid var(--border-color); color: var(--text-primary); font-size: 20px; line-height: 30px; cursor: pointer; text-align: center; outline: none;">&times;</button>
        
        <h2 style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; margin-bottom: 24px; text-align: center; color: var(--text-primary); border-bottom: 1px solid var(--border-color); padding-bottom: 16px; display:flex; align-items:center; justify-content:center; gap:8px;"><?= uemp_icon('chart', 22) ?> Side-by-Side Nominee Comparison</h2>
        
        <div id="compare-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; align-items: start;">
            <!-- Column elements populated dynamically by JS -->
        </div>
    </div>
</div>

<!-- Campaign Manifesto Detail Modal -->
<div id="campaign-modal" class="uemp-modal-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.8); backdrop-filter: blur(8px); display: none; justify-content: center; align-items: center; z-index: 1000; padding: 20px;">
    <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 20px; width: 100%; max-width: 700px; max-height: 85vh; overflow-y: auto; box-shadow: var(--shadow-xl); position: relative; animation: modalSlide 0.3s ease;">
        <!-- Banner image -->
        <div id="modal-banner" style="height: 160px; background: linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb))) center/cover; position: relative;">
            <button onclick="closeCampaignModal()" style="position: absolute; top: 16px; right: 16px; width: 32px; height: 32px; border-radius: 50%; background: rgba(0, 0, 0, 0.5); border: none; color: white; font-size: 20px; line-height: 32px; cursor: pointer; text-align: center; outline: none; transition: background 0.2s;">&times;</button>
        </div>

        <div style="padding: 30px; position: relative; margin-top: -60px;">
            <!-- Profile avatar header -->
            <div style="display: flex; gap: 20px; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap;">
                <img id="modal-avatar" src="" alt="Avatar" style="width: 100px; height: 100px; border-radius: 50%; object-fit: cover; border: 4px solid var(--bg-surface); box-shadow: var(--shadow-lg); background: var(--bg-surface-opaque);">
                <div style="flex-grow: 1;">
                    <h2 id="modal-name" style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0;">Candidate Name</h2>
                    <span id="modal-title" style="font-size: 13px; font-weight: 700; color: rgb(var(--color-secondary-rgb)); text-transform: uppercase; display: block; margin-bottom: 4px;">PRESIDENT RUNNER</span>
                    <span id="modal-meta" style="font-size: 12px; color: var(--text-muted); font-weight: 500;">CSE Department | Batch 22</span>
                </div>
            </div>

            <!-- Campaign body sections -->
            <div style="display: flex; flex-direction: column; gap: 24px; border-top: 1px solid var(--border-color); padding-top: 24px;">
                <div>
                    <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Candidacy Manifesto</h4>
                    <p id="modal-manifesto" style="font-size: 14px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line; background: rgba(255,255,255,0.02); padding: 16px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.03); font-style: italic;"></p>
                </div>

                <div id="section-biography" style="display:none;">
                    <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Biography</h4>
                    <p id="modal-biography" style="font-size: 14px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line;"></p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; flex-wrap: wrap;">
                    <div id="section-vision" style="display:none;">
                        <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Vision</h4>
                        <p id="modal-vision" style="font-size: 13px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line; background: rgba(var(--color-primary-rgb), 0.05); padding: 12px; border-radius: 8px; border: 1px solid rgba(var(--color-primary-rgb), 0.1);"></p>
                    </div>
                    <div id="section-mission" style="display:none;">
                        <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Mission</h4>
                        <p id="modal-mission" style="font-size: 13px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line; background: rgba(var(--color-secondary-rgb), 0.05); padding: 12px; border-radius: 8px; border: 1px solid rgba(var(--color-secondary-rgb), 0.1);"></p>
                    </div>
                </div>

                <div id="section-experience" style="display:none;">
                    <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Relevant Experience</h4>
                    <p id="modal-experience" style="font-size: 14px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line;"></p>
                </div>

                <div id="section-achievements" style="display:none;">
                    <h4 style="font-family: var(--font-heading); font-size: 14px; font-weight: 700; text-transform: uppercase; color: var(--text-primary); margin: 0 0 8px 0; letter-spacing: 0.5px;">Key Achievements</h4>
                    <p id="modal-achievements" style="font-size: 14px; color: var(--text-secondary); line-height: 1.6; margin: 0; white-space: pre-line;"></p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Keep track of checked candidates
const selectedCandidates = new Map();

document.querySelectorAll('.compare-checkbox').forEach(chk => {
    chk.addEventListener('change', function(e) {
        const id = this.getAttribute('data-id');
        const candData = JSON.parse(this.getAttribute('data-cand'));
        
        if (this.checked) {
            if (selectedCandidates.size >= 3) {
                if (typeof UEMPToast !== 'undefined') {
                    UEMPToast.show('Compare Limit', 'You can compare up to 3 candidates at a time.', 'warning');
                }
                this.checked = false;
                return;
            }
            selectedCandidates.set(id, candData);
        } else {
            selectedCandidates.delete(id);
        }
        
        updateCompareTray();
    });
});

function updateCompareTray() {
    const tray = document.getElementById('compare-tray');
    const countLabel = document.getElementById('compare-count');
    
    const count = selectedCandidates.size;
    countLabel.innerText = `${count} candidate${count > 1 ? 's' : ''} selected`;
    
    if (count > 0) {
        tray.style.display = 'flex';
    } else {
        tray.style.display = 'none';
    }
}

const UEMP_UPLOAD_BASE = <?= json_encode(asset_url('/Public/uploads/')) ?>;

function isSafeUploadFilename(name) {
    return typeof name === 'string' && /^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp)$/i.test(name);
}

function appendCompareSection(parent, label, text, italic) {
    if (!text) return;
    const sec = document.createElement('div');
    const heading = document.createElement('strong');
    heading.style.cssText = 'font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;';
    heading.textContent = label;
    const p = document.createElement('p');
    p.style.cssText = 'font-size: 12px; line-height: 1.5; white-space: pre-line; color: ' + (italic ? 'var(--text-primary)' : 'var(--text-secondary)') + ';' + (italic ? ' font-style: italic;' : '');
    p.textContent = italic ? `"${text}"` : text;
    sec.appendChild(heading);
    sec.appendChild(p);
    parent.appendChild(sec);
}

function openComparison() {
    if (selectedCandidates.size === 0) return;
    
    const grid = document.getElementById('compare-grid');
    grid.replaceChildren(); // Clear previous comparison columns safely
    
    selectedCandidates.forEach(cand => {
        const camp = cand.campaign || {};
        const col = document.createElement('div');
        col.style.cssText = 'background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 14px; overflow: hidden; padding-bottom: 24px;';

        const bannerDiv = document.createElement('div');
        bannerDiv.style.height = '70px';
        if (isSafeUploadFilename(camp.banner)) {
            bannerDiv.style.background = `url('${UEMP_UPLOAD_BASE}${camp.banner}') center/cover`;
        } else {
            bannerDiv.style.background = 'linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))';
        }
        col.appendChild(bannerDiv);

        if (isSafeUploadFilename(cand.user_photo)) {
            const img = document.createElement('img');
            img.src = `${UEMP_UPLOAD_BASE}${cand.user_photo}`;
            img.alt = cand.full_name || 'Candidate';
            img.style.cssText = 'width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 3px solid var(--bg-surface); margin: -40px auto 12px auto; display: block; box-shadow: var(--shadow-md);';
            col.appendChild(img);
        } else {
            const ph = document.createElement('div');
            ph.style.cssText = 'width: 80px; height: 80px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 3px solid var(--bg-surface); margin: -40px auto 12px auto; font-size: 24px; box-shadow: var(--shadow-md);';
            ph.textContent = (cand.full_name || '?').charAt(0).toUpperCase();
            col.appendChild(ph);
        }

        const body = document.createElement('div');
        body.style.cssText = 'padding: 0 16px; text-align: center;';

        const nameEl = document.createElement('h4');
        nameEl.style.cssText = 'font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px;';
        nameEl.textContent = cand.full_name || '';

        const posEl = document.createElement('p');
        posEl.style.cssText = 'font-size: 11px; font-weight: 700; color: #3b82f6; text-transform: uppercase; margin-bottom: 4px;';
        posEl.textContent = cand.position_name || '';

        const metaEl = document.createElement('p');
        metaEl.style.cssText = 'font-size: 11px; color: var(--text-muted); margin-bottom: 16px;';
        metaEl.textContent = `Dept: ${cand.dept_name || ''} | Batch: ${cand.batch_name || ''}`;

        const sections = document.createElement('div');
        sections.style.cssText = 'text-align: left; display: flex; flex-direction: column; gap: 16px;';
        appendCompareSection(sections, 'Manifesto', cand.manifesto || '', true);
        appendCompareSection(sections, 'Biography', camp.biography, false);
        appendCompareSection(sections, 'Experience', camp.experience, false);
        appendCompareSection(sections, 'Achievements', camp.achievements, false);
        appendCompareSection(sections, 'Vision', camp.vision, false);

        body.appendChild(nameEl);
        body.appendChild(posEl);
        body.appendChild(metaEl);
        body.appendChild(sections);
        col.appendChild(body);
        grid.appendChild(col);
    });
    
    const cmpModal = document.getElementById('compare-modal');
    cmpModal.style.display = 'flex';
    cmpModal.classList.add('active');
}

function closeComparison() {
    const cmpModal = document.getElementById('compare-modal');
    cmpModal.classList.remove('active');
    cmpModal.style.display = 'none';
}

// Search filter logic
const searchInput = document.getElementById('candidate-search');
if (searchInput) {
    searchInput.addEventListener('input', function(e) {
        const query = e.target.value.toLowerCase().trim();
        
        document.querySelectorAll('.candidate-card').forEach(card => {
            const name = card.getAttribute('data-name');
            const dept = card.getAttribute('data-dept');
            const pos = card.getAttribute('data-pos');
            
            if (name.includes(query) || dept.includes(query) || pos.includes(query)) {
                card.style.display = 'block';
            } else {
                card.style.display = 'none';
            }
        });

        // Hide positions sections if they contain no visible cards
        document.querySelectorAll('.position-group').forEach(group => {
            const cards = group.querySelectorAll('.candidate-card');
            let visibleCount = 0;
            cards.forEach(c => {
                if (c.style.display !== 'none') visibleCount++;
            });
            
            if (visibleCount === 0) {
                group.style.display = 'none';
            } else {
                group.style.display = 'block';
            }
        });
    });
}

// Modal handling
function showCampaignModal(btn) {
    const cand = JSON.parse(btn.getAttribute('data-candidate'));
    const modal = document.getElementById('campaign-modal');
    
    // Set banner (validated filename only — prevents CSS url() injection)
    const banner = document.getElementById('modal-banner');
    if (cand.campaign && isSafeUploadFilename(cand.campaign.banner)) {
        banner.style.backgroundImage = `url('${UEMP_UPLOAD_BASE}${cand.campaign.banner}')`;
    } else {
        banner.style.backgroundImage = `linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))`;
    }
    
    // Set basic details
    document.getElementById('modal-name').innerText = cand.full_name;
    document.getElementById('modal-title').innerText = cand.position_name;
    document.getElementById('modal-meta').innerText = `Dept: ${cand.dept_name} | Batch: ${cand.batch_name}`;
    
    // Set photo (validated filename only; fall back to clean initials SVG data URI)
    const avatar = document.getElementById('modal-avatar');
    if (isSafeUploadFilename(cand.user_photo)) {
        avatar.src = `${UEMP_UPLOAD_BASE}${cand.user_photo}`;
    } else {
        const init = encodeURIComponent((cand.full_name || '?').trim().charAt(0).toUpperCase());
        avatar.src = `data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="%232563EB"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="white" font-family="sans-serif" font-size="42" font-weight="700">${init}</text></svg>`;
    }

    // Set manifesto
    document.getElementById('modal-manifesto').innerText = cand.manifesto;

    // Helper function to set section
    function toggleSection(elementId, containerId, value) {
        const container = document.getElementById(containerId);
        const element = document.getElementById(elementId);
        if (value && value.trim() !== '') {
            element.innerText = value;
            container.style.display = 'block';
        } else {
            container.style.display = 'none';
        }
    }

    const camp = cand.campaign || {};
    toggleSection('modal-biography', 'section-biography', camp.biography);
    toggleSection('modal-vision', 'section-vision', camp.vision);
    toggleSection('modal-mission', 'section-mission', camp.mission);
    toggleSection('modal-experience', 'section-experience', camp.experience);
    toggleSection('modal-achievements', 'section-achievements', camp.achievements);

    modal.style.display = 'flex';
    modal.classList.add('active');
}

function closeCampaignModal() {
    const modal = document.getElementById('campaign-modal');
    modal.classList.remove('active');
    modal.style.display = 'none';
}

// Close modals when clicking outside or pressing Escape
window.addEventListener('click', function(e) {
    const campaignModal = document.getElementById('campaign-modal');
    const compareModal = document.getElementById('compare-modal');
    if (e.target === campaignModal) {
        closeCampaignModal();
    }
    if (e.target === compareModal) {
        closeComparison();
    }
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeCampaignModal();
        closeComparison();
    }
});
</script>

<style>
@keyframes modalSlide {
    from {
        transform: translateY(-30px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}
.candidate-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-md);
}
</style>
