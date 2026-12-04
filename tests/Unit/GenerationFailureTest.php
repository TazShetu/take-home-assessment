<?php

namespace Tests\Unit;

use App\Enums\GenerationFailure;
use Tests\TestCase;

class GenerationFailureTest extends TestCase
{
    public function test_every_failure_message_says_not_charged()
    {
        foreach (GenerationFailure::cases() as $failure) {
            $this->assertStringEndsWith('You were not charged.', $failure->message(), $failure->value);
        }

        $this->assertStringEndsWith('You were not charged.', GenerationFailure::DEFAULT_MESSAGE);
    }

    public function test_stored_codes_find_their_message()
    {
        $this->assertSame(
            "Blocked by Pixelforge's content policy. Try a different prompt. You were not charged.",
            GenerationFailure::messageFor('content_policy_violation'),
        );
    }

    public function test_unknown_or_missing_codes_get_the_default_message()
    {
        $this->assertSame(GenerationFailure::DEFAULT_MESSAGE, GenerationFailure::messageFor('idempotency_key_reused'));
        $this->assertSame(GenerationFailure::DEFAULT_MESSAGE, GenerationFailure::messageFor(null));
    }

    public function test_api_key_problems_are_not_explained_to_users()
    {
        $this->assertSame(GenerationFailure::DEFAULT_MESSAGE, GenerationFailure::InvalidApiKey->message());
    }
}
