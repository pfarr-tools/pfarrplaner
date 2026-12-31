<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Actions\Wedding;

use App\Actions\AbstractUpdateAction;
use App\Contracts\Wedding\UpdatesWeddings;
use App\Events\Models\Wedding\UpdatedWedding;
use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert eine Trauung und die Standardwerte ihres Gottesdienstes.
 *
 * Die Eingaben werden normalisiert und validiert, die Schreibrechte für den
 * Gottesdienst geprüft und anschließend ein ServiceUpdated- sowie ein
 * UpdatedWedding-Ereignis ausgelöst.
 */
class UpdateWedding extends AbstractUpdateAction implements UpdatesWeddings
{
    use NormalizesWeddingData;

    protected string $redirectUrl = '';

    /**
     * Gibt die gemerkte Zielroute oder die Startseite zurück.
     *
     * Bei einem zugeordneten Gottesdienst verweist die Route auf dessen
     * Bearbeitungsseite mit dem Reiter für Riten.
     */
    public function redirectTo(): string
    {
        return $this->redirectUrl ?: route('home');
    }

    /**
     * Aktualisiert die Hochzeit und die zugehörigen Dienste.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Wedding $wedding, array $input): Wedding
    {
        Gate::forUser($user)->authorize('update', $wedding);

        $input = $this->prepareInputForValidation(array_merge($wedding->only($wedding->getFillable()), $input));
        $serviceId = $input['service_id'] ?? null;
        $this->authorizeServiceWriteAccess($user, is_int($serviceId) || is_string($serviceId) ? $serviceId : null);
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, Wedding::$validationRules)->validateWithBag('updateWedding');

        $this->transaction(function () use ($wedding, $validated): void {
            $wedding->update($this->normalizeValidatedInput($validated));
            if ($wedding->service !== null) {
                $wedding->service->setDefaultOfferingValues();
                $wedding->service->save();
            }
        });
        if ($wedding->service !== null) {
            ServiceUpdated::dispatch($wedding->service, $wedding->service->participants);
            $this->redirectUrl = route('service.edit', ['service' => $this->getServiceSlug($wedding->service), 'tab' => 'rites']);
        } else {
            $this->redirectUrl = route('home');
        }

        UpdatedWedding::dispatch($user, $wedding);
        $this->messages = ['success' => 'Die Änderungen wurden gespeichert.'];

        return $wedding;
    }

    /**
     * Ermittelt den URL-Schlüssel des Gottesdienstes für die Zielroute.
     *
     * Fehlt ein vorhandener Schlüssel, wird er am Gottesdienst erzeugt und
     * damit dauerhaft gespeichert.
     *
     * @param  Service  $service  Gottesdienst, dessen Schlüssel benötigt wird.
     * @return string URL-Schlüssel des Gottesdienstes.
     */
    protected function getServiceSlug(Service $service): string
    {
        return $service->slug ?: $service->createSlug();
    }
}
