<?php

namespace App\Repositories;

use App\Exceptions\ApiException;
use App\Support\Firestore\FirestoreException;
use App\Support\Firestore\Write;

class UserRepository extends FirestoreRepository
{
    protected const COLLECTION = 'users';

    private const EMAIL_INDEX = 'emails_index';

    public static function emailKey(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function findByEmail(string $email): ?array
    {
        $index = $this->db->get(self::EMAIL_INDEX, self::emailKey($email));

        return $index ? $this->find($index['userId']) : null;
    }

    /**
     * Membuat user beserta penanda email unik dalam satu commit atomik.
     * Gagal dengan 409 EMAIL_TAKEN bila penanda email sudah ada.
     */
    public function createWithEmail(array $data): array
    {
        $id = $this->db::newId();
        $data['email'] = mb_strtolower(trim($data['email']));

        try {
            $this->db->commit([
                Write::create($this->db->documentName(self::EMAIL_INDEX, self::emailKey($data['email'])), ['userId' => $id]),
                Write::create($this->db->documentName(self::COLLECTION, $id), $data),
            ]);
        } catch (FirestoreException $e) {
            if ($e->isAlreadyExists()) {
                throw new ApiException(409, 'EMAIL_TAKEN', 'Email sudah terdaftar.');
            }
            throw $e;
        }

        return ['id' => $id] + $data;
    }
}
