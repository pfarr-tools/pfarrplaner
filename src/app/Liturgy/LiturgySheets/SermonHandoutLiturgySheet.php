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

use App\Documents\Word\DefaultWordDocument;
use App\Documents\Word\FoldedFlyerWordDocument;
use App\Helpers\ImageHelper;
use App\Helpers\StoragePath;
use App\Liturgy\ItemHelpers\PsalmItemHelper;
use App\Liturgy\ItemHelpers\SongItemHelper;
use App\Liturgy\Replacement\Replacement;
use App\Models\Liturgy\Item;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Tab;

/**
 * Erzeugt ein gefaltetes Begleitblatt zur Predigt mit Terminen, Kontakten, Liedern und Texten.
 *
 * Das Blatt wird als Word-Dokument im Format DIN-lang an den Browser gesendet.
 */
class SermonHandoutLiturgySheet extends AbstractLiturgySheet
{
    protected $title = 'Begleitblatt (Falzflyer DIN-lang)';

    protected $icon = 'fa fa-file-word';

    /** @var Service */
    protected $service = null;

    protected $extension = 'docx';
    //    protected $configurationPage = 'Liturgy/LiturgySheets/A4WordSpecificLiturgySheetConfiguration';
    //    protected $configurationComponent = 'A4WordSpecificLiturgySheetConfiguration';

    /**
     * Erzeugt das Begleitblatt aus allen sechs Spalten und sendet es an den Browser.
     *
     * @param  Service  $service  Gottesdienst, zu dem das Begleitblatt gehört
     * @return mixed Antwort mit dem Word-Dokument
     */
    public function render(Service $service)
    {

        $this->service = $service;

        $doc = new FoldedFlyerWordDocument;
        $this->setProperties($doc);

        $this->renderColumn1($doc);
        $this->renderColumn2($doc);
        $this->renderColumn3($doc);
        $this->renderColumn4($doc);
        $this->renderColumn5($doc);
        $this->renderColumn6($doc);

        return $doc->sendToBrowser($this->getFileName($service, 'Begleitzettel zur Predigt'));

    }

    /**
     * @return void
     */
    protected function setProperties(FoldedFlyerWordDocument $doc)
    {
        $properties = $doc->getPhpWord()->getDocInfo();
        if ($properties === null) {
            return;
        }
        $user = Auth::user();
        $userName = $user?->fullName() ?? '';
        $properties->setCreator($userName);
        $properties->setCompany($user->office ?? '');
        $properties->setTitle($this->getFileTitle());
        $properties->setDescription($this->getFileTitle().' ('.$this->title.')');
        $properties->setCategory('Gottesdienste');
        $properties->setLastModifiedBy($userName);
        $properties->setSubject('Begleitzettel zur Predigt');
    }

    /**
     * @param  string  $text  Heading text.
     * @param  int  $level  Heading level.
     * @return void
     */
    protected function title(FoldedFlyerWordDocument $doc, $text, $level = 0)
    {
        /** @var array{styles: array{paragraphs: array{titles: array<int, array<string, mixed>|string>}, fonts: array{titles: array<int, array<string, mixed>>}}} $config */
        $config = $doc->getConfig();
        $run = new TextRun($config['styles']['paragraphs']['titles'][$level + 1]);
        $run->addText($text, $config['styles']['fonts']['titles'][$level + 1]);
        $doc->getSection()->addTitle($run, 0);
    }

    /**
     * @return void
     */
    protected function renderColumn1(FoldedFlyerWordDocument $doc)
    {
        $this->title($doc, 'Aus unserer Gemeinde');
        $doc->renderText(Replacement::replaceAll('[termine]', $this->service),
            [
                'tabs' => [
                    new Tab('left', (int) Converter::cmToTwip(1.5)),
                ],
            ],
            ['size' => 9]);
    }

