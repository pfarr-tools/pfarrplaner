<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Http\Controllers\Api;

use OpenApi\Attributes as OA;

/**
 * Zentrale OpenAPI-Schemata für typisierte Frontend-Datenverträge.
 *
 * Die Komponenten werden aus public/openapi.json in TypeScript-Typen
 * generiert. Änderungen hier erfordern `./planer artisan openapi:generate`
 * und `npm run api:types`.
 */
#[OA\Schema(
    schema: 'CalendarEntryPresentation',
    description: 'Autorisierte Darstellung eines Kalendereintrags.',
    required: ['id', 'uuid', 'type', 'title', 'description', 'location', 'starts_at', 'ends_at', 'all_day', 'timezone', 'status', 'busy', 'visibility', 'categories'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', description: 'Primärschlüssel.'),
        new OA\Property(property: 'uuid', type: 'string'),
        new OA\Property(property: 'type', type: 'string'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'description', type: 'string'),
        new OA\Property(property: 'location', type: 'string'),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'all_day', type: 'boolean'),
        new OA\Property(property: 'timezone', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'busy', type: 'boolean'),
        new OA\Property(property: 'visibility', type: 'string'),
        new OA\Property(property: 'categories', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'metadata', type: 'object', additionalProperties: true),
        new OA\Property(property: 'participants', type: 'array', items: new OA\Items(ref: '#/components/schemas/CalendarEntryParticipant')),
        new OA\Property(property: 'city_ids', type: 'array', items: new OA\Items(type: 'integer')),
        new OA\Property(property: 'location_ids', type: 'array', items: new OA\Items(type: 'integer')),
        new OA\Property(property: 'tag_ids', type: 'array', items: new OA\Items(type: 'integer')),
    ],
)]
#[OA\Schema(
    schema: 'CalendarEntryParticipant',
    description: 'Beteiligte Person eines Kalendereintrags.',
    required: ['id', 'role'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'role', type: 'string'),
    ],
)]
#[OA\Schema(
    schema: 'CalendarEntriesResponse',
    description: 'Antwortumschlag des Kalender-Endpunkts.',
    required: ['data'],
    properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/CalendarEntryPresentation')),
    ],
)]
#[OA\Schema(
    schema: 'RecurrencePreviewInput',
    description: 'Eingabe der Serienvorschau.',
    properties: [
        new OA\Property(property: 'rrule', type: 'string', nullable: true),
        new OA\Property(property: 'date', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'end', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'is_allday', type: 'boolean', nullable: true),
        new OA\Property(property: 'exclude_school_holidays', type: 'boolean', nullable: true),
        new OA\Property(property: 'exclude_public_holidays', type: 'boolean', nullable: true),
        new OA\Property(property: 'school_holiday_state', type: 'string', nullable: true),
        new OA\Property(property: 'from', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'to', type: 'string', format: 'date-time', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'RecurrenceOccurrence',
    description: 'Ein aufgelöstes Vorkommen einer Serie.',
    required: ['recurrence_id', 'original_starts_at', 'original_ends_at', 'starts_at', 'ends_at', 'all_day', 'is_exception', 'is_explicit_addition', 'overrides'],
    properties: [
        new OA\Property(property: 'recurrence_id', type: 'string'),
        new OA\Property(property: 'original_starts_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'original_ends_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'all_day', type: 'boolean'),
        new OA\Property(property: 'is_exception', type: 'boolean'),
        new OA\Property(property: 'is_explicit_addition', type: 'boolean'),
        new OA\Property(property: 'overrides', type: 'object', additionalProperties: true),
    ],
)]
#[OA\Schema(
    schema: 'RecurrencePreviewResponse',
    description: 'Antwort der Serienvorschau.',
    required: ['service_id', 'coverage_complete', 'warnings', 'occurrences'],
    properties: [
        new OA\Property(property: 'service_id', type: 'integer'),
        new OA\Property(property: 'coverage_complete', type: 'boolean'),
        new OA\Property(property: 'warnings', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'occurrences', type: 'array', items: new OA\Items(ref: '#/components/schemas/RecurrenceOccurrence')),
    ],
)]
#[OA\Schema(
    schema: 'RecurrenceExceptionKind',
    description: 'Art einer dauerhaften Serienausnahme.',
    type: 'string',
    enum: ['cancel', 'move', 'override', 'add'],
)]
#[OA\Schema(
    schema: 'RecurrenceExceptionInput',
    description: 'Eingabe zum Anlegen einer Serienausnahme.',
    required: ['kind'],
    properties: [
        new OA\Property(property: 'kind', ref: '#/components/schemas/RecurrenceExceptionKind'),
        new OA\Property(property: 'original_starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'overrides', type: 'object', nullable: true, additionalProperties: true),
        new OA\Property(property: 'note', type: 'string', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'RecurrenceExceptionRecord',
    description: 'Gespeicherte Serienausnahme.',
    required: ['id', 'service_id', 'kind'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'service_id', type: 'integer'),
        new OA\Property(property: 'kind', ref: '#/components/schemas/RecurrenceExceptionKind'),
        new OA\Property(property: 'original_starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'original_ends_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'overrides', type: 'object', additionalProperties: true),
        new OA\Property(property: 'note', type: 'string', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'RecurrenceExceptionListResponse',
    description: 'Antwortumschlag der Ausnahmenliste.',
    required: ['data'],
    properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RecurrenceExceptionRecord')),
    ],
)]
#[OA\Schema(
    schema: 'RecurrenceExceptionResponse',
    description: 'Antwortumschlag einer einzelnen Ausnahme.',
    required: ['data'],
    properties: [
        new OA\Property(property: 'data', ref: '#/components/schemas/RecurrenceExceptionRecord'),
    ],
)]
#[OA\Schema(
    schema: 'ListedPerson',
    description: 'Schlanke Personendarstellung für Auswahllisten.',
    required: ['id', 'first_name', 'last_name', 'name'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'title', type: 'string', nullable: true),
        new OA\Property(property: 'first_name', type: 'string', nullable: true),
        new OA\Property(property: 'last_name', type: 'string', nullable: true),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'image', type: 'string', nullable: true),
        new OA\Property(property: 'fullNameText', type: 'string'),
        new OA\Property(property: 'isOfficialUser', type: 'boolean'),
    ],
    additionalProperties: true,
)]
#[OA\Schema(
    schema: 'TeamSummary',
    description: 'Team mit seinen Mitgliedern.',
    required: ['id', 'name', 'users'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'label', type: 'string'),
        new OA\Property(property: 'city_id', type: 'integer', nullable: true),
        new OA\Property(property: 'users', type: 'array', items: new OA\Items(ref: '#/components/schemas/ListedPerson')),
    ],
    additionalProperties: true,
)]
#[OA\Schema(
    schema: 'PeopleSelectResponse',
    description: 'Antwort der Personen- und Teamauswahl.',
    required: ['users', 'teams'],
    properties: [
        new OA\Property(property: 'users', type: 'array', items: new OA\Items(ref: '#/components/schemas/ListedPerson')),
        new OA\Property(property: 'teams', type: 'array', items: new OA\Items(ref: '#/components/schemas/TeamSummary')),
    ],
)]
#[OA\Schema(
    schema: 'PeopleEmailResponse',
    description: 'Antwort der Personensuche nach E-Mail.',
    required: ['person'],
    properties: [
        new OA\Property(property: 'person', ref: '#/components/schemas/ListedPerson', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'MinistryOption',
    description: 'Dienstkategorie für die Gottesdienstplanung.',
    required: ['category'],
    properties: [
        new OA\Property(property: 'category', type: 'string'),
    ],
)]
#[OA\Schema(
    schema: 'HomeScreenTabData',
    description: 'Daten eines Startbildschirm-Reiters.',
    required: ['key'],
    properties: [
        new OA\Property(property: 'key', type: 'string'),
        new OA\Property(property: 'filled', type: 'boolean'),
        new OA\Property(property: 'count', type: 'integer'),
        new OA\Property(property: 'config', type: 'object', additionalProperties: true),
        new OA\Property(property: 'services', type: 'array', items: new OA\Items(type: 'object', additionalProperties: true)),
        new OA\Property(property: 'absences', type: 'array', items: new OA\Items(type: 'object', additionalProperties: true)),
        new OA\Property(property: 'requests', type: 'array', items: new OA\Items(type: 'object', additionalProperties: true)),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'icon', type: 'string'),
    ],
    additionalProperties: true,
)]
#[OA\Schema(
    schema: 'HomeScreenTabResponse',
    description: 'Antwort eines Startbildschirm-Reiters.',
    required: ['data'],
    properties: [
        new OA\Property(property: 'data', ref: '#/components/schemas/HomeScreenTabData'),
    ],
)]
#[OA\Schema(
    schema: 'HomeScreenTabCountResponse',
    description: 'Eintragszahl eines Startbildschirm-Reiters.',
    required: ['key', 'count'],
    properties: [
        new OA\Property(property: 'key', type: 'string'),
        new OA\Property(property: 'count', type: 'integer'),
    ],
)]
#[OA\Schema(
    schema: 'AbsenceWorkflowRecord',
    description: 'Abwesenheitsdatensatz der Workflow-API.',
    required: ['id', 'user_id', 'from', 'to', 'workflow_status'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'user_id', type: 'integer'),
        new OA\Property(property: 'from', type: 'string', format: 'date-time'),
        new OA\Property(property: 'to', type: 'string', format: 'date-time'),
        new OA\Property(property: 'reason', type: 'string', nullable: true),
        new OA\Property(property: 'workflow_status', type: 'integer'),
        new OA\Property(property: 'admin_notes', type: 'string', nullable: true),
        new OA\Property(property: 'approver_notes', type: 'string', nullable: true),
        new OA\Property(property: 'internal_notes', type: 'string', nullable: true),
    ],
    additionalProperties: true,
)]
#[OA\Schema(
    schema: 'AbsencePoolmasterPeriodRecord',
    description: 'Poolmaster-Eintrag im Zeitraum einer Abwesenheit.',
    required: ['id', 'pool_id', 'user_id', 'start', 'end'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'pool_id', type: 'integer'),
        new OA\Property(property: 'user_id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string', nullable: true),
        new OA\Property(property: 'start', type: 'string', format: 'date'),
        new OA\Property(property: 'end', type: 'string', format: 'date'),
    ],
)]
#[OA\Schema(
    schema: 'AbsencePoolmasterPeriodResponse',
    description: 'Poolmaster-Einträge im Zeitraum einer Abwesenheit.',
    required: ['poolmasters'],
    properties: [
        new OA\Property(property: 'poolmasters', type: 'array', items: new OA\Items(ref: '#/components/schemas/AbsencePoolmasterPeriodRecord')),
    ],
)]
#[OA\Schema(
    schema: 'PoolUserSummary',
    description: 'Kontaktdaten einer Poolperson.',
    required: ['id', 'name', 'phone', 'email'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'email', type: 'string', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'FuneralPoolSummary',
    description: 'Pool mit Mitgliedern für die Beerdigungsplanung.',
    required: ['id', 'name', 'users'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'users', type: 'array', items: new OA\Items(ref: '#/components/schemas/PoolUserSummary')),
    ],
)]
#[OA\Schema(
    schema: 'FuneralPoolmasterAssignment',
    description: 'Aktiver Poolmaster-Dienst.',
    required: ['id', 'start', 'end', 'pool'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'start', type: 'string', format: 'date'),
        new OA\Property(property: 'end', type: 'string', format: 'date'),
        new OA\Property(property: 'pool', ref: '#/components/schemas/FuneralPoolSummary'),
    ],
)]
#[OA\Schema(
    schema: 'FuneralAvailabilityPoolsResponse',
    description: 'Aktive Poolmaster-Dienste einer Gemeinde.',
    required: ['pools'],
    properties: [
        new OA\Property(property: 'pools', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuneralPoolmasterAssignment')),
    ],
)]
#[OA\Schema(
    schema: 'AvailabilityTimeWindows',
    description: 'Verfügbarkeit einer Person in den Tagesfenstern.',
    required: ['morning', 'local_standard', 'afternoon'],
    properties: [
        new OA\Property(property: 'morning', type: 'boolean'),
        new OA\Property(property: 'local_standard', type: 'boolean'),
        new OA\Property(property: 'afternoon', type: 'boolean'),
    ],
)]
#[OA\Schema(
    schema: 'FuneralAvailabilityUser',
    description: 'Verfügbarkeit einer Poolperson an einem Tag.',
    required: ['id', 'name', 'phone', 'email', 'status', 'available', 'reasons', 'time_windows'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string', enum: ['available', 'limited', 'unavailable']),
        new OA\Property(property: 'available', type: 'boolean'),
        new OA\Property(property: 'reasons', type: 'array', items: new OA\Items(type: 'string', enum: ['absence', 'existing_service', 'manual_unavailability'])),
        new OA\Property(property: 'time_windows', ref: '#/components/schemas/AvailabilityTimeWindows'),
    ],
)]
#[OA\Schema(
    schema: 'FuneralAvailabilityMembersResponse',
    description: 'Verfügbarkeit der Poolmitglieder an einem Tag.',
    required: ['date', 'users'],
    properties: [
        new OA\Property(property: 'date', type: 'string', format: 'date'),
        new OA\Property(property: 'users', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuneralAvailabilityUser')),
    ],
)]
#[OA\Schema(
    schema: 'FuneralPastorContextResponse',
    description: 'Anwesenheitsstatus und Kontaktdaten der zuständigen Person.',
    required: ['absent', 'absence_end', 'pastor'],
    properties: [
        new OA\Property(property: 'absent', type: 'boolean'),
        new OA\Property(property: 'absence_end', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'pastor', ref: '#/components/schemas/PoolUserSummary'),
    ],
)]
#[OA\Schema(
    schema: 'FuneralAfterDutyDay',
    description: 'Verfügbarkeitstag nach Dienstende.',
    required: ['date', 'morning', 'local_standard', 'afternoon', 'reasons'],
    properties: [
        new OA\Property(property: 'date', type: 'string', format: 'date'),
        new OA\Property(property: 'morning', type: 'boolean'),
        new OA\Property(property: 'local_standard', type: 'boolean'),
        new OA\Property(property: 'afternoon', type: 'boolean'),
        new OA\Property(property: 'reasons', type: 'array', items: new OA\Items(type: 'string', enum: ['absence', 'existing_service', 'manual_unavailability'])),
    ],
)]
#[OA\Schema(
    schema: 'FuneralAfterDutyResponse',
    description: 'Kalenderübersicht nach Dienstende.',
    required: ['days', 'direct_contact_required'],
    properties: [
        new OA\Property(property: 'days', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuneralAfterDutyDay')),
        new OA\Property(property: 'direct_contact_required', type: 'boolean'),
    ],
)]
class OpenApiSchemas {}
