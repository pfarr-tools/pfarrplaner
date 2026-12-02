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

namespace App\Liturgy\LiturgySheets;

use App\Documents\Word\DefaultFoldedBooklet;
use App\Documents\Word\DefaultWordDocument;
use App\Models\Liturgy\Item;
use App\Models\Service;
use App\Services\NameService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpWord\Shared\Html;

/**
 * Erzeugt eine Erinnerungsbroschüre zur Trauerfeier mit Namen, Daten und Predigttext.
 *
 * Das Blatt ist nur für berechtigte Benutzer verfügbar und erzeugt ein Word-Dokument.
 */
class FuneralSermonTextLiturgySheet extends AbstractLiturgySheet
{
    protected $title = 'Erinnerung an die Trauerfeier';

    protected $icon = 'fa fa-file-word';

    /** @var Service */
    protected $service = null;

    protected $extension = 'docx';

    protected $privileged = true;

    /**
     * Initialisiert das Blatt und lädt die Konfiguration des angemeldeten Benutzers.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Erzeugt die Erinnerungsbroschüre als Word-Dokument und sendet sie an den Browser.
     *
     * Ohne zugehörige Bestattung wird die Ausgabe abgebrochen.
     *
     * @param  Service  $service  Gottesdienst der Trauerfeier
     * @return mixed Antwort mit dem erzeugten Dokument oder null ohne Bestattung
     */
    public function render(Service $service)
    {
        $this->service = $service;
        if (count($service->funerals) === 0) {
            return;
        }

        $doc = new DefaultFoldedBooklet;
        $this->setProperties($doc);

        /** @var Collection<int, string> $names */
        $names = collect();

        // title page
        $doc->getSection()->addTextBreak(5);
        $doc->getSection()->addText('Zur Erinnerung an', ['size' => 16], ['align' => 'center']);
        $doc->getSection()->addTextBreak(1);
        foreach ($service->funerals as $funeral) {
            $buriedName = $funeral->buried_name;
            /** @var string $name */
            $name = NameService::fromName(is_string($buriedName) ? $buriedName : '')->format(NameService::FIRST_LAST);
            $names->push($name);
            $doc->getSection()->addText($name, ['size' => 24], ['align' => 'center']);
            $doc->getSection()->addText(
                ($funeral->dob?->format('d.m.Y') ?? '').' - '.($funeral->dod?->format('d.m.Y') ?? ''),
                ['size' => 12],
                ['align' => 'center']
            );
        }
        $doc->getSection()->addTextBreak(4);
        $doc->getSection()->addText(
            'Trauerfeier am '.($service->date?->format('d.m.Y') ?? ''),
            ['size' => 12],
            ['align' => 'center']
        );
        $doc->getSection()->addText(
            $service->locationText(),
            ['size' => 12],
            ['align' => 'center']
        );

        $doc->getSection()->addPageBreak();

        // heading
        if ($this->service->sermon !== null) {
            $doc->getSection()->addTitle($this->service->sermon->title, 1);
            if ($this->service->sermon->subtitle !== null && $this->service->sermon->subtitle !== '') {
                $doc->getSection()->addTitle($this->service->sermon->subtitle, 2);
            }
            $doc->getSection()->addTextBreak();
        }

        foreach ($service->liturgyBlocks as $block) {
            foreach ($block->items as $item) {
                if ($item->data_type == 'sermon') {
                    $this->renderSermonItem($doc, $item);
                }
            }
        }

        $doc->getSection()->addPageBreak();
        $doc->getSection()->addText('Sehr geehrte Angehörige,');
        $doc->getSection()->addText(
            'Es war '
            .($service->pastors->count() == 1 ? 'mir' : 'uns')
            .' ein großes Vorrecht, Sie beim Abschied von '
            .$names->join(', ', ' und ')
            .' begleiten zu dürfen. Gerne '
            .($service->pastors->count() == 1 ? 'bin ich' : 'sind wir')
            .' auch weiterhin für Sie da. Nehmen Sie dazu jederzeit Kontakt mit '
            .($service->pastors->count() == 1 ? 'mir' : 'uns')
            .' auf.'
        );
        $doc->getSection()->addText('Bleiben Sie behütet!');
        $doc->getSection()->addTextBreak(2);
        $pastorNames = $service->pastors->pluck('name')->join(', ', ' und ');
        $doc->getSection()->addText(is_string($pastorNames) ? $pastorNames : '');
        foreach ($service->pastors as $pastor) {
            $doc->getSection()->addTextBreak(1);
            $run = $doc->getSection()->addTextRun();
            $doc->renderParagraph(DefaultWordDocument::NORMAL, [
                [NameService::fromUser($pastor)->format(NameService::TITLE_FIRST_LAST), ['bold' => true], true],
                [$pastor->office !== null && $pastor->office !== '' ? $pastor->office : null, [], true],
                [$pastor->address !== null && $pastor->address !== '' ? $pastor->address : null, [], true],
                [$pastor->phone !== null && $pastor->phone !== '' ? 'Telefon '.$pastor->phone : null, [], true],
                [$pastor->email !== null && $pastor->email !== '' ? 'E-Mail '.$pastor->email : null, [], true],
            ]);
        }

        return $doc->sendToBrowser(
            $this->getFileName(
                $service,
                ($this->service->sermon !== null ? ' - Trauerfeier für '.$names->join(
                    ', ',
                    ' und '
                ) : '')
            )
        );
    }

