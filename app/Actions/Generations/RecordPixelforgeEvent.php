<?php

namespace App\Actions\Generations;

use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\PixelforgeEventOutcome;
use App\Models\Generation;
use App\Models\PixelforgeWebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Records a verified Pixelforge webhook event and applies it to our generation.
 */
class RecordPixelforgeEvent
{
    /** Event types that carry a generation. Their data.object is the full generation. */
    private const GENERATION_EVENT_TYPES = [
        'generation.processing',
        'generation.succeeded',
        'generation.failed',
    ];

    public function __construct(private ApplyGenerationSnapshot $applySnapshot)
    {
        //
    }

    /**
     * Pixelforge delivers each event at least once, so the same event can
     * arrive twice. Only the first delivery does anything.
     *
     * Recording the event and applying it happen in one transaction. If
     * applying fails, the event is not recorded either, the endpoint returns
     * an error, and Pixelforge's retry is processed as a first delivery.
     *
     * @param  array<array-key, mixed>  $event  The decoded event body.
     */
    public function handle(string $eventId, string $type, array $event, ?int $deliveryAttempt): void
    {
        DB::transaction(function () use ($eventId, $type, $event, $deliveryAttempt) {
            // The unique event_id decides: when two deliveries race, only one
            // insert succeeds and the other sees a duplicate.
            $isFirstDelivery = PixelforgeWebhookEvent::query()->insertOrIgnore([
                'event_id' => $eventId,
                'type' => $type,
                'delivery_attempt' => $deliveryAttempt,
                'payload' => json_encode($event, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]) === 1;

            if (! $isFirstDelivery) {
                Log::info('Ignored a repeated Pixelforge webhook event.', [
                    'event_id' => $eventId,
                    'type' => $type,
                    'delivery_attempt' => $deliveryAttempt,
                ]);

                return;
            }

            $record = PixelforgeWebhookEvent::query()->where('event_id', $eventId)->firstOrFail();

            $record->outcome = match (true) {
                $type === 'ping' => PixelforgeEventOutcome::Ping,
                in_array($type, self::GENERATION_EVENT_TYPES, true) => $this->applyGenerationEvent($record, $event),
                default => $this->ignoreUnknownType($record),
            };

            $record->save();
        });
    }

    /**
     * @param  array<array-key, mixed>  $event
     */
    private function applyGenerationEvent(PixelforgeWebhookEvent $record, array $event): PixelforgeEventOutcome
    {
        $snapshot = GenerationSnapshot::fromArray($this->generationObject($event));
        $generation = $this->findGeneration($snapshot);

        $record->pixelforge_generation_id = $snapshot->id;
        $record->generation_id = $generation?->id;

        if ($generation === null) {
            Log::warning('A Pixelforge webhook event matched none of our generations.', [
                'event_id' => $record->event_id,
                'type' => $record->type,
                'pixelforge_id' => $snapshot->id,
            ]);

            return PixelforgeEventOutcome::Unmatched;
        }

        $changed = $this->applySnapshot->handle($generation, $snapshot, source: 'webhook');

        return $changed ? PixelforgeEventOutcome::Applied : PixelforgeEventOutcome::Stale;
    }

    /**
     * Find our generation by Pixelforge's id, or else by the UUID we sent as
     * metadata: a webhook can arrive before our POST request gets its response,
     * so we may not know Pixelforge's id yet.
     */
    private function findGeneration(GenerationSnapshot $snapshot): ?Generation
    {
        $generation = Generation::query()->where('pixelforge_id', $snapshot->id)->first();

        if ($generation !== null) {
            return $generation;
        }

        $uuid = $snapshot->appGenerationUuid();

        if ($uuid === null) {
            return null;
        }

        // A generation that already has a Pixelforge id belongs to that id only.
        return Generation::query()
            ->where('uuid', $uuid)
            ->whereNull('pixelforge_id')
            ->first();
    }

    private function ignoreUnknownType(PixelforgeWebhookEvent $record): PixelforgeEventOutcome
    {
        Log::info('Ignored a Pixelforge webhook event of an unknown type.', [
            'event_id' => $record->event_id,
            'type' => $record->type,
        ]);

        return PixelforgeEventOutcome::UnknownType;
    }

    /**
     * @param  array<array-key, mixed>  $event
     * @return array<array-key, mixed>
     */
    private function generationObject(array $event): array
    {
        $data = $event['data'] ?? null;
        $generation = is_array($data) ? ($data['object'] ?? null) : null;

        if (! is_array($generation)) {
            throw new UnexpectedValueException('A generation event must carry the generation in data.object.');
        }

        return $generation;
    }
}
