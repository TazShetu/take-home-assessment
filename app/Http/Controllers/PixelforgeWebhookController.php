<?php

namespace App\Http\Controllers;

use App\Actions\Generations\RecordPixelforgeEvent;
use App\Support\PixelforgeSignature;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Receives Pixelforge's webhook events. The route is outside the web group
 * (no session, no CSRF token): the signature proves who sent the request.
 */
class PixelforgeWebhookController extends Controller
{
    public function __construct(
        #[Config('pixelforge.webhook_secret')] private ?string $webhookSecret,
        #[Config('pixelforge.webhook_tolerance_seconds')] private int $toleranceSeconds,
    ) {
        //
    }

    /**
     * Verify, record and apply one event, then answer 204.
     *
     * Any answer other than 2xx makes Pixelforge deliver the event again later.
     */
    public function __invoke(Request $request, RecordPixelforgeEvent $recordEvent): Response
    {
        // The signature covers the exact bytes sent, so check it before decoding.
        $rawBody = $request->getContent();

        $isSignedByPixelforge = PixelforgeSignature::verify(
            rawBody: $rawBody,
            header: $request->header('Pixelforge-Signature'),
            secret: $this->webhookSecret,
            now: now()->getTimestamp(),
            toleranceSeconds: $this->toleranceSeconds,
        );

        if (! $isSignedByPixelforge) {
            Log::warning('Rejected a webhook without a valid Pixelforge signature.', [
                'event_id' => $request->header('Pixelforge-Event-Id'),
                'webhook_secret_is_set' => filled($this->webhookSecret),
            ]);

            abort(400, 'Invalid signature.');
        }

        $event = json_decode($rawBody, associative: true);

        if (! is_array($event)) {
            Log::warning('Rejected a signed Pixelforge webhook whose body is not JSON.', [
                'event_id' => $request->header('Pixelforge-Event-Id'),
            ]);

            abort(400, 'The body is not JSON.');
        }

        // The body is the event's source of truth. The headers name the event
        // too, which covers a dashboard test event whose body is undocumented.
        $eventId = $event['id'] ?? $request->header('Pixelforge-Event-Id');
        $type = $event['type'] ?? $request->header('Pixelforge-Event-Type');

        if (! is_string($eventId) || $eventId === '' || ! is_string($type) || $type === '') {
            Log::warning('Rejected a signed Pixelforge webhook without an event id or type.');

            abort(400, 'The event has no id or type.');
        }

        $recordEvent->handle($eventId, $type, $event, $this->deliveryAttempt($request));

        return response()->noContent();
    }

    /**
     * Pixelforge counts every delivery of an event, starting at 1.
     */
    private function deliveryAttempt(Request $request): ?int
    {
        $attempt = $request->header('Pixelforge-Delivery-Attempt');

        return is_string($attempt) && ctype_digit($attempt) ? (int) $attempt : null;
    }
}
