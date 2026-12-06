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

use App\Documents\Word\DefaultA5WordDocument;
use App\Documents\Word\DefaultWordDocument;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Liturgy\ItemHelpers\FreetextItemHelper;
use App\Liturgy\ItemHelpers\PsalmItemHelper;
use App\Liturgy\ItemHelpers\ReadingItemHelper;
use App\Liturgy\ItemHelpers\SongItemHelper;
use App\Liturgy\Replacement\Replacement;
use App\Models\Liturgy\Item;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\QRService;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpWord\Element\Footer;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\Style\Tab;

/** Liturgy sheet rendering the complete liturgy text. */
class FullTextLiturgySheet extends AbstractLiturgySheet
{
    protected $title = 'Volltext';

    protected $icon = 'fa fa-file-word';

    /** @var Service */
    protected $service = null;

    protected $extension = 'docx';

    protected $configurationPage = 'Liturgy/LiturgySheets/FullTextSongSheetConfiguration';

    protected $configurationComponent = 'FullTextLiturgySheetConfiguration';

    protected $privileged = true;

    protected $defaultConfig = [
        'includeSongTexts' => 1,
        'includeFullReadings' => 1,
        'includeQR' => 1,
        'includeRecipients' => 1,
        'pageNumbers' => 1,
    ];

