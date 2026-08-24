</main>

    <!-- Footer Area -->
    <footer class="app-footer">
        <div class="container footer-container">
            <div class="footer-brand">
                <span class="footer-title">University Election Management Platform</span>
                <span class="footer-slogan">Secure, transparent, and anonymous digital elections.</span>
            </div>
            <div class="footer-links">
                <a href="<?= url('/pages/privacy_policy') ?>">Privacy Policy</a>
                <a href="<?= url('/pages/terms') ?>">Terms of Service</a>
                <a href="<?= url('/pages/audit_registry') ?>">Audit Registry</a>
                <a href="<?= url('/pages/security') ?>">Security Information</a>
            </div>
            <div class="footer-copy" style="font-weight: 600; color: var(--text-secondary);">
                &copy; <?php echo date('Y'); ?> UEMP. All rights reserved by MD. MOHIT JAHAN SHUVO.
            </div>
        </div>
    </footer>

    <!-- Core Javascript files -->
    <script src="/assets/js/main.js"></script>
    
    <?php if (isset($extra_js) && is_array($extra_js)): ?>
        <?php foreach ($extra_js as $js_file): ?>
            <script src="/assets/js/<?php echo esc($js_file); ?>.js"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