    /**
     * Set the metadata of the generated Word document.
     *
     * @param  DefaultWordDocument  $doc  Document whose properties are set.
     */
    protected function setProperties(DefaultWordDocument $doc): void
    {
        $properties = $doc->getPhpWord()->getDocInfo();
        if ($properties === null) {
            return;
        }
        $user = Auth::user();
        $userName = $user?->fullName() ?? '';
        $properties->setCreator($userName);
        $properties->setCompany((string) ($user->office ?? ''));
        $properties->setTitle(
            ($this->service->date?->setTimeZone('Europe/Berlin')?->format('Ymd-Hi') ?? '')
            .' '.$this->getFileTitle()
        );
        $properties->setDescription($this->getFileTitle().' ('.$this->title.')');
        $properties->setCategory('Gottesdienste');
        $properties->setLastModifiedBy($userName);
        $properties->setSubject('Komplette Liturgie');
    }

    /**
     * Render the sermon text of a liturgy item into the document.
     *
     * @param  DefaultWordDocument  $doc  Document receiving the sermon text.
     * @param  Item  $item  Liturgy item identifying the sermon to render.
     */
    protected function renderSermonItem(DefaultWordDocument $doc, Item $item): void
    {
        if ($this->service->sermon === null) {
            $doc->renderNormalText('Für diesen Gottesdienst wurde noch keine Predigt angelegt.', ['italic' => true]);
        } else {
            if ($this->service->sermon->text === null || $this->service->sermon->text === '') {
                return;
            }
            $text = strtr($this->service->sermon->text, [
                '<h1>' => '<h3>',
                '</h1>' => '</h3>',
                '<h2>' => '<h4>',
                '</h2>' => '</h4>',
            ]);
            $dom = DefaultWordDocument::createDomDocumentFromHtml($text);
            $body = $dom->getElementsByTagName('body')->item(0);
            if ($body === null) {
                return;
            }
            $nodes = [];
            /** @var \DOMNode $node */
            foreach ($body->childNodes as $node) {
                if ($node->nodeName == 'blockquote') {
                    foreach (explode("\n\n", DefaultWordDocument::getTextWithBreaksFromDomNode($node)) as $paragraph) {
                        if (trim($paragraph) === '') {
                            continue;
                        }
                        $doc->renderText($paragraph, DefaultWordDocument::BLOCKQUOTE, ['size' => 10]);
                    }
                } else {
                    $section = $doc->getSection();
                    $html = (string) $dom->saveHTML($node);
                    Html::addHtml($section, '<body>'.str_replace('<br>', '<br />', $html).'</body>');
                }
                $nodes[] = $node->nodeName.' -> '.($node->nodeValue ?? '');
            }
        }
    }
}
