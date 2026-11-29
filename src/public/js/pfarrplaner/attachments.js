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

/**
 * Fügt eine weitere Zeile für eine Datei und ihre Beschreibung hinzu.
 *
 * Der Zähler liegt als `window.attachments` bereit, damit alle Skripte
 * denselben Index für neue Formularzeilen verwenden.
 */
function addAttachmentRow() {
    const index = window.attachments + 1
    window.attachments = index

    $('#newAttachments').append(
        '<div class="row form-group">' +
            '<div class="col-md-6">' +
            '<input class="form-control" type="text" name="attachment_text[' +
            index +
            ']" placeholder="Beschreibung der Datei" />' +
            '</div><div class="col-md-6">' +
            '<input class="form-control" type="file" name="attachments[' +
            index +
            ']" placeholder="Datei auswählen" />' +
            '</div>' +
            '</div>',
    )

    $('.attachment-row').click(function () {
        window.location.href = $(this).data('route')
    })

    $('.btn-remove-attachment').click(function () {
        $('#newAttachments').append(
            '<input type="hidden" name="remove_attachment[]" value="' +
                $(this).data('attachment') +
                '" />',
        )
        $(this).parent().parent().remove()
    })
}

$(document).ready(function () {
    addAttachmentRow()
})
