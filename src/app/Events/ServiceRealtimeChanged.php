<?php

namespace App\Events;

use App\Models\Service;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast a small invalidation message for a changed service.
 */
class ServiceRealtimeChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** Lifecycle change name. */
    public readonly string $change;

    /** Changed service identifier. */
    public readonly int $serviceId;

    /** Current city identifier. */
    public readonly ?int $cityId;

    /** Current local calendar date. */
    public readonly ?string $date;

    /** Previous city identifier. */
    public readonly ?int $oldCityId;

    /** Previous local calendar date. */
    public readonly ?string $oldDate;

    /** @var array<int, int> City identifiers receiving the invalidation. */
    private array $channelCityIds;

    /**
     * @param  string  $change  Lifecycle change name.
     * @param  Service  $service  Changed service.
     * @param  int|null  $oldCityId  Previous city identifier.
     * @param  string|null  $oldDate  Previous service date.
     */
    public function __construct(
        string $change,
        Service $service,
        ?int $oldCityId = null,
        ?string $oldDate = null
    ) {
        $this->change = $change;
        $serviceKey = $service->getKey();
        $this->serviceId = is_int($serviceKey) || is_string($serviceKey) ? (int) $serviceKey : 0;
        $this->cityId = $service->city_id !== null && $service->city_id !== 0 ? (int) $service->city_id : null;
        $this->date = $service->date?->copy()->setTimezone('Europe/Berlin')->toDateString();
        $this->oldCityId = $oldCityId;
        $this->oldDate = $oldDate;
        $cityIds = array_merge(
            [$this->cityId, $this->oldCityId],
            $service->relatedCities()->pluck('cities.id')->map(
                fn (mixed $id): int => is_int($id) || is_string($id) ? (int) $id : 0,
            )->all()
        );
        $this->channelCityIds = array_values(array_unique(array_filter(
            $cityIds,
            static fn (?int $id): bool => $id !== null && $id > 0,
        )));
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            static fn (int $cityId): PrivateChannel => new PrivateChannel('services.city.'.$cityId),
            $this->channelCityIds
        );
    }

    /** Return the public broadcast event name. */
    public function broadcastAs(): string
    {
        return 'service.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'change' => $this->change,
            'serviceId' => $this->serviceId,
            'cityId' => $this->cityId,
            'date' => $this->date,
            'oldCityId' => $this->oldCityId,
            'oldDate' => $this->oldDate,
        ];
    }
}
