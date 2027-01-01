<?php

namespace App\HomeScreen\Tabs;

use App\Http\Resources\HomeScreen\PredicantServicesTabResource;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Home screen tab for services by predicant. */
class PredicantServicesHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Offene Gottesdienste';

    protected $description = 'Zeigt Gottesdienste mit Bedarf an Prädikant:innen';

    /**
     * @var Builder<Service>
     */
    protected $query = null;

    /**
     * Setzt die Konfiguration und baut die Abfrage offener Gottesdienste auf.
     *
     * @param  array<string, mixed>  $config  Konfiguration des Reiters.
     * @return void
     */
    public function __construct($config = [])
    {
        $this->setDefaultConfig($config, ['cities' => []]);
        parent::__construct($config);
        $this->query = $this->buildQuery();
    }

    /**
     * Prüft, ob der Reiter für den Benutzer verfügbar ist.
     *
     * Verfügbar ist er für Prädikant:innen, Gottesdienstbearbeiter:innen und
     * Pfarrer:innen. Ohne übergebenen Benutzer wird der angemeldete verwendet.
     *
     * @param  User|null  $user  Benutzer oder null für den angemeldeten Benutzer.
     * @return bool true bei einer der genannten Rollen.
     */
    public function isAvailable(?User $user = null): bool
    {
        $user ??= Auth::user();
        if ($user === null) {
            return false;
        }

        return $user->hasAnyRole([
            RoleService::ROLE_PREDICANT,
            RoleService::ROLE_WORSHIP_EDITOR,
            RoleService::ROLE_PASTOR,
        ]);
    }

    /**
     * Liefert die Anzahl der offenen Gottesdienste im Reiter.
     *
     * @return int Anzahl der Vorkommnisse der vorbereiteten Abfrage.
     */
    public function getCount(): int
    {
        return $this->query->count();
    }

    /**
     * Ergänzt die View-Daten um die offenen Gottesdienste.
     *
     * @param  array<string, mixed>  $data  Zusätzliche View-Daten.
     * @return mixed Gerenderte Reiterinhalte.
     */
    public function getContent($data = [])
    {
        $data['services'] = $this->query->get();

        return parent::getContent($data);
    }

    /**
     * Ergänzt die Reiterdaten um Gottesdienste, Anzahl und sichtbare Gemeinden.
     *
     * Das Ergebnis wird in eine PredicantServicesTabResource verpackt.
     *
     * @param  array<string, mixed>  $data  Zusätzliche Reiterdaten.
     * @return PredicantServicesTabResource Ressource mit den Reiterdaten.
     */
    public function toArray($data = [])
    {
        $data['services'] = $this->query->get();
        $data['count'] = count($data['services']);
        $data['cities'] = $this->user()->visibleCities()->get();

        return new PredicantServicesTabResource(parent::toArray($data));
    }

    /**
     * Build the query
     *
     * @return Builder<Service>
     */
    public function buildQuery()
    {
        $visibleCityIds = $this->user()->visibleCities()->pluck('cities.id');
        $query = Service::with(['baptisms', 'weddings', 'funerals', 'location', 'city'])
            ->startingFrom(Carbon::now())
            ->where('need_predicant', true)
            ->whereDoesntHave('pastors')
            ->inCities($visibleCityIds)
            ->ordered();

        return $query;
    }
}
