<?php
require_once __DIR__ . '/includes/functions.php';
// Staf yang sudah login -> dashboard; pengunjung umum -> toko online
redirect(current_user() ? 'dashboard.php' : 'toko/');
