        </main>
        <footer class="app-footer"><?= date('Y') ?> &copy; <?= e(setting()['nama_outlet'] ?? APP_NAME) ?> · E-Menu QR Code &amp; SPK SAW</footer>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastArea"></div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=1"></script>
<?php if (!empty($extraScripts)) foreach ($extraScripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
<?php if (!empty($inlineScript)) echo $inlineScript; ?>
</body>
</html>