    /**
     * Render website, podcast and parish contact information once in the second column.
     *
     * @param  FoldedFlyerWordDocument  $doc  Document receiving the contact column.
     * @return void
     */
    /**
     * @return void
     */
    protected function renderColumn2(FoldedFlyerWordDocument $doc)
    {
        $phpWord = $doc->getPhpWord();
        $section = $doc->getSection();
        $city = $this->service->city;

        $phpWord->addTableStyle('col2TableStyle', ['afterSpacing' => 0, 'Spacing' => 0, 'cellMargin' => 0]);
        $table = $section->addTable('col2TableStyle');
        $table->addRow((int) Converter::cmToTwip(8.87));
        $cell = $table->addCell((int) Converter::cmToTwip(8), ['valign' => 'top']);
        $run = $cell->addTextRun();

        $urls = [];
        foreach ($this->service->pastors as $pastor) {
            if ($pastor->own_website !== null && $pastor->own_website !== '') {
                $urls[] = $pastor;
            }
        }
        if (count($urls) > 0) {
            if (count($urls) == 1) {
                $run->addText('Weiteres Material zu dieser Predigt findest du online unter '.($urls[0]->own_website ?? '').'.');
            } else {
                $run->addText('Weiteres Material zu dieser Predigt findest du online unter:');
                foreach ($urls as $url) {
                    $run->addTextBreak();
                    $run->addText(' - '.($url->own_website ?? '').' ('.$url->fullName(true).')');
                }
            }
            $run->addTextBreak(2);
        }

        $podcasts = [];
        foreach ($this->service->pastors as $pastor) {
            if ($pastor->own_podcast_title !== null && $pastor->own_podcast_title !== '') {
                $podcasts[] = $pastor;
            }
        }
        if (count($podcasts) > 0) {
            if (count($podcasts) == 1) {
                $run->addText($this->podcastText($podcasts[0], true));
            } else {
                $run->addText('Die Aufnahme dieser Predigt ist zu hören:');
                foreach ($podcasts as $podcast) {
                    $run->addTextBreak();
                    $run->addText(' - '.$this->podcastText($podcast));
                }
            }
        }

        $table->addRow((int) Converter::cmToTwip(8.87));
        $cell = $table->addCell((int) Converter::cmToTwip(8), ['valign' => 'bottom']);
        $run = $cell->addTextRun(['align' => 'center']);
        $run->addImage(resource_path('img/logo/ELKW.png'), ['width' => (int) Converter::cmToPoint(5)]);
        $run->addTextBreak(2);
        $officialName = $city?->official_name;
        $cityTitle = $officialName !== null && $officialName !== ''
            ? trim(str_replace('Evangelische', '', $officialName))
            : 'Kirchengemeinde '.($city->name ?? '');
        $run->addText($cityTitle, ['bold' => true, 'size' => 9]);

        foreach ($this->service->pastors as $pastor) {
            $run->addTextBreak(2);
            $run->addText($pastor->fullName(true), ['bold' => true, 'size' => 9]);
            if ($pastor->office !== null && $pastor->office !== '') {
                $run->addTextBreak();
                $run->addText($pastor->office, ['size' => 9]);
            }
            if ($pastor->address !== null && $pastor->address !== '') {
                $run->addTextBreak();
                $run->addText($pastor->address, ['size' => 9]);
            }
            if (($pastor->phone !== null && $pastor->phone !== '') || ($pastor->email !== null && $pastor->email !== '') || ($city !== null && $city->homepage !== null && $city->homepage !== '')) {
                $run->addTextBreak();
                $parts = [];
                if ($pastor->phone !== null && $pastor->phone !== '') {
                    $parts[] = 'Fon '.$pastor->phone;
                }
                if ($pastor->email !== null && $pastor->email !== '') {
                    $parts[] = $pastor->email;
                }
                $run->addText(implode(' | ', $parts), ['size' => 9]);
            }
            if ($city !== null && $city->homepage !== null && $city->homepage !== '') {
                $run->addTextBreak();
                $parsedUrl = parse_url($city->homepage);
                if (is_array($parsedUrl) && isset($parsedUrl['host'])) {
                    $run->addText($parsedUrl['host'], ['size' => 9]);
                }
            }

        }

    }

