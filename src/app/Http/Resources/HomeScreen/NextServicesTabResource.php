<?php

namespace App\Http\Resources\HomeScreen;

use App\Http\Resources\Calendar\CalendarServiceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ressource für den Startbildschirm-Reiter "Nächste Gottesdienste".
 *
 * Wandelt die Gottesdienste des Reiters in CalendarServiceResource um und lässt
 * alle übrigen Reiterdaten unverändert durch.
 */
class NextServicesTabResource extends JsonResource
{
    /**
     * Initialisiert die Ressource mit den Reiterdaten.
     *
     * @param  mixed  $resource  Reiterdaten einschließlich des Schlüssels services.
     */
    public function __construct($resource)
    {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;
        $data['services'] = CalendarServiceResource::collection($data['services']);

        return $data;
    }
}
