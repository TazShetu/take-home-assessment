<?php

namespace Tests\Feature\Generations;

use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_generation_gets_a_random_uuid()
    {
        $first = Generation::factory()->create();
        $second = Generation::factory()->create();

        $this->assertTrue(Str::isUuid($first->uuid, 4));
        $this->assertTrue(Str::isUuid($second->uuid, 4));
        $this->assertNotSame($first->uuid, $second->uuid);
    }

    public function test_a_given_uuid_is_kept()
    {
        $generation = Generation::factory()->create(['uuid' => '0b9f3c7e-5d1a-4c2b-9e8f-7a6b5c4d3e2f']);

        $this->assertSame('0b9f3c7e-5d1a-4c2b-9e8f-7a6b5c4d3e2f', $generation->uuid);
    }
}