    /**
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @return mixed
     */
    public function render(Service $service)
    {
        $this->service = $service;
        $qrFile = null;

        $doc = new DefaultA5WordDocument([
            'styles' => [
                'paragraphs' => [
                    'titles' => [
                        2 => [
                            'tabs' => [
                                new Tab('right', (int) Converter::cmToTwip(12)),
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->setProperties($doc);

        // page numbers
        if ((bool) $this->config['pageNumbers']) {
            /** @var PhpWord $phpWord */
            $phpWord = $doc->getPhpWord();
            $phpWord?->getSettings()->setEvenAndOddHeaders(true);
            /** @var Section $section */
            $section = $doc->getSection();

            $footer = $section->addFooter();
            $footer?->addPreserveText(
                '{PAGE}',
                [
                    'size' => 8,
                    'name' => 'Sarabun Light',
                ],
                [
                    'align' => 'right',
                ]
            );
            $footer = $section->addFooter(Footer::EVEN);
            $footer?->addPreserveText(
                '{PAGE}',
                [
                    'size' => 8,
                    'name' => 'Sarabun Light',
                ],
                [
                    'align' => 'left',
                ]
            );

        }

        // heading
        $doc->renderServiceTitleHeading($service);

        /** @var array{styles: array{paragraphs: array{titles: array<int, array<string, mixed>>}, fonts: array{titles: array<int, array<string, mixed>>}}} $docConfig */
        $docConfig = $doc->getConfig();
        foreach ($service->liturgyBlocks as $block) {
            $doc->getSection()->addTitle($block->title, 1);
            foreach ($block->items as $item) {
                $run = new TextRun($docConfig['styles']['paragraphs']['titles'][2] ?? null);
                $run->addText($item->title, $docConfig['styles']['fonts']['titles'][2] ?? []);
                if ((bool) $this->config['includeRecipients']) {
                    $run->addText(
                        "\t".implode(', ', $item->recipients()),
                        ['name' => 'Sarabun Light', 'size' => 8, 'bold' => false, 'italic' => true]
                    );
                }

                $doc->getSection()->addTitle($run, 2);
                if (method_exists($this, ($method = 'render'.ucfirst($item->data_type.'Item')))) {
                    $this->$method($doc, $item);
                }
            }
        }

        $city = $service->city;
        if ((bool) $this->config['includeQR'] && (! empty($this->service->konfiapp_event_qr)) && $city !== null) {
            /** @var Section $section */
            $section = $doc->getSection();

            $section->addPageBreak();
            $section->addTitle('QR-Code für die KonfiApp', 1);

            /** @var City $city */
            $types = KonfiAppIntegration::get($city)->listEventTypes();
            $text = '';
            foreach ($types as $type) {
                if (! is_object($type)) {
                    continue;
                }
                /** @var object{id: mixed, punktzahl: mixed, name: mixed} $eventType */
                $eventType = $type;
                $eventTypeId = is_scalar($eventType->id) ? (string) $eventType->id : '';
                $configuredEventType = $service->konfiapp_event_type;
                if ($configuredEventType !== null && $eventTypeId === (string) $configuredEventType) {
                    $punktzahl = is_scalar($eventType->punktzahl) ? (string) $eventType->punktzahl : '';
                    $name = is_scalar($eventType->name) ? (string) $eventType->name : '';
                    $text = $punktzahl.' '.($punktzahl == 1 ? 'Punkt' : 'Punkte').' in der Kategorie "'.$name.'"';
                }
            }
            if ($text !== '') {
                $doc->renderNormalText($text);
            }
            $doc->renderNormalText(
                'Gültig nur am '.$service->dateTime->isoFormat('dddd, DD. MMMM YYYY')
                .' von '.($service->date?->setTimezone('Europe/Berlin')?->format('H:i') ?? '')
                .' bis '.($service->date?->setTimezone('Europe/Berlin')?->copy()?->addHours(3)?->format('H:i') ?? '').' Uhr.'
            );
            // PhpWord unterstützt keine SVG-Bilder; für DOCX daher die
            // Rastervariante direkt aus dem QR-Dienst verwenden.
            $qrFile = QRService::generate($this->service->konfiapp_event_qr, QRService::FORMAT_PNG);
            $doc->getSection()->addImage(
                $qrFile,
                ['width' => Converter::cmToPoint(11.5)]
            );
        }

        $response = $doc->sendToBrowser($this->getFileName($service));
        if ($qrFile !== null) {
            @unlink($qrFile);
        }

        return $response;
    }

    /**
     * Set the metadata of the generated Word document.
     *
     * @param  DefaultWordDocument  $doc  Document whose properties are set.
     */
    protected function setProperties(DefaultWordDocument $doc): void
    {
        /** @var PhpWord $phpWord */
        $phpWord = $doc->getPhpWord();
        $properties = $phpWord->getDocInfo();
        if ($properties === null) {
            return;
        }
        $user = Auth::user();
        /** @var User|null $user */
        $userName = $user?->fullName() ?? '';
        $properties->setCreator($userName);
        $properties->setCompany($user->office ?? '');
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
     * Ermittelt den Dateititel aus Gottesdienstitel und Predigttitel.
     *
     * Ohne gesetzten Gottesdienst wird der allgemeine Titel Volltext verwendet.
     *
     * @return string Dateititel ohne Dateiendung
     */
    public function getFileTitle(): string
    {
        if ($this->service === null) {
            return 'Volltext';
        }

        return $this->service->titleText(
            false
        ).($this->service->sermon !== null ? ' - '.($this->service->sermon->title ?? '') : '');
    }

    /**
     * Render the free text of a liturgy item into the document.
     *
     * @param  DefaultWordDocument  $doc  Document receiving the free text.
     * @param  Item  $item  Liturgy item whose free text should be rendered.
     */
    protected function renderFreetextItem(DefaultWordDocument $doc, Item $item): void
    {
        if (! (bool) $item->data['description']) {
            return;
        }
        /** @var FreetextItemHelper $helper */
        $helper = $item->getHelper();
        $doc->renderNormalText(Replacement::replaceAll($helper->getText(), $this->service));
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
            $section = $doc->getSection();
            /** @var Section $section */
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
                    $html = (string) $dom->saveHTML($node);
                    Html::addHtml(
                        $section,
                        '<body>'.str_replace('<br>', '<br />', $html).'</body>'
                    );
                }
            }

        }
    }

    /**
     * Render the Psalm text of a liturgy item into the document.
     *
     * @param  DefaultWordDocument  $doc  Document receiving the Psalm content.
     * @param  Item  $item  Liturgy item whose Psalm data should be rendered.
     */
    protected function renderPsalmItem(DefaultWordDocument $doc, Item $item): void
    {
        $psalm = $item->data['psalm'] ?? null;
        $text = is_array($psalm) ? ($psalm['text'] ?? null) : null;
        if (! is_scalar($text) || ! (bool) $text) {
            return;
        }
        /** @var PsalmItemHelper $helper */
        $helper = $item->getHelper();
        $doc->getSection()->addTitle($helper->getTitleText(), 3);
        $doc->renderNormalText((string) $text);
    }

    /**
     * Render the song text of a liturgy item into the document.
     *
     * @param  DefaultWordDocument  $doc  Document receiving the song text.
     * @param  Item  $item  Liturgy item whose song data should be rendered.
     */
    protected function renderSongItem(DefaultWordDocument $doc, Item $item): void
    {
        $song = $item->data['song'] ?? null;
        if (! is_array($song)) {
            return;
        }
        /** @var SongItemHelper $helper */
        $helper = $item->getHelper();
        $doc->getSection()->addTitle($helper->getTitleText(), 3);
        $songDetails = $song['song'] ?? null;
        $songDetails = is_array($songDetails) ? $songDetails : [];
        $copyrights = $songDetails['copyrights'] ?? null;
        if (is_scalar($copyrights) && (bool) $copyrights) {
            $doc->renderNormalText((string) $copyrights, ['size' => 8]);
        }
        if (! (bool) $this->config['includeSongTexts']) {
            return;
        }

        $refrain = $songDetails['refrain'] ?? '';
        $refrain = is_scalar($refrain) ? (string) $refrain : '';
        foreach ($helper->getActiveVerses() as $verse) {
            if ((bool) $verse['refrain_before']) {
                $doc->renderNormalText($refrain, ['italic' => true]);
            }
            $number = $verse['number'] ?? '';
            $verseText = $verse['text'] ?? '';
            $doc->renderNormalText((is_scalar($number) ? (string) $number : '').'. '
                .(is_scalar($verseText) ? (string) $verseText : ''));
            if ((bool) $verse['refrain_after']) {
                $doc->renderNormalText($refrain, ['italic' => true]);
            }
        }
    }

    /**
     * Render the Bible reading of a liturgy item into the document.
     *
     * @param  DefaultWordDocument  $doc  Document receiving the reading.
     * @param  Item  $item  Liturgy item whose reading should be rendered.
     */
    protected function renderReadingItem(DefaultWordDocument $doc, Item $item): void
    {
        if (! (bool) $item->data['reference']) {
            return;
        }

        $helper = new ReadingItemHelper($item);
        $includeFullReadings = $this->config['includeFullReadings'] ?? false;
        $helper->renderToWordDocument($doc, is_scalar($includeFullReadings) && (bool) $includeFullReadings, true);
    }
}
