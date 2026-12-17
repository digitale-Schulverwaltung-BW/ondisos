<?php
declare(strict_types=1);

namespace App\Database;

use RuntimeException;

/**
 * The database schema could not be brought up to date (failed migration, unclear starting state, lock timeout).
 * migrate.php prints the message and exits non-zero, which stops the Docker container from starting.
 */
final class MigrationException extends RuntimeException
{
}
