<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
hapusSesi();
header('Location: ' . base_url('akses/masuk.php'));
exit;
