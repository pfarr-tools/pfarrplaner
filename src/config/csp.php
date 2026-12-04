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

/**
 * Minimale Quellen und Ausgabemodus der Content Security Policy.
 *
 * `enforce` schaltet den Header von `Content-Security-Policy-Report-Only` auf
 * `Content-Security-Policy` um und ist im Produktionsbetrieb standardmäßig
 * aktiv. Für den Rollback genügt `CSP_ENFORCE=false` in der Umgebung.
 * Der Platzhalter `{websocket}` wird in der Middleware durch die aus
 * PUSHER_SCHEME und SOKETI_PORT berechnete Browser-Origin des Soketi-Dienstes
 * ersetzt; `{nonce}` durch die pro Antwort erzeugte Inline-Nonce. `{vite}`
 * ergänzt die HTTP-Origin des Vite-Entwicklungsservers für Asset-Direktiven,
 * `{vite-hmr}` die zugehörige WebSocket-Origin für `connect-src`. Beide
 * Einträge entfallen, solange kein Hot-File vorhanden ist.
 *
 * Die Liste ist bewusst auf tatsächlich verwendete Quellen begrenzt; neue
 * Einträge bedürfen eines Nachweises im Quelleninventar des Sicherheitsaudits.
 */
return [
    'enforce' => env('CSP_ENFORCE', true),
    'report_uri' => '/csp-report',
    'sources' => [
        'default-src' => ["'self'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
        'frame-ancestors' => ["'self'"],
        'object-src' => ["'none'"],
        'script-src' => [
            "'self'",
            '{nonce}',
            'https://cdnjs.cloudflare.com',
            'https://cdn.datatables.net',
            'https://cdn.jsdelivr.net',
            'https://code.jquery.com',
            'https://maxcdn.bootstrapcdn.com',
            'https://use.fontawesome.com',
            'https://www.google.com',
            'https://www.gstatic.com',
        ],
        'style-src' => [
            "'self'",
            '{nonce}',
            '{vite}',
            // Gezielte Hashes für programmatische style-Zuweisungen aus den Vue-Bundles.
            "'unsafe-hashes'",
            "'sha256-47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU='",
            "'sha256-sMnrNOkoVkNBvpoq18Ot87FbATksaQfnCe0d5uGJH+Q='",
            "'sha256-m6H5YWnPy6QY8n/eA/Ma7c7bHqZeCSmzXPYuK1iyFqM='",
            "'sha256-ayyKroIacxqvmLIABAFnWB23Q5I52q/p/FL4/V+HW4c='",
            'https://cdnjs.cloudflare.com',
            'https://cdn.datatables.net',
            'https://cdn.jsdelivr.net',
            'https://code.ionicframework.com',
            'https://fonts.googleapis.com',
            'https://maxcdn.bootstrapcdn.com',
            'https://use.fontawesome.com',
        ],
        // Datengetriebene Inline-Styles Vue-Komponenten sind die einzige bewusste Ausnahme.
        'style-src-attr' => ["'unsafe-inline'"],
        'img-src' => [
            "'self'",
            'data:',
            'blob:',
            '{vite}',
            'https://backend.online-geplant.de',
            'https://cdn.pixabay.com',
            'https://wochenspruch.pfarr.tools',
            'https://www.kirchenjahr-evangelisch.de',
            'https://www.pfarrplaner.de',
        ],
        'font-src' => [
            "'self'",
            'data:',
            '{vite}',
            'https://cdnjs.cloudflare.com',
            'https://code.ionicframework.com',
            'https://fonts.gstatic.com',
            'https://maxcdn.bootstrapcdn.com',
            'https://use.fontawesome.com',
        ],
        'connect-src' => [
            "'self'",
            '{websocket}',
            '{vite-hmr}',
            'https://www.google.com',
        ],
        'frame-src' => [
            "'self'",
            'https://www.google.com',
            'https://www.gstatic.com',
            'https://www.youtube.com',
            'https://www.youtube-nocookie.com',
        ],
        // demo.pfarrplaner.de ist die im DemoBuilder gesetzte Aufzeichnungs-Origin.
        'media-src' => ["'self'", 'data:', 'blob:', 'https://demo.pfarrplaner.de'],
        'worker-src' => ["'self'", 'blob:'],
    ],
];
