<?php
/* Page footer. Set $script (file in assets/js) before including. */
$depth = $depth ?? '../';
?>
</main>
<div class="footer">RFID Attendance Monitoring System &middot; Holy Cross of Davao College &middot; PRX Solid, BSIT 2A</div>
<div id="toast" role="status" aria-live="polite"></div>
<script src="<?= $depth ?>assets/js/api.js"></script>
<?php if (!empty($script)): ?>
<script src="<?= $depth ?>assets/js/<?= htmlspecialchars($script) ?>"></script>
<?php endif; ?>
</body>
</html>
