<?php

namespace App\Support\Firestore;

/** Nama lengkap dokumen untuk referenceValue (dipakai pada cursor __name__). */
final class DocumentRef
{
    public function __construct(public readonly string $name) {}
}
