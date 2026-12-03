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

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validiert die Kennung einer Sitzung, die beendet werden soll.
 */
class TerminateSessionRequest extends FormRequest
{
    /**
     * Erlaubt die Prüfung; die Berechtigung wird im Controller geprüft.
     *
     * @return bool Immer true.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Übernimmt die Sitzungskennung aus dem Routenparameter in die Validierung.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['session' => $this->route('session')]);
    }

    /**
     * Beschränkt die Kennung auf das Format serverseitig erzeugter Sitzungs-IDs.
     *
     * @return array<string, list<string>> Validierungsregeln.
     */
    public function rules(): array
    {
        return [
            'session' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{10,128}$/'],
        ];
    }
}
