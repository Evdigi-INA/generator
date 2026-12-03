<?php

namespace EvdigiIna\Generator\Exceptions;

use Exception;

class GeneratorRollbackException extends Exception
{
    /**
     * Machine-readable reason so the UI can tell a fixable user error
     * (collision) apart from an unexpected 500.
     */
    public const REASON_PERMISSION_COLLISION = 'permission_collision';

    /**
     * @param  array<int, string>  $createdFiles
     */
    public function __construct(
        string $message,
        public readonly array $createdFiles = [],
        public readonly ?string $reason = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
