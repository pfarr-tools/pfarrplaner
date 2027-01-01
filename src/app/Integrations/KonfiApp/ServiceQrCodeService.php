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

namespace App\Integrations\KonfiApp;

use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Erzeugt den KonfiApp-QR-Code eines Gottesdienstes außerhalb des Modells
 * nachträglich, wenn er noch nicht gespeichert wurde.
 */
class ServiceQrCodeService
{
    /**
     * Liefert einen vorhandenen KonfiApp-Ereignis-QR-Code oder erzeugt ihn bei Bedarf.
     */
    public function ensureKonfiAppQrCode(Service $service, ?string $value = null): ?string
    {
        $value ??= $this->rawOriginalString($service, 'konfiapp_event_qr');
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $eventType = $this->rawOriginalString($service, 'konfiapp_event_type');
        if ($eventType === null || $eventType === '') {
            return $value;
        }

        $city = $service->relationLoaded('city') ? $service->getRelation('city') : $service->city()->first();
        if (! $city instanceof City || ! KonfiAppIntegration::isActive($city)) {
            return $value;
        }

        try {
            $updated = KonfiAppIntegration::get($city)->addQRCodeToService($service);
            $value = $this->rawOriginalString($updated, 'konfiapp_event_qr');
            if (is_string($value) && $value !== '') {
                $service->setAttribute('konfiapp_event_qr', $value);
            }
        } catch (Throwable $exception) {
            Log::warning('KonfiApp: QR-Code konnte bei Zugriff nicht erzeugt werden.', [
                'service' => $service->id,
                'eventType' => $eventType,
                'message' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);
        }

        return $value;
    }

    /**
     * Liest ein unverändertes Zeichenkettenattribut des Dienstes.
     */
    private function rawOriginalString(Service $service, string $attribute): ?string
    {
        $value = $service->getRawOriginal($attribute);

        return is_string($value) ? $value : null;
    }
}
