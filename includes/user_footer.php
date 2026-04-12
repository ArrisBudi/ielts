<?php
/**
 * Shared IOT-style Footer for all student pages.
 * Closes the layout containers opened by user_header.php.
 */
$hide_sidebar = $hide_sidebar ?? false;
?>
    <?php if (!$hide_sidebar): ?>
        </main><!-- /.iot-main-content -->
    </div><!-- /.iot-page-layout -->
    <?php else: ?>
    </div><!-- /.full-width container -->
    <?php endif; ?>

    <?php if (file_exists(__DIR__ . '/../user/start_test_modal.php')): ?>
        <?php include __DIR__ . '/../user/start_test_modal.php'; ?>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if (!empty($page_js)): ?>
    <script><?php echo $page_js; ?></script>
    <?php endif; ?>
</body>
</html>
