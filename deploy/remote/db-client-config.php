<?php

use Illuminate\Contracts\Console\Kernel;

/*
 * Writes a MySQL/MariaDB client option file for the application's default database connection and
 * prints the database name.
 *
 *   php db-client-config.php <application-path> <option-file>
 *
 * The credentials come from the application's own configuration, so they are never copied into the
 * deployment tooling, passed as arguments or printed. The caller creates the option file with mode
 * 0600 and deletes it as soon as the dump finishes.
 */

if ($argc !== 3) {
    fwrite(STDERR, "usage: php db-client-config.php <application-path> <option-file>\n");
    exit(2);
}

[, $applicationPath, $optionFile] = $argv;

require $applicationPath.'/vendor/autoload.php';

$app = require $applicationPath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.connections.'.config('database.default'));

if (! is_array($connection) || ! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "The default database connection is not MySQL or MariaDB.\n");
    exit(1);
}

$quote = static fn ($value): string => '"'.addcslashes((string) $value, '\\"').'"';

$lines = ['[client]', 'user='.$quote($connection['username']), 'password='.$quote($connection['password'])];

if (! empty($connection['unix_socket'])) {
    $lines[] = 'socket='.$quote($connection['unix_socket']);
} else {
    $lines[] = 'host='.$quote($connection['host']);
    $lines[] = 'port='.(int) $connection['port'];
}

if (file_put_contents($optionFile, implode("\n", $lines)."\n") === false) {
    fwrite(STDERR, "Could not write the client option file.\n");
    exit(1);
}

echo $connection['database'];
