</main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <strong>InventaPro</strong> — Sistem Manajemen Inventaris Modern.</span>
            <span>Versi 2.4.0 &middot; Supabase PostgreSQL</span>
        </footer>
    </div>
</div>

<?php include __DIR__ . '/modal.php'; ?>

<script src="assets/js/api.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/interactions.js"></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $script): ?>
        <script src="<?= htmlspecialchars($script, ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>