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
 * Erhöht den Anhangzähler und fügt eine neue Anhangzeile hinzu.
 */
function addAttachmentRow() {
    // Der Zähler wird von der Seite als globale Variable bereitgestellt.
    window.attachments++

    $('#newAttachments').append(
        '<div class="row form-group">' +
            '<div class="col-md-6">' +
            '<input class="form-control" type="text" name="attachment_text[' +
            window.attachments +
            ']" placeholder="Beschreibung der Datei" />' +
            '</div><div class="col-md-6">' +
            '<input class="form-control" type="file" name="attachments[' +
            window.attachments +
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

/**
 * Fügt über den Button eine neue Anhangzeile hinzu.
 *
 * @param {JQuery.ClickEvent} event Ausgelöstes Klick-Ereignis.
 * @returns {void}
 */
function handleAddAttachmentRow(event) {
    event.preventDefault()
    addAttachmentRow()
}

$(document).on('click', '[data-add-attachment-row]', handleAddAttachmentRow)

$(document).ready(function () {
    addAttachmentRow()
})
