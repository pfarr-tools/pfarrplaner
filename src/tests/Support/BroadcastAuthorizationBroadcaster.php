<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Support;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\Broadcasters\UsePusherChannelConventions;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Deterministischer Broadcaster für Feature-Tests.
 *
 * Der Standard-Null-Broadcaster lässt jede Kanalautorisierung durch und antwortet
 * mit einer leeren 200. Dieser Broadcaster prüft dagegen die über
 * Broadcast::channel() registrierten Callbacks und verweigert nicht erlaubte
 * Kanäle mit 403. Broadcasts werden verworfen, damit Tests keinen externen
 * Pusher- oder Soketi-Server benötigen und unabhängig von einer lokalen .env sind.
 */
class BroadcastAuthorizationBroadcaster extends Broadcaster
{
    use UsePusherChannelConventions;

    /**
     * Authentifiziert eine Kanalanfrage anhand der registrierten Channel-Callbacks.
     *
     * @param  Request  $request  Eingehende Autorisierungsanfrage.
     * @return mixed Antwort der Autorisierung.
     *
     * @throws AccessDeniedHttpException Wenn der Kanal nicht erlaubt ist.
     */
    public function auth($request)
    {
        if (! is_string($request->channel_name)) {
            throw new AccessDeniedHttpException;
        }

        $channelName = $this->normalizeChannelName($request->channel_name);

        if ($request->channel_name === ''
            || ($this->isGuardedChannel($request->channel_name)
                && $this->retrieveUser($request, $channelName) === null)) {
            throw new AccessDeniedHttpException;
        }

        return parent::verifyUserCanAccessChannel($request, $channelName);
    }

    /**
     * Liefert eine gültige, lokal erzeugte Autorisierungsantwort.
     *
     * @param  Request  $request  Eingehende Autorisierungsanfrage.
     * @param  mixed  $result  Ergebnis des Channel-Callbacks.
     * @return array{auth: string} Im Test gültige Autorisierungsantwort.
     */
    public function validAuthenticationResponse($request, $result)
    {
        return ['auth' => 'testing-auth-signature'];
    }

    /**
     * Verwirft Broadcasts, statt sie an einen externen Server zu senden.
     *
     * @param  array<int, string>  $channels  Zielkanäle.
     * @param  mixed  $event  Zu sendendes Ereignis.
     * @param  array<string, mixed>  $payload  Nutzdaten des Ereignisses.
     * @return void
     */
    public function broadcast(array $channels, $event, array $payload = [])
    {
        // In Tests werden keine externen Dienste angesprochen.
    }
}
