<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/** Respons gagal standar { success: false, error: { code, message, details? } }. */
class ErrorResponse extends OA\Response
{
    private const DESCRIPTIONS = [
        401 => 'Token tidak ada, tidak valid, atau kedaluwarsa',
        403 => 'Role tidak diizinkan',
        404 => 'Data tidak ditemukan',
        409 => 'Bertentangan dengan kondisi data saat ini',
        410 => 'Sesi sudah berakhir atau ditutup',
        422 => 'Isian tidak valid',
        429 => 'Terlalu banyak permintaan',
    ];

    public function __construct(int $response, ?string $description = null)
    {
        parent::__construct(
            response: $response,
            description: $description ?? self::DESCRIPTIONS[$response],
            content: new OA\JsonContent(ref: '#/components/schemas/Error'),
        );
    }
}
