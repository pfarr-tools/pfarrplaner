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
use App\Models\Liturgy\Item;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpWord\Shared\Html;

/**
 * Erzeugt ein Word-Dokument mit dem vollständigen Predigttext; nur für berechtigte Benutzer.
 *
 * Überschriften werden für die Word-Ausgabe angepasst und Zitate als Blockquotes gesetzt.
 */
class SermonTextLiturgySheet extends AbstractLiturgySheet
{
    protected $title = 'Text der Predigt';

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
     * Erzeugt das Predigttextdokument und sendet es an den Browser.
     *
     * @param  Service  $service  Gottesdienst, dessen Predigttext ausgegeben wird
     * @return mixed Antwort mit dem Word-Dokument
     */
    public function render(Service $service)
    {
        $this->service = $service;

        $doc = new DefaultWordDocument;
        $this->setProperties($doc);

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

        return $doc->sendToBrowser($this->getFileName($service, ($this->service->sermon !== null ? ' - '.($this->service->sermon->title ?? '') : '')));
    }

    /**
     * Set the metadata of the generated Word document.
     *
     * @param  DefaultWordDocument  $doc  Document whose properties are set.
     */
    protected function setProperties(DefaultWordDocument $doc): void
    {
        $properties = $doc->getPhpWord()->getDocInfo();
        $user = Auth::user();
        $userName = $user?->fullName() ?? '';
        $properties->setCreator($userName);
        $properties->setCompany($user->office ?? '');
        $properties->setTitle($this->service->trueDate()->setTimeZone('Europe/Berlin')->format('Ymd-Hi').' '.$this->getFileTitle());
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
                    Html::addHtml(
                        $doc->getSection(),
                        '<body>'.str_replace('<br>', '<br />', (string) $dom->saveHTML($node)).'</body>'
                    );
                }
                $nodes[] = $node->nodeName.' -> '.($node->nodeValue ?? '');
            }
        }
    }
}
