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
 * Grenzen und erlaubte Formate für Anhang-Uploads und Archivverarbeitung.
 *
 * Die Maximalgröße gilt je Upload-Sitzung, das Nutzerkontingent für alle
 * parallelen, noch nicht abgeschlossenen Sitzungen eines Benutzers. Die
 * Archivgrenzen werden vor dem Entpacken beziehungsweise vor der inhaltlichen
 * Verarbeitung von ZIP-Paketen geprüft.
 */
return [
    'upload' => [
        'threshold' => (int) env('ATTACHMENT_UPLOAD_THRESHOLD', 10 * 1024 * 1024),
        'chunk_size' => (int) env('ATTACHMENT_UPLOAD_CHUNK_SIZE', 5 * 1024 * 1024),
        'expiry_minutes' => (int) env('ATTACHMENT_UPLOAD_EXPIRY_MINUTES', 60),
        'max_size' => (int) env('ATTACHMENT_UPLOAD_MAX_SIZE', 100 * 1024 * 1024),
        'user_quota' => (int) env('ATTACHMENT_UPLOAD_USER_QUOTA', 500 * 1024 * 1024),
    ],
    'archives' => [
        'max_uncompressed_size' => (int) env('ATTACHMENT_ARCHIVE_MAX_UNCOMPRESSED_SIZE', 256 * 1024 * 1024),
        'max_files' => (int) env('ATTACHMENT_ARCHIVE_MAX_FILES', 1000),
        'max_compression_ratio' => (int) env('ATTACHMENT_ARCHIVE_MAX_COMPRESSION_RATIO', 1000),
    ],
    'validation' => [
        /**
         * Erlaubte Endungen mit den zulässigen MIME-Typen aus Browser und
         * Inhaltserkennung. Eine Endung ohne Eintrag wird abgelehnt.
         *
         * @var array<string, list<string>>
         */
        'allowed_types' => [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'bmp' => ['image/bmp', 'image/x-ms-bmp'],
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xls' => ['application/vnd.ms-excel'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'ppt' => ['application/vnd.ms-powerpoint'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'odt' => ['application/vnd.oasis.opendocument.text'],
            'ods' => ['application/vnd.oasis.opendocument.spreadsheet'],
            'odp' => ['application/vnd.oasis.opendocument.presentation'],
            'txt' => ['text/plain'],
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'idml' => ['application/zip', 'application/x-zip-compressed', 'application/vnd.adobe.indesign-idml-package'],
        ],
    ],
];
