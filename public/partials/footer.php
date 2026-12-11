<?php
/* Page footer. Set $script (file in assets/js) before including. */
$depth = $depth ?? '../';
?>
</main>
<div class="footer">RFID Attendance Monitoring System &middot; Holy Cross of Davao College &middot; PRX Solid, BSIT 2A</div>
<div id="toast" role="status" aria-live="polite"></div>
<?php $v = fn(string $f) => @filemtime(__DIR__ . "/../assets/js/$f") ?: 0;  // reload a script when it changes ?>
<script src="<?= $depth ?>assets/js/api.js?v=<?= $v('api.js') ?>"></script>
<?php if (!empty($script)): ?>
<script src="<?= $depth ?>assets/js/<?= htmlspecialchars($script) ?>?v=<?= $v(basename($script)) ?>"></script>
<?php endif; ?>
</body>
</html>
