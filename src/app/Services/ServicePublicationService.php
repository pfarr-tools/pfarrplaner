<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Architecture\ModuleRegistry;
use App\Models\Ads\AdConfig;
use App\Models\People\User;
use App\Models\Service;
use App\Publications\LegacyAdConfigBridge;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Synchronisiert Publikations- und Werbeeinstellungen eines Gottesdienstes.
 *
 * Die Veröffentlichung selbst erfolgt über die Publikationsadapter; dieser
 * Dienst verwaltet ausschließlich die Legacy-AdConfig-Zuordnung kompatibel
 * über die expliziten Modulverträge.
 */
class ServicePublicationService
{
    /**
     * Synchronisiert Werbeeinstellungen aus einem HTTP-Request.
     */
    public function syncFromRequest(Service $service, Request $request): void
    {
        if (! $request->has('ad_configs')) {
            return;
        }
        $adConfigs = $request->input('ad_configs');
        $user = $request->user();
        if (! is_array($adConfigs) || ! $user instanceof User) {
            return;
        }
        /** @var array<int|string, array{offset?: int|string|null, ad_text?: string|null}> $adConfigs */
        $this->sync($service, $user, $adConfigs);
    }

    /**
     * Synchronisiert Werbeeinstellungen aus HTTP-unabhängigen Daten.
     *
     * @param  array<int|string, array{offset?: int|string|null, ad_text?: string|null}>  $adConfigs  Werte nach Kanal.
     *
     * @throws ValidationException
     */
    public function sync(Service $service, User $user, array $adConfigs): void
    {
        /** @var array{ad_configs?: array<int|string, array{offset?: int|null, ad_text?: string|null}>} $data */
        $data = validator(['ad_configs' => $adConfigs], [
            'ad_configs.*.offset' => 'nullable|int|min:0',
            'ad_configs.*.ad_text' => 'nullable|string',
        ])->validate();
        foreach ($service->adConfigs()->get() as $adConfig) {
            if ($adConfig instanceof AdConfig) {
                $deleter = app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'delete'));
                $this->invoke($deleter, 'delete', $user, $adConfig);
            }
        }
        $validated = $data['ad_configs'] ?? [];
        foreach (($service->city?->getActiveAdChannels() ?? []) as $key => $channel) {
            if (isset($validated[$key])) {
                $offset = (int) ($validated[$key]['offset'] ?? 0);
                if ($offset > 0) {
                    $creator = app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'create'));
                    $this->invoke($creator, 'create', $user, $service, [
                        'service_id' => $service->id,
                        'slug' => $key,
                        'offset' => $offset,
                        'ad_text' => $validated[$key]['ad_text'] ?? '',
                    ]);
                }
            }
        }
    }

    /**
     * Aktualisiert die Publikations-Snapshots aller unterstützten Werbeeinstellungen eines Gottesdiensts.
     */
    public function refreshForService(Service $service, ?User $actor = null): int
    {
        return count(app(LegacyAdConfigBridge::class)->publishForService($service, $actor));
    }

    /**
     * Nimmt alle Publikationen der Werbeeinstellungen eines Gottesdiensts zurück.
     */
    public function withdrawForService(Service $service): int
    {
        return app(LegacyAdConfigBridge::class)->withdrawForService($service);
    }

    /**
     * Ruft eine Aktion des Modulvertrags mit geprüfter Methode auf.
     *
     * @param  mixed  $action  Aufgelöste Aktion.
     * @param  string  $method  Aktionsmethode.
     * @param  mixed  ...$arguments  Argumente der Methode.
     * @return mixed Rückgabe der Aktion.
     *
     * @throws LogicException Wenn Aktion oder Methode fehlen.
     */
    private function invoke(mixed $action, string $method, mixed ...$arguments): mixed
    {
        if (! is_object($action) || ! method_exists($action, $method)) {
            throw new LogicException('Publikationsaktion ist unvollständig: '.$method);
        }
        /** @var callable $callable */
        $callable = [$action, $method];

        return call_user_func_array($callable, $arguments);
    }
}
