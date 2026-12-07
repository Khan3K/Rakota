<?php
declare(strict_types=1);

namespace Ilmu\Infra\Dbx;

use RuntimeException;

/**
 * A Dropbox token is expired, revoked, or missing a required scope. The caller
 * should keep the local file and ask the user to reconnect (with fresh consent).
 */
final class DropboxAuthException extends RuntimeException
{
    public function __construct(
        public readonly string $reason = 'reconnect_required',
        string $message = 'Dropbox needs to be reconnected'
    ) {
        parent::__construct($message);
    }
}
