<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasskeyDiagnosticRequest;
use App\Models\People\User;
use App\Services\SessionRegistryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Symfony\Component\HttpFoundation\Response;

/** Handles authenticated passkey enrollment, renaming, and revocation. */
class PasskeyManagementController extends Controller
{
    /** List credentials using a safe representation that omits key material. */
    public function index(Request $request): JsonResponse
    {
        $passkeys = $this->authenticatedUser($request)->passkeys()->latest()->get()
            ->map(static fn (Passkey $passkey): array => [
                'id' => $passkey->getKey(),
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'createdAt' => $passkey->created_at?->toIso8601String(),
                'lastUsedAt' => $passkey->last_used_at?->toIso8601String(),
            ])
            ->all();

        return response()->json(['passkeys' => $passkeys]);
    }

    /** Return account-specific registration options for the authenticated user. */
    public function options(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $options = $generate($user);
        $issuedAt = (int) now()->timestamp;
        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));
        $request->session()->put('passkey.registration.challenge', [
            'purpose' => 'registration',
            'issued_at' => $issuedAt,
            'expires_at' => $issuedAt + 60,
        ]);

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }

    /**
     * Verify and store a new credential using the package's WebAuthn validator.
     *
     * @param  PasskeyRegistrationRequest  $request  Validierte Registrierungsanfrage.
     * @param  StorePasskey  $store  Paketdienst zum Speichern des Passkeys.
     * @param  SessionRegistryService  $sessions  Registry zum Widerruf fremder Sitzungen.
     * @return JsonResponse Neuer Passkey ohne Schlüsselmaterial.
     */
    public function store(
        PasskeyRegistrationRequest $request,
        StorePasskey $store,
        SessionRegistryService $sessions,
    ): JsonResponse {
        $user = $this->authenticatedUser($request);
        /** @var string $validatedName */
        $validatedName = $request->validated('name');
        $name = trim($validatedName);

        $conflict = $this->nameConflict($user, $name);
        if ($conflict !== null) {
            return $conflict;
        }

        $challenge = $request->session()->pull('passkey.registration.challenge');
        if (! is_array($challenge) || ($challenge['purpose'] ?? null) !== 'registration') {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Passkey-Einrichtung abgelaufen. Bitte erneut versuchen.');
        }

        try {
            $passkey = $store(
                $user,
                $name,
                $request->credential(),
                $request->registrationOptions(),
            );
        } catch (ValidationException) {
            return response()->json(['message' => 'Passkey konnte nicht eingerichtet werden. Bitte erneut versuchen.'], 422);
        }

        $sessions->terminateOtherSessions($request, $user);

        return response()->json([
            'id' => $passkey->getKey(),
            'name' => $passkey->name,
        ], Response::HTTP_CREATED);
    }

    /**
     * Record allowlisted browser diagnostics without credential data or raw error messages.
     *
     * @param  PasskeyDiagnosticRequest  $request  Validated categorical diagnostic fields.
     * @return Response Empty response acknowledging receipt.
     */
    public function diagnostics(PasskeyDiagnosticRequest $request): Response
    {
        Log::notice('Passkey registration client failure', $request->validated());

        return response()->noContent();
    }

    /**
     * Rename an owned passkey without exposing its credential material.
     *
     * @param  Request  $request  Aktuelle Anfrage mit dem neuen Anzeigenamen.
     * @param  Passkey  $passkey  Umzubenennender Passkey.
     * @return JsonResponse Umbenannter Passkey oder Namenskonflikt.
     */
    public function rename(Request $request, Passkey $passkey): JsonResponse
    {
        $this->authorizeOwnedPasskey($request, $passkey);
        /** @var array{name: string} $validated */
        $validated = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = trim($validated['name']);

        $conflict = $this->nameConflict($this->authenticatedUser($request), $name, $passkey);
        if ($conflict !== null) {
            return $conflict;
        }

        $passkey->update(['name' => $name]);

        return response()->json(['id' => $passkey->getKey(), 'name' => $passkey->name]);
    }

    /**
     * Revoke an owned passkey and every other session of the account.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @param  Passkey  $passkey  Zu widerrufender Passkey.
     * @param  SessionRegistryService  $sessions  Registry zum Widerruf fremder Sitzungen.
     * @return Response Leere Antwort.
     */
    public function destroy(Request $request, Passkey $passkey, SessionRegistryService $sessions): Response
    {
        $user = $this->authenticatedUser($request);
        $this->authorizeOwnedPasskey($request, $passkey);
        $passkey->delete();
        $sessions->terminateOtherSessions($request, $user);

        return response()->noContent();
    }

    /**
     * Find a name conflict with another credential of the same account.
     *
     * Names are compared after trimming and case folding so that visually
     * indistinguishable labels cannot be registered twice. Ownership must be
     * checked by the caller before this method is used for a rename.
     *
     * @param  User  $user  Konto, dem die Passkeys gehören.
     * @param  string  $name  Vorgeschlagener, bereits getrimmter Anzeigename.
     * @param  Passkey|null  $except  Passkey, der seinen eigenen Namen behalten darf.
     * @return JsonResponse|null Fehlerantwort bei einem Konflikt, sonst null.
     */
    private function nameConflict(User $user, string $name, ?Passkey $except = null): ?JsonResponse
    {
        $query = $user->passkeys()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)]);

        if ($except !== null) {
            $query->whereKeyNot($except->getKey());
        }

        return $query->exists() ? $this->duplicateNameResponse() : null;
    }

    /**
     * Build the structured validation error for an already used display name.
     *
     * @return JsonResponse Fehlerantwort mit maschinenlesbarem Konfliktcode.
     */
    private function duplicateNameResponse(): JsonResponse
    {
        $message = 'Dieser Gerätename wird bereits für einen Passkey verwendet. Bitte wähle einen anderen Namen.';

        return response()->json([
            'message' => $message,
            'code' => 'passkey_name_taken',
            'errors' => ['name' => [$message]],
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** Resolve the authenticated application user. */
    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }

    /** Hide whether a foreign credential exists while enforcing ownership. */
    private function authorizeOwnedPasskey(Request $request, Passkey $passkey): void
    {
        $user = $this->authenticatedUser($request);
        /** @var int|string|null $passkeyUserId */
        $passkeyUserId = $passkey->user_id;
        /** @var int|string|null $userId */
        $userId = $user->getKey();
        abort_unless((string) $passkeyUserId === (string) $userId, Response::HTTP_NOT_FOUND);
    }
}
