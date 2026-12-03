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
        $challenge = $request->session()->pull('passkey.registration.challenge');
        if (! is_array($challenge) || ($challenge['purpose'] ?? null) !== 'registration') {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Passkey-Einrichtung abgelaufen. Bitte erneut versuchen.');
        }

        /** @var string $name */
        $name = $request->validated('name');

        try {
            $passkey = $store(
                $this->authenticatedUser($request),
                $name,
                $request->credential(),
                $request->registrationOptions(),
            );
        } catch (ValidationException) {
            return response()->json(['message' => 'Passkey konnte nicht eingerichtet werden. Bitte erneut versuchen.'], 422);
        }

        $sessions->terminateOtherSessions($request, $this->authenticatedUser($request));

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

    /** Rename an owned passkey without exposing its credential material. */
    public function rename(Request $request, Passkey $passkey): JsonResponse
    {
        $this->authorizeOwnedPasskey($request, $passkey);
        /** @var array{name: string} $validated */
        $validated = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $passkey->update(['name' => $validated['name']]);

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