    /**
     * @return void
     */
    protected function renderColumn3(FoldedFlyerWordDocument $doc)
    {
        $phpWord = $doc->getPhpWord();
        $section = $doc->getSection();
        $phpWord->addTableStyle('col3TableStyle', ['afterSpacing' => 0, 'Spacing' => 0, 'cellMargin' => 0]);
        $table = $section->addTable('col3TableStyle');
        $table->addRow(100);
        $table->addCell((int) Converter::cmToTwip(5.69));
        $cell = $table->addCell((int) Converter::cmToTwip(3.75), ['top' => 'bottom', 'borderLeftSize' => (int) Converter::pointToTwip(1), 'borderLeftColor' => '951981']);

        $centerHeight = 15.5;
        $city = $this->service->city;
        if ($city !== null && $city->logo !== null && $city->logo !== '') {
            $cell->addTextRun(['align' => 'right'])
                ->addImage(StoragePath::for($city->logo), ['width' => (int) Converter::cmToPoint(3)]);

            $centerHeight -= ImageHelper::getProportionalHeight(StoragePath::for($city->logo), 3);
        }
        $table->addRow((int) Converter::cmToTwip($centerHeight));
        $cell = $table->addCell((int) Converter::cmToTwip(9.75), ['gridSpan' => 2, 'valign' => 'center']);
        $run = $cell->addTextRun([]);
        $sermon = $this->service->sermon;
        $run->addText($sermon->title ?? 'Predigttitel', ['name' => 'Sarabun Semibold', 'size' => 20, 'bold' => false, 'color' => '951981']);
        if ($sermon !== null && $sermon->subtitle !== null && $sermon->subtitle !== '') {
            $run->addTextBreak();
            $run->addText($sermon->subtitle, ['name' => 'Sarabun Light', 'size' => 20, 'bold' => false, 'color' => '951981']);
        }
        if ($sermon !== null && $sermon->image !== null && $sermon->image !== '') {
            $run->addTextBreak();
            $run->addImage(StoragePath::for($sermon->image), ['width' => (int) Converter::cmToPoint(8)]);

            $license = ImageHelper::getEmbeddedLicenseString(StoragePath::for($sermon->image));
            if ($license !== '') {
                $run->addTextBreak();
                $run->addText('Bild: '.$license, ['size' => 6, 'color' => '777777']);
            }
        }
        $run->addTextBreak(2);
        $run->addText($this->service->titleText(false, true));
        $run->addTextBreak();
        $run->addText($this->service->participantsText('P', true));
        $run->addTextBreak();
        $run->addText(($this->service->date?->format('d.m.Y') ?? '').', '.$this->service->locationText());
        $table->addRow((int) Converter::cmToTwip(0.66));
        $table->addCell((int) Converter::cmToTwip(6));
        $textRun = $table->addCell((int) Converter::cmToTwip(3.75), ['valign' => 'bottom', 'borderLeftSize' => (int) Converter::pointToTwip(1), 'borderLeftColor' => '951981'])
            ->addTextRun(['align' => 'right']);
        $textRun->addImage(resource_path('img/logo/ELKW.png'), ['width' => (int) Converter::cmToPoint(3)]);

        $section->addPageBreak();
    }

    /**
     * @return void
     */
    protected function renderColumn4(FoldedFlyerWordDocument $doc)
    {
        $this->title($doc, 'Lieder & Texte');

        foreach ($this->service->liturgyBlocks as $block) {
            foreach ($block->items as $item) {
                if (method_exists($this, ($method = 'render'.ucfirst($item->data_type.'Item')))) {
                    $this->$method($doc, $item);
                }
            }
        }

    }

    /**
     * @return void
     */
    protected function renderColumn5(FoldedFlyerWordDocument $doc) {}

