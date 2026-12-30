</main>
<?php if (!empty($uemp_has_sidebar)): ?>
    </div><!-- /.uemp-shell -->
<?php endif; ?>

    <!-- Structured Footer v4 -->
    <footer class="app-footer-v4">
        <div class="container">
            <div class="footer-grid">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px;">
                        <img src="<?= asset_url('/assets/images/logo.png') ?>" alt="UEMP" style="height: 30px; width: auto; border-radius: 6px;">
                        <span style="font-family: var(--font-heading); font-weight: 800; font-size: 16px; color: var(--text-primary); letter-spacing: -0.01em;">UEMP</span>
                    </div>
                    <p style="font-size: 13.5px; color: var(--text-secondary); line-height: 1.6; max-width: 340px; margin: 0;">
                        University Election Management Platform — verifiable, anonymous, multi-tenant digital elections built for academic institutions.
                    </p>
                </div>

                <div>
                    <div class="footer-col-title">Platform</div>
                    <div class="footer-col-links">
                        <a href="<?= url('/auth/login?portal=student') ?>">Student Portal</a>
                        <a href="<?= url('/auth/register') ?>">Student Registration</a>
                        <a href="<?= url('/auth/login?portal=admin') ?>">Staff &amp; Admin</a>
                        <a href="<?= url('/auth/verify_receipt') ?>">Receipt Verifier</a>
                    </div>
                </div>

                <div>
                    <div class="footer-col-title">Integrity</div>
                    <div class="footer-col-links">
                        <a href="<?= url('/pages/audit_registry') ?>">Audit Registry</a>
                        <a href="<?= url('/pages/security') ?>">Security Architecture</a>
                        <a href="<?= url('/api/v1') ?>">Public API</a>
                    </div>
                </div>

                <div>
                    <div class="footer-col-title">Legal</div>
                    <div class="footer-col-links">
                        <a href="<?= url('/pages/privacy_policy') ?>">Privacy Policy</a>
                        <a href="<?= url('/pages/terms') ?>">Terms of Service</a>
                    </div>
                </div>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?php echo date('Y'); ?> UEMP. All rights reserved by MD. MOHIT JAHAN SHUVO.</span>
                <span>UTC+6 · Asia/Dhaka</span>
            </div>
        </div>
    </footer>

    <!-- Core Javascript files -->
    <script src="<?= asset_url('/assets/js/main.js') ?>"></script>
    
    <?php if (isset($extra_js) && is_array($extra_js)): ?>
        <?php foreach ($extra_js as $js_file): ?>
            <script src="<?= asset_url('/assets/js/' . $js_file . '.js') ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
