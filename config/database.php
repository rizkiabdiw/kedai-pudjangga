<?php

$isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1']);

if ($isLocal) {
    // XAMPP (laptop)
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
} else {
    // InfinityFree (online)
    define('DB_HOST', 'sql211.infinityfree.com');
    define('DB_USER', 'if0_43815511');
    define('DB_PASS', 'ppAnrRovul');
}

define('DB_NAME', 'if0_43815511_kedaipudjangga');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME', 'Pudjangga Cafe');
