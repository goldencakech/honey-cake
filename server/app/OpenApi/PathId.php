<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/** Parameter ID pada path. */
class PathId extends OA\Parameter
{
    public function __construct(string $description, string $name = 'id')
    {
        parent::__construct(
            name: $name,
            description: $description,
            in: 'path',
            required: true,
            schema: new OA\Schema(type: 'string'),
        );
    }
}
