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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Http\Controllers;

use App\Reports\AbstractEmbedReport;
use App\Reports\AbstractReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stellt die registrierten Berichte und Ausgabeformate bereit.
 *
 * Liefert die Berichtsübersicht, Konfigurationsseiten und eingebettete
 * Berichte als Inertia- bzw. Blade-Antworten. Nur der eingebettete Bericht
 * ist ohne Anmeldung erreichbar.
 */
class ReportsController extends Controller
{
    /**
     * Schützt alle Endpunkte außer embed mit der Auth-Middleware.
     *
     * Eingebettete Berichte bleiben öffentlich erreichbar, damit sie in
     * externen Seiten angezeigt werden können.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth', ['except' => ['embed']]);
    }

    /**
     * @return Response
     */
    public function list()
    {
        $reports = collect();
        foreach (glob(app_path('Reports').'/*Report.php') ?: [] as $file) {
            if (substr(pathinfo($file, PATHINFO_FILENAME), 0, 8) !== 'Abstract') {
                $reportClass = 'App\\Reports\\'.pathinfo($file, PATHINFO_FILENAME);
                if (class_exists($reportClass)) {
                    /** @var AbstractReport $report */
                    $report = new $reportClass;
                    if ($report->isActive()) {
                        $reports->push([
                            'title' => $report->title,
                            'key' => $report->getKey(),
                            'icon' => $report->icon,
                            'description' => $report->description,
                            'group' => $report->group,
                            'inertia' => $report->isInertia(),
                        ]);
                    }
                }
            }
        }
        $reports = $reports
            ->sortBy(['group', 'title'])->groupBy('group');

        return Inertia::render('Reports/Index', compact('reports'));
    }

    /**
     * @param  string  $report  Report key used to resolve the report class.
     * @return \Illuminate\Contracts\View\View
     */
    public function setup($report)
    {
        return $this->resolveReport($report)->setup();
    }

    /**
     * Führt den gewählten Bericht aus und gibt dessen Antwort zurück.
     *
     * Je nach Bericht ist das Ergebnis eine Zeichenkette oder ein Response-Objekt,
     * zum Beispiel ein Datei-Download oder eine Weiterleitung.
     *
     * @param  Request  $request  Aktuelle Anfrage mit den Berichtsparametern.
     * @param  string  $report  Report key used to resolve the report class.
     * @return mixed Antwort des Berichts.
     */
    public function render(Request $request, $report)
    {
        return $this->resolveReport($report)->render($request);
    }

    /**
     * @param  string  $report  Report key used to resolve the report class.
     * @param  string  $step  Step method name to call on the report.
     * @return RedirectResponse
     */
    public function step(Request $request, $report, $step)
    {
        $reportInstance = $this->resolveReport($report);
        abort_unless(
            preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $step) === 1
            && ! in_array($step, ['setup', 'render', 'embed', 'isActive', 'renderView', 'renderSetupView'], true)
            && method_exists($reportInstance, $step),
            404
        );

        /** @var RedirectResponse $response */
        $response = $reportInstance->$step($request);

        return $response;
    }

    /**
     * Render the embed view for the report selected by the given key.
     *
     * @param  Request  $request  Request
     * @param  string  $report  Report key used to resolve the embed report class.
     * @return mixed
     */
    public function embed(Request $request, $report)
    {
        $reportInstance = $this->resolveReport($report, true);
        abort_unless(method_exists($reportInstance, 'embed'), 404);

        return $reportInstance->embed($request);
    }

    /**
     * @param  string  $report  Report name.
     * @param  bool  $allowPublicEmbed  Whether public embedding is allowed.
     */
    protected function resolveReport(string $report, bool $allowPublicEmbed = false): AbstractReport
    {
        $reportClass = 'App\\Reports\\'.ucfirst($report).'Report';
        abort_unless(class_exists($reportClass), 404);

        /** @var AbstractReport $reportInstance */
        $reportInstance = new $reportClass;

        if ($allowPublicEmbed) {
            abort_unless($reportInstance instanceof AbstractEmbedReport, 404);

            return $reportInstance;
        }

        abort_unless($reportInstance->isActive(), 403);

        return $reportInstance;
    }
}
