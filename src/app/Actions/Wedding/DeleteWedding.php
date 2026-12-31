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

use App\Actions\AbstractDeleteAction;
use App\Contracts\Wedding\DeletesWeddings;
use App\Events\Models\Wedding\DeletedWedding;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Trauung und merkt sich die passende Weiterleitung.
 *
 * Die Löschberechtigung wird geprüft, die Zielroute aus dem zugehörigen
 * Gottesdienst abgeleitet und ein DeletedWedding-Ereignis ausgelöst.
 */
class DeleteWedding extends AbstractDeleteAction implements DeletesWeddings
{
    protected string $redirectUrl = '';

    /**
     * Gibt die gemerkte Zielroute oder die Startseite zurück.
     *
     * Die gemerkte Route verweist auf den Gottesdienst, zu dem die gelöschte
     * Trauung gehörte.
     */
    public function redirectTo(): string
    {
        return $this->redirectUrl ?: route('home');
    }

    /**
     * Löscht die Trauung nach der Autorisierung und legt die Zielroute fest.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  Wedding  $wedding  Zu löschende Trauung.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, Wedding $wedding): ?bool
    {
        Gate::forUser($user)->authorize('delete', $wedding);

        $redirect = $wedding->service !== null
            ? route('service.edit', ['service' => $this->getServiceSlug($wedding->service), 'tab' => 'rites'])
            : route('home');
        $result = $this->transaction(static fn (): ?bool => $wedding->delete());
        $this->redirectUrl = $redirect;

        DeletedWedding::dispatch($user, $wedding);
        $this->messages = ['success' => 'Die Trauung wurde gelöscht.'];

        return $result;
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