    /**
     * @return void
     */
    protected function renderColumn6(FoldedFlyerWordDocument $doc) {}

    /**
     * @param  mixed  $podcast  Podcast data.
     * @param  bool  $fullText  Whether the full text is rendered.
     * @return string
     */
    protected function podcastText($podcast, $fullText = false)
    {
        /** @var User $podcast */
        $sites = [];
        if ($podcast->own_podcast_itunes === true) {
            $sites[] = 'iTunes';
        }
        if ($podcast->own_podcast_spotify === true) {
            $sites[] = 'Spotify';
        }

        $text = $fullText ? 'Die Aufnahme dieser Predigt wird '.(count($sites) > 0 ? 'auf ' : ' im Podcast ') : (count($sites) > 0 ? 'Auf ' : 'Im Podcast ');
        if (count($sites) > 0) {
            $text .= implode(' und ', $sites).' unter ';
        }
        $podcastTitle = $podcast->own_podcast_title;
        $text .= '"'.(is_scalar($podcastTitle) ? (string) $podcastTitle : '').'"';
        if ($fullText) {
            $text .= ' veröffentlicht.';
        }

        return $text;
    }

    /**
     * @return void
     */
    protected function renderPsalmItem(DefaultWordDocument $doc, Item $item)
    {
        /** @var array{psalm?: array{text?: mixed}} $data */
        $data = $item->data;
        $psalmText = $data['psalm']['text'] ?? null;
        if (! (bool) $psalmText) {
            return;
        }
        /** @var PsalmItemHelper $helper */
        $helper = $item->getHelper();
        $doc->renderNormalText($helper->getTitleText(), ['size' => 9, 'bold' => true]);
        $doc->renderNormalText(is_scalar($psalmText) ? (string) $psalmText : '', ['size' => 9]);
    }

    /**
     * @return void
     */
    protected function renderSongItem(DefaultWordDocument $doc, Item $item)
    {
        /** @var array{song?: array{song?: array{copyrights?: mixed, refrain?: mixed}}} $data */
        $data = $item->data;
        $songDetails = $data['song']['song'] ?? null;
        if (! is_array($songDetails)) {
            return;
        }
        /** @var SongItemHelper $helper */
        $helper = $item->getHelper();
        $doc->renderNormalText($helper->getTitleText(), ['size' => 9, 'bold' => true]);
        $copyrights = $songDetails['copyrights'] ?? null;
        if ((bool) $copyrights) {
            $doc->renderNormalText(is_scalar($copyrights) ? (string) $copyrights : '', ['size' => 7]);
        }

        $refrain = $songDetails['refrain'] ?? null;
        $refrainText = is_scalar($refrain) ? (string) $refrain : '';
        foreach ($helper->getActiveVerses() as $verse) {
            if ((bool) $verse['refrain_before']) {
                $doc->renderNormalText($refrainText, ['italic' => true, 'size' => 9]);
            }
            $verseNumber = $verse['number'] ?? '';
            $verseText = $verse['text'] ?? '';
            $doc->renderNormalText((is_scalar($verseNumber) ? (string) $verseNumber : '').'. '.(is_scalar($verseText) ? (string) $verseText : ''), ['size' => 9]);
            if ((bool) $verse['refrain_after']) {
                $doc->renderNormalText($refrainText, ['italic' => true, 'size' => 9]);
            }
        }
    }

    /**
     * @return void
     */
    protected function renderSermonItem(DefaultWordDocument $doc, Item $item)
    {
        if ($this->service->sermon === null) {
            return;
        }
        $doc->renderNormalText('Predigt: '.($this->service->sermon->title ?? ''), ['size' => 9, 'bold' => true]);
        $doc->renderNormalText($this->service->sermon->reference ?? '', ['size' => 8, 'italic' => true]);
        $doc->renderNormalText($this->service->sermon->summary ?? '', ['size' => 9]);
    }
}
