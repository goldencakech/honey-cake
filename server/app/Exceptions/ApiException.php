<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kesalahan domain yang dirender sebagai
 * { "success": false, "error": { "code": "...", "message": "..." } }.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function unauthorized(string $message = 'Autentikasi diperlukan.'): self
    {
        return new self(401, 'UNAUTHORIZED', $message);
    }

    public static function invalidToken(string $message = 'Token tidak valid atau sudah kedaluwarsa.'): self
    {
        return new self(401, 'INVALID_TOKEN', $message);
    }

    public static function forbidden(string $message = 'Anda tidak memiliki akses ke sumber daya ini.'): self
    {
        return new self(403, 'FORBIDDEN', $message);
    }

    public static function notFound(string $message = 'Data tidak ditemukan.'): self
    {
        return new self(404, 'NOT_FOUND', $message);
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self(409, 'INVALID_TRANSITION', "Perubahan status dari {$from} ke {$to} tidak diizinkan.");
    }

    public static function sessionExpired(string $message = 'Sesi meja sudah berakhir.'): self
    {
        return new self(410, 'SESSION_EXPIRED', $message);
    }

    public static function validation(string $message, array $details = []): self
    {
        return new self(422, 'VALIDATION_ERROR', $message, $details);
    }
}
