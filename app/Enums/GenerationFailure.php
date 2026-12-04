<?php

namespace App\Enums;

/**
 * Why a generation failed, and what we tell the user about it.
 *
 * Each generation stores the error code and Pixelforge's own message (for
 * us). The page shows the message below instead, so all user-facing wording
 * lives here and every failure says the user was not charged.
 */
enum GenerationFailure: string
{
    case ContentPolicyViolation = 'content_policy_violation';
    case ProviderUnavailable = 'provider_unavailable';
    case DailyLimitExceeded = 'daily_limit_exceeded';
    case InvalidApiKey = 'invalid_api_key';
    case ValidationFailed = 'validation_failed';
    case GenerationFailed = 'generation_failed';
    case InternalError = 'internal_error';

    /** For any code without a message of its own. */
    public const DEFAULT_MESSAGE = 'Something went wrong at Pixelforge. Please try again. You were not charged.';

    /**
     * The message for a stored error code. Unknown codes get the default.
     */
    public static function messageFor(?string $errorCode): string
    {
        return self::tryFrom((string) $errorCode)?->message() ?? self::DEFAULT_MESSAGE;
    }

    public function message(): string
    {
        return match ($this) {
            self::ContentPolicyViolation => "Blocked by Pixelforge's content policy. Try a different prompt. You were not charged.",
            self::ProviderUnavailable => 'Pixelforge is busy. Please try again in a few minutes. You were not charged.',
            self::DailyLimitExceeded => "Pixelforge's daily limit is reached. It resets at 00:00 UTC. You were not charged.",
            // A problem with our own setup, so the user gets the general message.
            self::InvalidApiKey => self::DEFAULT_MESSAGE,
            self::ValidationFailed => 'Pixelforge did not accept this request. Please change it and try again. You were not charged.',
            self::GenerationFailed => 'Pixelforge could not create this image. Try again or change the prompt. You were not charged.',
            self::InternalError => 'Pixelforge had an internal error. Please try again. You were not charged.',
        };
    }
}
