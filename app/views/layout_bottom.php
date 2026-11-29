      </div>
    </main>
    <?php include __DIR__ . '/footer.php'; ?>
  </div>
</div>
<script src="assets/vendor/libs/tom-select/tom-select.complete.min.js?v=2.7.0"></script>
<?php foreach (array_merge(['assets/js/app.js'], $pageScripts ?? []) as $src): ?>
<script src="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>?v=<?= filemtime(__DIR__ . '/../../public/' . $src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
