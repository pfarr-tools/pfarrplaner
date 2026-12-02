<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form-Request für das Aktualisieren eines benutzerdefinierten Werbekanals.
 *
 * Ungenutztes Scaffolding-Gerüst: authorize() lehnt jede Anfrage ab und
 * rules() liefert keine Validierungsregeln.
 */
class UpdateCustomAdChannelRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //
        ];
    }
}
