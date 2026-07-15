<?php

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'datian');
define('DEBUG', in_array(strtolower((string) getenv('DEBUG')), ['1', 'true', 'yes'], true));
define('PATH', trim((string) getenv('APP_PATH')));

?>
