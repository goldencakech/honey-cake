<?php

namespace Tests\Unit;

use App\Support\Firestore\FirestoreValue;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class FirestoreValueTest extends TestCase
{
    public function test_round_trip_of_supported_types(): void
    {
        $data = [
            'name' => 'Honey Latte',
            'price' => 32000,
            'ratio' => 0.5,
            'isAvailable' => true,
            'imageUrl' => null,
            'tags' => ['honey', 'latte'],
            'variants' => [['name' => 'Ukuran', 'options' => [['label' => 'Large', 'extraPrice' => 8000]]]],
            'createdAt' => CarbonImmutable::parse('2026-10-25T10:00:00Z'),
        ];

        $decoded = FirestoreValue::decodeFields(FirestoreValue::encodeFields($data));

        $this->assertSame(32000, $decoded['price']);
        $this->assertSame(['honey', 'latte'], $decoded['tags']);
        $this->assertSame(8000, $decoded['variants'][0]['options'][0]['extraPrice']);
        $this->assertNull($decoded['imageUrl']);
        $this->assertTrue($decoded['createdAt']->equalTo($data['createdAt']));
    }

    public function test_integer_encoded_as_string_and_timestamp_as_utc(): void
    {
        $this->assertSame(['integerValue' => '90000'], FirestoreValue::encode(90000));
        $this->assertSame(
            ['timestampValue' => '2026-10-25T04:00:00.000000Z'],
            FirestoreValue::encode(CarbonImmutable::parse('2026-10-25 12:00:00', 'Asia/Makassar')),
        );
    }

    public function test_field_path_quotes_non_identifier_segments(): void
    {
        $this->assertSame('itemCounts.mnuH0n3y', FirestoreValue::fieldPath('itemCounts', 'mnuH0n3y'));
        $this->assertSame('itemCounts.`9abc-d`', FirestoreValue::fieldPath('itemCounts', '9abc-d'));
    }
}
