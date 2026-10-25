<?php

namespace App\Support\Firestore;

use RuntimeException;

class FirestoreException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 500,
        public readonly ?string $grpcStatus = null,
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function isAborted(): bool
    {
        return $this->grpcStatus === 'ABORTED';
    }

    /** Precondition exists:false gagal (dokumen sudah ada). */
    public function isAlreadyExists(): bool
    {
        return in_array($this->grpcStatus, ['ALREADY_EXISTS', 'FAILED_PRECONDITION'], true);
    }

    public function isNotFound(): bool
    {
        return $this->grpcStatus === 'NOT_FOUND' || $this->httpStatus === 404;
    }
}
