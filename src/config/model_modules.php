<?php

use App\Actions\AdChannel\CreateAdChannel;
use App\Actions\AdChannel\DeleteAdChannel;
use App\Actions\AdChannel\UpdateAdChannel;
use App\Actions\AdConfig\CreateAdConfig;
use App\Actions\AdConfig\DeleteAdConfig;
use App\Actions\AdConfig\UpdateAdConfig;
use App\Actions\Attachment\UpdateAttachment;
use App\Actions\Baptism\CreateBaptism;
use App\Actions\Baptism\DeleteBaptism;
use App\Actions\Baptism\UpdateBaptism;
use App\Actions\Booking\CreateBooking;
use App\Actions\Booking\DeleteBooking;
use App\Actions\Booking\UpdateBooking;
use App\Actions\City\CreateCity;
use App\Actions\City\DeleteCity;
use App\Actions\City\UpdateCity;
use App\Actions\Comment\CreateComment;
use App\Actions\Comment\DeleteComment;
use App\Actions\Funeral\CreateFuneral;
use App\Actions\Funeral\DeleteFuneral;
use App\Actions\Funeral\UpdateFuneral;
use App\Actions\Location\CreateLocation;
use App\Actions\Location\DeleteLocation;
use App\Actions\Location\UpdateLocation;
use App\Actions\Parish\CreateParish;
use App\Actions\Parish\DeleteParish;
use App\Actions\Parish\UpdateParish;
use App\Actions\Pool\CreatePool;
use App\Actions\Pool\DeletePool;
use App\Actions\Pool\UpdatePool;
use App\Actions\Poolmaster\CreatePoolmaster;
use App\Actions\Poolmaster\DeletePoolmaster;
use App\Actions\Poolmaster\UpdatePoolmaster;
use App\Actions\Psalm\CreatePsalm;
use App\Actions\Psalm\DeletePsalm;
use App\Actions\Psalm\UpdatePsalm;
use App\Actions\Replacement\CreateReplacement;
use App\Actions\Replacement\DeleteReplacement;
use App\Actions\Replacement\UpdateReplacement;
use App\Actions\SeatingRow\CreateSeatingRow;
use App\Actions\SeatingRow\DeleteSeatingRow;
use App\Actions\SeatingRow\UpdateSeatingRow;
use App\Actions\SeatingSection\CreateSeatingSection;
use App\Actions\SeatingSection\DeleteSeatingSection;
use App\Actions\SeatingSection\UpdateSeatingSection;
use App\Actions\ServiceGroup\CreateServiceGroup;
use App\Actions\ServiceGroup\DeleteServiceGroup;
use App\Actions\ServiceGroup\UpdateServiceGroup;
use App\Actions\Song\CreateSong;
use App\Actions\Song\DeleteSong;
use App\Actions\Song\UpdateSong;
use App\Actions\Songbook\CreateSongbook;
use App\Actions\Songbook\DeleteSongbook;
use App\Actions\Songbook\UpdateSongbook;
use App\Actions\StreetRange\CreateStreetRange;
use App\Actions\StreetRange\DeleteStreetRange;
use App\Actions\StreetRange\UpdateStreetRange;
use App\Actions\Tag\CreateTag;
use App\Actions\Tag\DeleteTag;
use App\Actions\Tag\UpdateTag;
use App\Actions\Team\CreateTeam;
use App\Actions\Team\DeleteTeam;
use App\Actions\Team\UpdateTeam;
use App\Actions\Wedding\CreateWedding;
use App\Actions\Wedding\DeleteWedding;
use App\Actions\Wedding\UpdateWedding;
use App\Contracts\AdChannel\CreatesAdChannels;
use App\Contracts\AdChannel\DeletesAdChannels;
use App\Contracts\AdChannel\UpdatesAdChannels;
use App\Contracts\AdConfig\CreatesAdConfigs;
use App\Contracts\AdConfig\DeletesAdConfigs;
use App\Contracts\AdConfig\UpdatesAdConfigs;
use App\Contracts\Attachment\UpdatesAttachments;
use App\Contracts\Baptism\CreatesBaptisms;
use App\Contracts\Baptism\DeletesBaptisms;
use App\Contracts\Baptism\UpdatesBaptisms;
use App\Contracts\Booking\CreatesBookings;
use App\Contracts\Booking\DeletesBookings;
use App\Contracts\Booking\UpdatesBookings;
use App\Contracts\City\CreatesCities;
use App\Contracts\City\DeletesCities;
use App\Contracts\City\UpdatesCities;
use App\Contracts\Comment\CreatesComments;
use App\Contracts\Comment\DeletesComments;
use App\Contracts\Funeral\CreatesFunerals;
use App\Contracts\Funeral\DeletesFunerals;
use App\Contracts\Funeral\UpdatesFunerals;
use App\Contracts\Location\CreatesLocations;
use App\Contracts\Location\DeletesLocations;
use App\Contracts\Location\UpdatesLocations;
use App\Contracts\Parish\CreatesParishes;
use App\Contracts\Parish\DeletesParishes;
use App\Contracts\Parish\UpdatesParishes;
use App\Contracts\Pool\CreatesPools;
use App\Contracts\Pool\DeletesPools;
use App\Contracts\Pool\UpdatesPools;
use App\Contracts\Poolmaster\CreatesPoolmasters;
use App\Contracts\Poolmaster\DeletesPoolmasters;
use App\Contracts\Poolmaster\UpdatesPoolmasters;
use App\Contracts\Psalm\CreatesPsalms;
use App\Contracts\Psalm\DeletesPsalms;
use App\Contracts\Psalm\UpdatesPsalms;
use App\Contracts\Replacement\CreatesReplacements;
use App\Contracts\Replacement\DeletesReplacements;
use App\Contracts\Replacement\UpdatesReplacements;
use App\Contracts\SeatingRow\CreatesSeatingRows;
use App\Contracts\SeatingRow\DeletesSeatingRows;
use App\Contracts\SeatingRow\UpdatesSeatingRows;
use App\Contracts\SeatingSection\CreatesSeatingSections;
use App\Contracts\SeatingSection\DeletesSeatingSections;
use App\Contracts\SeatingSection\UpdatesSeatingSections;
use App\Contracts\ServiceGroup\CreatesServiceGroups;
use App\Contracts\ServiceGroup\DeletesServiceGroups;
use App\Contracts\ServiceGroup\UpdatesServiceGroups;
use App\Contracts\Song\CreatesSongs;
use App\Contracts\Song\DeletesSongs;
use App\Contracts\Song\UpdatesSongs;
use App\Contracts\Songbook\CreatesSongbooks;
use App\Contracts\Songbook\DeletesSongbooks;
use App\Contracts\Songbook\UpdatesSongbooks;
use App\Contracts\StreetRange\CreatesStreetRanges;
use App\Contracts\StreetRange\DeletesStreetRanges;
use App\Contracts\StreetRange\UpdatesStreetRanges;
use App\Contracts\Tag\CreatesTags;
use App\Contracts\Tag\DeletesTags;
use App\Contracts\Tag\UpdatesTags;
use App\Contracts\Team\CreatesTeams;
use App\Contracts\Team\DeletesTeams;
use App\Contracts\Team\UpdatesTeams;
use App\Contracts\Wedding\CreatesWeddings;
use App\Contracts\Wedding\DeletesWeddings;
use App\Contracts\Wedding\UpdatesWeddings;
use App\Http\Controllers\AdChannelController;
use App\Http\Controllers\AdConfigController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BaptismController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FuneralController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ParishController;
use App\Http\Controllers\PoolController;
use App\Http\Controllers\PoolmasterController;
use App\Http\Controllers\PsalmController;
use App\Http\Controllers\ReplacementController;
use App\Http\Controllers\SeatingRowController;
use App\Http\Controllers\SeatingSectionController;
use App\Http\Controllers\ServiceGroupController;
use App\Http\Controllers\SongbookController;
use App\Http\Controllers\SongController;
use App\Http\Controllers\StreetRangeController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WeddingController;
use App\Models\Ads\AdChannel;
use App\Models\Ads\AdConfig;
use App\Models\Attachment;
use App\Models\AttachmentUploadSession;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\CalendarEntry;
use App\Models\Comment;
use App\Models\District;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\Liturgy\Psalm;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\Songbook;
use App\Models\Location;
use App\Models\OfferingSettlement;
use App\Models\OfferingSettlementCorrection;
use App\Models\Organization;
use App\Models\Parish;
use App\Models\People\Team;
use App\Models\People\TwoFactorRecoveryAudit;
use App\Models\Places\City;
use App\Models\Places\StreetRange;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\ServiceGroup;
use App\Models\Tag;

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
 * Explizite Modulregistrierung für CRUD-Modelle der Anwendung.
 *
 * Jeder Eintrag benennt Modell, Controller, Verträge, Aktionen, Vue-Seiten und
 * optionale Verwaltungsmetadaten direkt. Die Liste ersetzt die Laufzeitsuche
 * im Dateisystem und die Namensableitung für registrierte Module.
 */
