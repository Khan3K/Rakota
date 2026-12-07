<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
fwrite(STDOUT, "Admin password (12+ characters): ");
$password = trim((string) fgets(STDIN));
if (strlen($password) < 12) {
    fwrite(STDERR, "Too short. Use at least 12 characters.\n");
    exit(1);
}
$algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
fwrite(STDOUT, "\nADMIN_PASSWORD_HASH=" . password_hash($password, $algo) . "\n");
fwrite(STDOUT, "Paste the value into .env. Do not commit it.\n");
