<?php

namespace App\Support;

/** Membentuk output JSON dari dokumen Firestore (menyembunyikan field sensitif). */
final class Presenter
{
    public static function user(array $u): array
    {
        return [
            'id' => $u['id'],
            'name' => $u['name'],
            'email' => $u['email'],
            'role' => $u['role'] ?? null,
            'isActive' => (bool) ($u['isActive'] ?? false),
            'createdAt' => $u['createdAt'] ?? null,
            'updatedAt' => $u['updatedAt'] ?? null,
        ];
    }

    public static function session(array $s): array
    {
        unset($s['tokenHash']);

        return $s;
    }

    public static function menu(array $m): array
    {
        unset($m['nameLower'], $m['searchKeywords']);

        return $m;
    }
}
