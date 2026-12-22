<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/** Respons sukses standar { success, data }, ditambah meta bila berhalaman. */
class DataResponse extends OA\Response
{
    public function __construct(string $schema, string $description, int $response = 200, bool $list = false, bool $paged = false)
    {
        $ref = '#/components/schemas/'.$schema;
        $properties = [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            $list || $paged
                ? new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: $ref))
                : new OA\Property(property: 'data', ref: $ref),
        ];
        if ($paged) {
            $properties[] = new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta');
        }

        parent::__construct(
            response: $response,
            description: $description,
            content: new OA\JsonContent(properties: $properties, type: 'object'),
        );
    }
}
