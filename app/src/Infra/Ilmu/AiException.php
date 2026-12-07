<?php
declare(strict_types=1);

namespace Ilmu\Infra\Ilmu;

use RuntimeException;

final class AiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
        public readonly bool $retryable = false
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