return [
    'adchannel' => [
        'model' => AdChannel::class,
        'web_controller' => AdChannelController::class,
        'api_controller' => App\Http\Controllers\Api\AdChannelController::class,
        'contracts' => [
            'create' => CreatesAdChannels::class,
            'update' => UpdatesAdChannels::class,
            'delete' => DeletesAdChannels::class,
        ],
        'actions' => [
            'create' => CreateAdChannel::class,
            'update' => UpdateAdChannel::class,
            'delete' => DeleteAdChannel::class,
        ],
    ],
    'adconfig' => [
        'model' => AdConfig::class,
        'web_controller' => AdConfigController::class,
        'api_controller' => App\Http\Controllers\Api\AdConfigController::class,
        'contracts' => [
            'create' => CreatesAdConfigs::class,
            'update' => UpdatesAdConfigs::class,
            'delete' => DeletesAdConfigs::class,
        ],
        'actions' => [
            'create' => CreateAdConfig::class,
            'update' => UpdateAdConfig::class,
            'delete' => DeleteAdConfig::class,
        ],
    ],
    'attachment' => [
        'model' => Attachment::class,
        'web_controller' => AttachmentController::class,
        'api_controller' => App\Http\Controllers\Api\AttachmentController::class,
        'contracts' => [
            'update' => UpdatesAttachments::class,
        ],
        'actions' => [
            'update' => UpdateAttachment::class,
        ],
    ],
    'attachmentuploadsession' => [
        'model' => AttachmentUploadSession::class,
    ],
    'comment' => [
        'model' => Comment::class,
        'web_controller' => CommentController::class,
        'contracts' => [
            'create' => CreatesComments::class,
            'delete' => DeletesComments::class,
        ],
        'actions' => [
            'create' => CreateComment::class,
            'delete' => DeleteComment::class,
        ],
    ],
    'pool' => [
        'model' => Pool::class,
        'web_controller' => PoolController::class,
        'api_controller' => App\Http\Controllers\Api\PoolController::class,
        'contracts' => [
            'create' => CreatesPools::class,
            'update' => UpdatesPools::class,
            'delete' => DeletesPools::class,
        ],
        'actions' => [
            'create' => CreatePool::class,
            'update' => UpdatePool::class,
            'delete' => DeletePool::class,
        ],
        'admin' => [
            'title' => 'Vertretungs-Pools',
            'group' => 'Personen',
            'icon' => 'mdi mdi-pool',
        ],
    ],
    'poolmaster' => [
        'model' => Poolmaster::class,
        'web_controller' => PoolmasterController::class,
        'api_controller' => App\Http\Controllers\Api\PoolmasterController::class,
        'contracts' => [
            'create' => CreatesPoolmasters::class,
            'update' => UpdatesPoolmasters::class,
            'delete' => DeletesPoolmasters::class,
        ],
        'actions' => [
            'create' => CreatePoolmaster::class,
            'update' => UpdatePoolmaster::class,
            'delete' => DeletePoolmaster::class,
        ],
    ],
    'replacement' => [
        'model' => Replacement::class,
        'web_controller' => ReplacementController::class,
        'api_controller' => App\Http\Controllers\Api\ReplacementController::class,
        'contracts' => [
            'create' => CreatesReplacements::class,
            'update' => UpdatesReplacements::class,
            'delete' => DeletesReplacements::class,
        ],
        'actions' => [
            'create' => CreateReplacement::class,
            'update' => UpdateReplacement::class,
            'delete' => DeleteReplacement::class,
        ],
    ],
    'psalm' => [
        'model' => Psalm::class,
        'web_controller' => PsalmController::class,
        'api_controller' => App\Http\Controllers\Api\PsalmController::class,
        'contracts' => [
            'create' => CreatesPsalms::class,
            'update' => UpdatesPsalms::class,
            'delete' => DeletesPsalms::class,
        ],
        'actions' => [
            'create' => CreatePsalm::class,
            'update' => UpdatePsalm::class,
            'delete' => DeletePsalm::class,
        ],
    ],
    'song' => [
        'model' => Song::class,
        'web_controller' => SongController::class,
        'api_controller' => App\Http\Controllers\Api\SongController::class,
        'contracts' => [
            'create' => CreatesSongs::class,
            'update' => UpdatesSongs::class,
            'delete' => DeletesSongs::class,
        ],
        'actions' => [
            'create' => CreateSong::class,
            'update' => UpdateSong::class,
            'delete' => DeleteSong::class,
        ],
        'admin' => [
            'title' => 'Lieder',
            'group' => 'Liturgie',
            'icon' => 'mdi mdi-music',
        ],
    ],
    'songbook' => [
        'model' => Songbook::class,
        'web_controller' => SongbookController::class,
        'api_controller' => App\Http\Controllers\Api\SongbookController::class,
        'contracts' => [
            'create' => CreatesSongbooks::class,
            'update' => UpdatesSongbooks::class,
            'delete' => DeletesSongbooks::class,
        ],
        'actions' => [
            'create' => CreateSongbook::class,
            'update' => UpdateSongbook::class,
            'delete' => DeleteSongbook::class,
        ],
        'admin' => [
            'title' => 'Liederbücher',
            'group' => 'Liturgie',
            'icon' => 'mdi mdi-book-music-outline',
        ],
    ],
    'location' => [
        'model' => Location::class,
        'web_controller' => LocationController::class,
        'api_controller' => App\Http\Controllers\Api\LocationController::class,
        'contracts' => [
            'create' => CreatesLocations::class,
            'update' => UpdatesLocations::class,
            'delete' => DeletesLocations::class,
        ],
        'actions' => [
            'create' => CreateLocation::class,
            'update' => UpdateLocation::class,
            'delete' => DeleteLocation::class,
        ],
    ],
    'offeringsettlement' => [
        'model' => OfferingSettlement::class,
    ],
    'offeringsettlementcorrection' => [
        'model' => OfferingSettlementCorrection::class,
    ],
    'parish' => [
        'model' => Parish::class,
        'web_controller' => ParishController::class,
        'api_controller' => App\Http\Controllers\Api\ParishController::class,
        'contracts' => [
            'create' => CreatesParishes::class,
            'update' => UpdatesParishes::class,
            'delete' => DeletesParishes::class,
        ],
        'actions' => [
            'create' => CreateParish::class,
            'update' => UpdateParish::class,
            'delete' => DeleteParish::class,
        ],
    ],
    'team' => [
        'model' => Team::class,
        'web_controller' => TeamController::class,
        'api_controller' => App\Http\Controllers\Api\TeamController::class,
        'contracts' => [
            'create' => CreatesTeams::class,
            'update' => UpdatesTeams::class,
            'delete' => DeletesTeams::class,
        ],
        'actions' => [
            'create' => CreateTeam::class,
            'update' => UpdateTeam::class,
            'delete' => DeleteTeam::class,
        ],
    ],
    'twofactorrecoveryaudit' => [
        'model' => TwoFactorRecoveryAudit::class,
    ],
    'calendardefinition' => [
        'model' => CalendarDefinition::class,
    ],
    'calendarentry' => [
        'model' => CalendarEntry::class,
    ],
    'city' => [
        'model' => City::class,
        'web_controller' => CityController::class,
        'api_controller' => App\Http\Controllers\Api\CityController::class,
        'contracts' => [
            'create' => CreatesCities::class,
            'update' => UpdatesCities::class,
            'delete' => DeletesCities::class,
        ],
        'actions' => [
            'create' => CreateCity::class,
            'update' => UpdateCity::class,
            'delete' => DeleteCity::class,
        ],
        'vue' => [
            'index' => 'Admin/City/Index',
            'editor' => 'Admin/City/Editor',
        ],
        'admin' => [
            'title' => 'Kirchengemeinden',
            'group' => 'Orte',
            'icon' => 'mdi mdi-church',
        ],
    ],
    'streetrange' => [
        'model' => StreetRange::class,
        'web_controller' => StreetRangeController::class,
        'api_controller' => App\Http\Controllers\Api\StreetRangeController::class,
        'contracts' => [
            'create' => CreatesStreetRanges::class,
            'update' => UpdatesStreetRanges::class,
            'delete' => DeletesStreetRanges::class,
        ],
        'actions' => [
            'create' => CreateStreetRange::class,
            'update' => UpdateStreetRange::class,
            'delete' => DeleteStreetRange::class,
        ],
    ],
    'baptism' => [
        'model' => Baptism::class,
        'web_controller' => BaptismController::class,
        'contracts' => [
            'create' => CreatesBaptisms::class,
            'update' => UpdatesBaptisms::class,
            'delete' => DeletesBaptisms::class,
        ],
        'actions' => [
            'create' => CreateBaptism::class,
            'update' => UpdateBaptism::class,
            'delete' => DeleteBaptism::class,
        ],
    ],
    'funeral' => [
        'model' => Funeral::class,
        'web_controller' => FuneralController::class,
        'contracts' => [
            'create' => CreatesFunerals::class,
            'update' => UpdatesFunerals::class,
            'delete' => DeletesFunerals::class,
        ],
        'actions' => [
            'create' => CreateFuneral::class,
            'update' => UpdateFuneral::class,
            'delete' => DeleteFuneral::class,
        ],
    ],
    'wedding' => [
        'model' => Wedding::class,
        'web_controller' => WeddingController::class,
        'contracts' => [
            'create' => CreatesWeddings::class,
            'update' => UpdatesWeddings::class,
            'delete' => DeletesWeddings::class,
        ],
        'actions' => [
            'create' => CreateWedding::class,
            'update' => UpdateWedding::class,
            'delete' => DeleteWedding::class,
        ],
    ],
    'booking' => [
        'model' => Booking::class,
        'web_controller' => BookingController::class,
        'api_controller' => App\Http\Controllers\Api\BookingController::class,
        'contracts' => [
            'create' => CreatesBookings::class,
            'update' => UpdatesBookings::class,
            'delete' => DeletesBookings::class,
        ],
        'actions' => [
            'create' => CreateBooking::class,
            'update' => UpdateBooking::class,
            'delete' => DeleteBooking::class,
        ],
    ],
    'seatingrow' => [
        'model' => SeatingRow::class,
        'web_controller' => SeatingRowController::class,
        'api_controller' => App\Http\Controllers\Api\SeatingRowController::class,
        'contracts' => [
            'create' => CreatesSeatingRows::class,
            'update' => UpdatesSeatingRows::class,
            'delete' => DeletesSeatingRows::class,
        ],
        'actions' => [
            'create' => CreateSeatingRow::class,
            'update' => UpdateSeatingRow::class,
            'delete' => DeleteSeatingRow::class,
        ],
    ],
    'seatingsection' => [
        'model' => SeatingSection::class,
        'web_controller' => SeatingSectionController::class,
        'api_controller' => App\Http\Controllers\Api\SeatingSectionController::class,
        'contracts' => [
            'create' => CreatesSeatingSections::class,
            'update' => UpdatesSeatingSections::class,
            'delete' => DeletesSeatingSections::class,
        ],
        'actions' => [
            'create' => CreateSeatingSection::class,
            'update' => UpdateSeatingSection::class,
            'delete' => DeleteSeatingSection::class,
        ],
    ],
    'servicegroup' => [
        'model' => ServiceGroup::class,
        'web_controller' => ServiceGroupController::class,
        'api_controller' => App\Http\Controllers\Api\ServiceGroupController::class,
        'contracts' => [
            'create' => CreatesServiceGroups::class,
            'update' => UpdatesServiceGroups::class,
            'delete' => DeletesServiceGroups::class,
        ],
        'actions' => [
            'create' => CreateServiceGroup::class,
            'update' => UpdateServiceGroup::class,
            'delete' => DeleteServiceGroup::class,
        ],
    ],
    'tag' => [
        'model' => Tag::class,
        'web_controller' => TagController::class,
        'api_controller' => App\Http\Controllers\Api\TagController::class,
        'contracts' => [
            'create' => CreatesTags::class,
            'update' => UpdatesTags::class,
            'delete' => DeletesTags::class,
        ],
        'actions' => [
            'create' => CreateTag::class,
            'update' => UpdateTag::class,
            'delete' => DeleteTag::class,
        ],
        'admin' => [
            'title' => 'Tags',
            'group' => 'Veranstaltungen',
            'icon' => 'mdi mdi-tag',
        ],
    ],
    'organization' => [
        'model' => Organization::class,
    ],
    'district' => [
        'model' => District::class,
    ],
];
