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

namespace App\Actions\Funeral;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Funeral\DeletesFunerals;
use App\Events\Models\Funeral\DeletedFuneral;
use App\Models\People\User;
use App\Models\Rites\Funeral;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Bestattung und merkt sich die passende Weiterleitung.
 *
 * Die Löschberechtigung wird geprüft, die Zielroute aus dem zugehörigen
 * Gottesdienst abgeleitet und ein DeletedFuneral-Ereignis ausgelöst.
 */
class DeleteFuneral extends AbstractDeleteAction implements DeletesFunerals
{
    protected string $redirectUrl = '';

    /**
     * Gibt die gemerkte Zielroute oder die Startseite zurück.
     *
     * Die gemerkte Route verweist auf den Gottesdienst, zu dem die gelöschte
     * Bestattung gehörte.
     */
    public function redirectTo(): string
    {
        return $this->redirectUrl ?: route('home');
    }

    /**
     * Löscht die Bestattung nach der Autorisierung und legt die Zielroute fest.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  Funeral  $funeral  Zu löschende Bestattung.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, Funeral $funeral): ?bool
    {
        Gate::forUser($user)->authorize('delete', $funeral);

        $redirect = $funeral->service !== null
            ? route('service.edit', ['service' => $this->getServiceSlug($funeral->service), 'tab' => 'rites'])
            : route('home');
        $result = $this->transaction(static fn (): ?bool => $funeral->delete());
        $this->redirectUrl = $redirect;

        DeletedFuneral::dispatch($user, $funeral);
        $this->messages = ['success' => 'Die Bestattung wurde gelöscht.'];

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
