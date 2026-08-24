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
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, #FFFFFF, var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Candidates Registry</h1>
        <p style="color: var(--text-secondary); font-size: 15px;">Discover the manifesto, experience, and vision of election nominees.</p>
    </div>

    <!-- Selection & Filter Bar -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 32px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; box-shadow: var(--shadow-sm);">
        <form action="<?= url('/user/candidates') ?>" method="GET" style="display: flex; align-items: center; gap: 12px;">
            <label for="election_id" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Select Election:</label>
            <select name="election_id" id="election_id" onchange="this.form.submit()" style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 16px; border-radius: 8px; font-size: 14px; cursor: pointer; outline: none;">
                <?php foreach ($elections as $elec): ?>
                    <option value="<?php echo $elec['id']; ?>" <?php echo $elec['id'] == $selected_election_id ? 'selected' : ''; ?>>
                        <?php echo esc($elec['title']); ?> (<?php echo esc(ucwords(str_replace('_', ' ', $elec['status']))); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <div style="display: flex; gap: 12px; flex-grow: 1; max-width: 450px;">
            <input type="text" id="candidate-search" placeholder="Search by name, position, or department..." style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 16px; border-radius: 8px; font-size: 14px; outline: none; transition: border-color 0.2s;">
        </div>
    </div>

    <?php if (empty($candidates_list)): ?>
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="font-size: 48px; margin-bottom: 20px; filter: drop-shadow(0 4px 8px rgba(0,0,0,0.2));">📣</div>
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
                            <div style="position: absolute; top: 12px; right: 12px; z-index: 10; background: rgba(0,0,0,0.5); padding: 6px 10px; border-radius: 8px; display: flex; align-items: center; gap: 6px;">
                                <input type="checkbox" class="compare-checkbox" id="comp-chk-<?= $cand['id'] ?>" data-id="<?= $cand['id'] ?>" data-cand='<?= esc(json_encode($cand)) ?>' style="cursor: pointer; width: 15px; height: 15px;">
                                <label for="comp-chk-<?= $cand['id'] ?>" style="color: white; font-size: 11px; font-weight: 600; cursor: pointer; user-select: none;">Compare</label>
                            </div>

                            <!-- Banner area -->
                            <div style="height: 90px; background: <?php echo !empty($cand['campaign']['banner']) ? 'url(/Public/uploads/' . esc($cand['campaign']['banner']) . ') center/cover' : 'linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))'; ?>; relative;">
                            </div>
                            
                            <!-- Card Content -->
                            <div style="padding: 24px; position: relative; margin-top: -45px; text-align: center;">
                                <?php if (!empty($cand['user_photo'])): ?>
                                    <img src="/Public/uploads/<?php echo esc($cand['user_photo']); ?>" alt="Photo" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 4px solid var(--bg-surface); margin: 0 auto 12px auto; display: block; box-shadow: var(--shadow-md);">
                                <?php else: ?>
                                    <div style="width: 80px; height: 80px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 4px solid var(--bg-surface); margin: 0 auto 12px auto; font-size: 24px; box-shadow: var(--shadow-md);">
                                        <?php echo strtoupper(substr($cand['full_name'], 0, 1)); ?>
                                    </div>
                                <?php endif; ?>

                                <h4 style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 6px 0;"><?php echo esc($cand['full_name']); ?></h4>
                                <span style="font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; display: block; margin-bottom: 12px;">Dept: <?php echo esc($cand['dept_name']); ?> | Batch: <?php echo esc($cand['batch_name']); ?></span>
                                
                                <div style="background: rgba(0,0,0,0.15); border-radius: 10px; padding: 12px; min-height: 80px; margin-bottom: 20px; font-size: 13px; color: var(--text-secondary); line-height: 1.5; font-style: italic;">
                                    "<?php echo esc(strlen($cand['manifesto']) > 110 ? substr($cand['manifesto'], 0, 107) . '...' : $cand['manifesto']); ?>"
                                </div>

                                <button data-candidate="<?= esc(json_encode($cand)) ?>" onclick="showCampaignModal(this)" class="btn btn-secondary" style="width: 100%; padding: 10px; font-size: 13px; font-weight: 600; border-radius: 8px;">View Campaign Profile</button>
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
                    <a href="?election_id=<?= $selected_election_id ?>&page=<?= $page - 1 ?>" class="btn" style="background: rgba(255,255,255,0.05); color: var(--text-primary); border: 1px solid var(--border-color); text-decoration: none; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">← Previous</a>
                <?php endif; ?>
                <span style="font-size: 14px; color: var(--text-secondary);">Page <?= $page ?> of <?= $total_pages ?></span>
                <?php if ($page < $total_pages): ?>
                    <a href="?election_id=<?= $selected_election_id ?>&page=<?= $page + 1 ?>" class="btn" style="background: rgba(255,255,255,0.05); color: var(--text-primary); border: 1px solid var(--border-color); text-decoration: none; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">Next →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<!-- Floating Nominees Comparison Tray -->
<div id="compare-tray" style="position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%); background: rgba(11, 15, 25, 0.95); border: 1px solid var(--border-color); border-radius: 14px; padding: 16px 24px; display: none; align-items: center; gap: 20px; box-shadow: var(--shadow-lg); z-index: 999; backdrop-filter: blur(12px); animation: modalSlide 0.25s ease;">
    <span id="compare-count" style="color: var(--text-primary); font-size: 14px; font-weight: 600;">0 candidates selected</span>
    <button onclick="openComparison()" class="btn" style="background: #2563EB; color: white; border: none; font-size: 13px; font-weight: 700; padding: 10px 18px; border-radius: 8px; cursor: pointer; transition: background 0.2s;">
        Compare Nominees
    </button>
</div>

<!-- Side-by-Side Comparison Matrix Modal -->
<div id="compare-modal" class="uemp-modal-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.85); backdrop-filter: blur(8px); display: none; justify-content: center; align-items: center; z-index: 1001; padding: 20px;">
    <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 20px; width: 95%; max-width: 1100px; max-height: 90vh; overflow-y: auto; box-shadow: var(--shadow-xl); padding: 32px; position: relative; animation: modalSlide 0.3s ease;">
        <button onclick="closeComparison()" style="position: absolute; top: 16px; right: 16px; width: 32px; height: 32px; border-radius: 50%; background: rgba(255,255,255,0.08); border: none; color: white; font-size: 20px; line-height: 32px; cursor: pointer; text-align: center; outline: none;">&times;</button>
        
        <h2 style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; margin-bottom: 24px; text-align: center; color: var(--text-primary); border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">📊 Side-by-Side Nominee Comparison</h2>
        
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
                alert("You can compare up to 3 candidates at a time.");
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

function openComparison() {
    if (selectedCandidates.size === 0) return;
    
    const grid = document.getElementById('compare-grid');
    grid.innerHTML = ''; // Clear previous comparison columns
    
    selectedCandidates.forEach(cand => {
        const camp = cand.campaign || {};
        const bannerUrl = camp.banner ? `/Public/uploads/${camp.banner}` : '';
        const hasBanner = !!camp.banner;
        
        const avatarMarkup = cand.user_photo 
            ? `<img src="/Public/uploads/${cand.user_photo}" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 3px solid var(--bg-surface); margin: -40px auto 12px auto; display: block; box-shadow: var(--shadow-md);">`
            : `<div style="width: 80px; height: 80px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 3px solid var(--bg-surface); margin: -40px auto 12px auto; font-size: 24px; box-shadow: var(--shadow-md);">${cand.full_name.charAt(0).toUpperCase()}</div>`;
        
        const bannerStyle = hasBanner 
            ? `background: url('${bannerUrl}') center/cover;`
            : `background: linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)));`;

        const col = document.createElement('div');
        col.style.background = 'rgba(255,255,255,0.02)';
        col.style.border = '1px solid var(--border-color)';
        col.style.borderRadius = '14px';
        col.style.overflow = 'hidden';
        col.style.paddingBottom = '24px';
        
        col.innerHTML = `
            <div style="height: 70px; ${bannerStyle}"></div>
            ${avatarMarkup}
            <div style="padding: 0 16px; text-align: center;">
                <h4 style="font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">${cand.full_name}</h4>
                <p style="font-size: 11px; font-weight: 700; color: #3b82f6; text-transform: uppercase; margin-bottom: 4px;">${cand.position_name}</p>
                <p style="font-size: 11px; color: var(--text-muted); margin-bottom: 16px;">Dept: ${cand.dept_name} | Batch: ${cand.batch_name}</p>
                
                <div style="text-align: left; display: flex; flex-direction: column; gap: 16px;">
                    <div>
                        <strong style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;">Manifesto</strong>
                        <p style="font-size: 12px; color: var(--text-primary); font-style: italic; line-height: 1.5;">"${cand.manifesto}"</p>
                    </div>
                    ${camp.biography ? `
                    <div>
                        <strong style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;">Biography</strong>
                        <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.5;">${camp.biography}</p>
                    </div>` : ''}
                    ${camp.experience ? `
                    <div>
                        <strong style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;">Experience</strong>
                        <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.5;">${camp.experience}</p>
                    </div>` : ''}
                    ${camp.achievements ? `
                    <div>
                        <strong style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;">Achievements</strong>
                        <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.5;">${camp.achievements}</p>
                    </div>` : ''}
                    ${camp.vision ? `
                    <div>
                        <strong style="font-size: 11px; color: var(--text-secondary); text-transform: uppercase; display: block; border-bottom: 1px solid var(--border-color); padding-bottom: 2px; margin-bottom: 4px;">Vision</strong>
                        <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.5;">${camp.vision}</p>
                    </div>` : ''}
                </div>
            </div>
        `;
        grid.appendChild(col);
    });
    
    document.getElementById('compare-modal').style.display = 'flex';
}

function closeComparison() {
    document.getElementById('compare-modal').style.display = 'none';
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
    
    // Set banner
    const banner = document.getElementById('modal-banner');
    if (cand.campaign && cand.campaign.banner) {
        banner.style.backgroundImage = `url('/Public/uploads/${cand.campaign.banner}')`;
    } else {
        banner.style.backgroundImage = `linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))`;
    }
    
    // Set basic details
    document.getElementById('modal-name').innerText = cand.full_name;
    document.getElementById('modal-title').innerText = cand.position_name;
    document.getElementById('modal-meta').innerText = `Dept: ${cand.dept_name} | Batch: ${cand.batch_name}`;
    
    // Set photo
    const avatar = document.getElementById('modal-avatar');
    if (cand.user_photo) {
        avatar.src = `/Public/uploads/${cand.user_photo}`;
    } else {
        avatar.src = ''; // Clear image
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
}

function closeCampaignModal() {
    document.getElementById('campaign-modal').style.display = 'none';
}

// Close modals when clicking outside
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
