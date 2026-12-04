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
 * Validiert die erneute Bestätigung mit einem vorhandenen Authentifizierungscode.
 */
class SecurityConfirmationRequest extends FormRequest
{
    /**
     * Erlaubt die Prüfung; die Authentifizierung erfolgt im Controller und in der Route.
     *
     * @return bool Immer true.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Entfernt Trennzeichen, die TOTP und Recovery-Codes zusätzlich erlauben.
     */
    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        if (is_string($code)) {
            $this->merge(['code' => str_replace([' ', '-'], '', $code)]);
        }
    }

    /**
     * Legt die erlaubten Formal für den einmaligen Code fest.
     *
     * @return array<string, list<string>> Validierungsregeln.
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9]+$/'],
        ];
    }
}
