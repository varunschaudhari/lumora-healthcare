<?php

namespace Tests\Unit;

use App\Services\Crypto\BlindIndex;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Tests\TestCase;

class BlindIndexTest extends TestCase
{
    public function test_member_ids_are_normalised_before_hashing(): void
    {
        $this->assertSame('ABC12345', BlindIndex::normalize('member_id', ' abc-123 45 '));
        $this->assertSame(BlindIndex::hash('member_id', 'abc-123 45'), BlindIndex::hash('member_id', 'ABC12345'));
    }

    public function test_the_field_name_is_part_of_the_hash(): void
    {
        $this->assertNotSame(BlindIndex::hash('dob', '2000-01-01'), BlindIndex::hash('member_id', '2000-01-01'));
        $this->assertSame(64, strlen((string) BlindIndex::hash('dob', '2000-01-01')));
    }

    public function test_blank_values_have_no_hash(): void
    {
        $this->assertNull(BlindIndex::hash('member_id', null));
        $this->assertNull(BlindIndex::hash('member_id', '   '));
    }

    public function test_a_missing_or_short_key_is_refused(): void
    {
        Config::set('lumora.blind_index_key', 'too-short');

        $this->expectException(RuntimeException::class);
        BlindIndex::hash('dob', '2000-01-01');
    }
}
