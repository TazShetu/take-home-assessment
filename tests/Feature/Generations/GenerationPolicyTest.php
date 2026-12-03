<?php

namespace Tests\Feature\Generations;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_only_view_their_own_generations()
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $generation = Generation::factory()->for($owner)->create();

        $this->assertTrue($owner->can('view', $generation));
        $this->assertFalse($otherUser->can('view', $generation));
    }

    public function test_nobody_can_view_a_generation_whose_owner_was_deleted()
    {
        $user = User::factory()->create();
        $generation = Generation::factory()->create(['user_id' => null]);

        $this->assertFalse($user->can('view', $generation));
    }
}
