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
use App\Events\Models\AdChannel\CreatedAdChannel;
use App\Events\Models\AdChannel\DeletedAdChannel;
use App\Events\Models\AdChannel\UpdatedAdChannel;
use App\Events\Models\AdConfig\CreatedAdConfig;
use App\Events\Models\AdConfig\DeletedAdConfig;
use App\Events\Models\AdConfig\UpdatedAdConfig;
use App\Events\Models\Attachment\UpdatedAttachment;
use App\Events\Models\Baptism\CreatedBaptism;
use App\Events\Models\Baptism\DeletedBaptism;
use App\Events\Models\Baptism\UpdatedBaptism;
use App\Events\Models\Booking\CreatedBooking;
use App\Events\Models\Booking\DeletedBooking;
use App\Events\Models\Booking\UpdatedBooking;
use App\Events\Models\City\CreatedCity;
use App\Events\Models\City\DeletedCity;
use App\Events\Models\City\UpdatedCity;
use App\Events\Models\Comment\CreatedComment;
use App\Events\Models\Comment\DeletedComment;
use App\Events\Models\Funeral\CreatedFuneral;
use App\Events\Models\Funeral\DeletedFuneral;
use App\Events\Models\Funeral\UpdatedFuneral;
use App\Events\Models\Location\CreatedLocation;
use App\Events\Models\Location\DeletedLocation;
use App\Events\Models\Location\UpdatedLocation;
use App\Events\Models\Parish\CreatedParish;
use App\Events\Models\Parish\DeletedParish;
use App\Events\Models\Parish\UpdatedParish;
use App\Events\Models\Pool\CreatedPool;
use App\Events\Models\Pool\DeletedPool;
use App\Events\Models\Pool\UpdatedPool;
use App\Events\Models\Poolmaster\CreatedPoolmaster;
use App\Events\Models\Poolmaster\DeletedPoolmaster;
use App\Events\Models\Poolmaster\UpdatedPoolmaster;
use App\Events\Models\Psalm\CreatedPsalm;
use App\Events\Models\Psalm\DeletedPsalm;
use App\Events\Models\Psalm\UpdatedPsalm;
use App\Events\Models\Replacement\CreatedReplacement;
use App\Events\Models\Replacement\DeletedReplacement;
use App\Events\Models\Replacement\UpdatedReplacement;
use App\Events\Models\SeatingRow\CreatedSeatingRow;
use App\Events\Models\SeatingRow\DeletedSeatingRow;
use App\Events\Models\SeatingRow\UpdatedSeatingRow;
use App\Events\Models\SeatingSection\CreatedSeatingSection;
use App\Events\Models\SeatingSection\DeletedSeatingSection;
use App\Events\Models\SeatingSection\UpdatedSeatingSection;
use App\Events\Models\ServiceGroup\CreatedServiceGroup;
use App\Events\Models\ServiceGroup\DeletedServiceGroup;
use App\Events\Models\ServiceGroup\UpdatedServiceGroup;
use App\Events\Models\Song\CreatedSong;
use App\Events\Models\Song\DeletedSong;
use App\Events\Models\Song\UpdatedSong;
use App\Events\Models\Songbook\CreatedSongbook;
use App\Events\Models\Songbook\DeletedSongbook;
use App\Events\Models\Songbook\UpdatedSongbook;
use App\Events\Models\StreetRange\CreatedStreetRange;
use App\Events\Models\StreetRange\DeletedStreetRange;
use App\Events\Models\StreetRange\UpdatedStreetRange;
use App\Events\Models\Tag\CreatedTag;
use App\Events\Models\Tag\DeletedTag;
use App\Events\Models\Tag\UpdatedTag;
use App\Events\Models\Team\CreatedTeam;
use App\Events\Models\Team\DeletedTeam;
use App\Events\Models\Team\UpdatedTeam;
use App\Events\Models\Wedding\CreatedWedding;
use App\Events\Models\Wedding\DeletedWedding;
use App\Events\Models\Wedding\UpdatedWedding;
use App\Http\Controllers\AdChannelController;
use App\Http\Controllers\AdConfigController;
use App\Http\Controllers\Api\AdChannelController as ApiAdChannelController;
use App\Http\Controllers\Api\AdConfigController as ApiAdConfigController;
use App\Http\Controllers\Api\AttachmentController as ApiAttachmentController;
use App\Http\Controllers\Api\BookingController as ApiBookingController;
use App\Http\Controllers\Api\CalendarEntryController as ApiCalendarEntryController;
use App\Http\Controllers\Api\CityController as ApiCityController;
use App\Http\Controllers\Api\LocationController as ApiLocationController;
use App\Http\Controllers\Api\ParishController as ApiParishController;
use App\Http\Controllers\Api\PoolController as ApiPoolController;
use App\Http\Controllers\Api\PoolmasterController as ApiPoolmasterController;
use App\Http\Controllers\Api\PsalmController as ApiPsalmController;
use App\Http\Controllers\Api\ReplacementController as ApiReplacementController;
use App\Http\Controllers\Api\SeatingRowController as ApiSeatingRowController;
use App\Http\Controllers\Api\SeatingSectionController as ApiSeatingSectionController;
use App\Http\Controllers\Api\ServiceGroupController as ApiServiceGroupController;
use App\Http\Controllers\Api\SongbookController as ApiSongbookController;
use App\Http\Controllers\Api\SongController as ApiSongController;
use App\Http\Controllers\Api\StreetRangeController as ApiStreetRangeController;
use App\Http\Controllers\Api\TagController as ApiTagController;
use App\Http\Controllers\Api\TeamController as ApiTeamController;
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
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
/**
 * Explizite Modulregistrierung für CRUD-Modelle der Anwendung.
 *
 * Jede Definition nennt Modell, Controller, Verträge, Aktionen, Ereignisse,
 * Routen, Inertia-Seiten, Verwaltungsmetadaten, Schlüssel, Beziehungen,
 * Validierungsregeln und das Verhalten des leeren Editor-Modells vollständig.
 */
use Illuminate\Support\Collection as SupportCollection;

return [
    'adchannel' => [
        'model' => AdChannel::class,
        'web_controller' => AdChannelController::class,
        'api_controller' => ApiAdChannelController::class,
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
        'events' => [
            'create' => CreatedAdChannel::class,
            'update' => UpdatedAdChannel::class,
            'delete' => DeletedAdChannel::class,
        ],
        'routes' => [
            'web' => [
                'admin.adchannels.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/werbekanaele/neu',
                    'action' => 'create',
                ],
                'admin.adchannel.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/werbekanal/{modelId}',
                    'action' => 'edit',
                ],
                'admin.adchannels.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/werbekanaele',
                    'action' => 'store',
                ],
                'admin.adchannel.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/werbekanal/{modelId}',
                    'action' => 'update',
                ],
                'admin.adchannel.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/werbekanal/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.adchannels.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/werbekanaele',
                    'action' => 'index',
                ],
                'api.adchannels.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/werbekanaele',
                    'action' => 'store',
                ],
                'api.adchannel.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/werbekanal/{modelId}',
                    'action' => 'update',
                ],
                'api.adchannel.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/werbekanal/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/AdChannel/Index',
            'editor' => 'Admin/AdChannel/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'adchannel',
            'plural' => 'adchannels',
            'prop' => 'adChannel',
            'input' => 'AdChannel',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|max:255',
            'city_id' => 'required|exists:cities,id',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'adconfig' => [
        'model' => AdConfig::class,
        'web_controller' => AdConfigController::class,
        'api_controller' => ApiAdConfigController::class,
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
        'events' => [
            'create' => CreatedAdConfig::class,
            'update' => UpdatedAdConfig::class,
            'delete' => DeletedAdConfig::class,
        ],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'AdConfig/Index',
            'editor' => 'AdConfig/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'adconfig',
            'plural' => 'adconfigs',
            'prop' => 'adConfig',
            'input' => 'AdConfig',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'service_id' => 'required|integer|exists:services,id',
            'slug' => 'required|string|max:255',
            'offset' => 'nullable|integer|min:0',
            'ad_text' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'attachment' => [
        'model' => Attachment::class,
        'web_controller' => AttachmentController::class,
        'api_controller' => ApiAttachmentController::class,
        'contracts' => [
            'update' => UpdatesAttachments::class,
        ],
        'actions' => [
            'update' => UpdateAttachment::class,
        ],
        'events' => [
            'update' => UpdatedAttachment::class,
        ],
        'routes' => [
            'web' => [
                'attachment.update' => [
                    'methods' => [
                        'POST',
                        'PATCH',
                    ],
                    'uri' => '/attachment/{modelId}',
                    'action' => 'update',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Attachment/Index',
            'editor' => 'Attachment/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'attachment',
            'plural' => 'attachments',
            'prop' => 'attachment',
            'input' => 'Attachment',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'attachmentuploadsession' => [
        'model' => AttachmentUploadSession::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/AttachmentUploadSession/Index',
            'editor' => 'Admin/AttachmentUploadSession/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'attachmentuploadsession',
            'plural' => 'attachmentuploadsessions',
            'prop' => 'attachmentUploadSession',
            'input' => 'AttachmentUploadSession',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'comment' => [
        'model' => Comment::class,
        'web_controller' => CommentController::class,
        'api_controller' => null,
        'contracts' => [
            'create' => CreatesComments::class,
            'delete' => DeletesComments::class,
        ],
        'actions' => [
            'create' => CreateComment::class,
            'delete' => DeleteComment::class,
        ],
        'events' => [
            'create' => CreatedComment::class,
            'delete' => DeletedComment::class,
        ],
        'routes' => [
            'web' => [
                'comment.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/kommentar',
                    'action' => 'store',
                ],
                'comment.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/kommentar/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Comment/Index',
            'editor' => 'Comment/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'comment',
            'plural' => 'comments',
            'prop' => 'comment',
            'input' => 'Comment',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'pool' => [
        'model' => Pool::class,
        'web_controller' => PoolController::class,
        'api_controller' => ApiPoolController::class,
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
        'events' => [
            'create' => CreatedPool::class,
            'update' => UpdatedPool::class,
            'delete' => DeletedPool::class,
        ],
        'routes' => [
            'web' => [
                'admin.pools.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pools',
                    'action' => 'index',
                ],
                'admin.pools.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pools/neu',
                    'action' => 'create',
                ],
                'admin.pool.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pool/{modelId}',
                    'action' => 'edit',
                ],
                'admin.pools.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/pools',
                    'action' => 'store',
                ],
                'admin.pool.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/pool/{modelId}',
                    'action' => 'update',
                ],
                'admin.pool.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/pool/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.pools.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/pools',
                    'action' => 'index',
                ],
                'api.pools.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/pools',
                    'action' => 'store',
                ],
                'api.pool.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/pool/{modelId}',
                    'action' => 'update',
                ],
                'api.pool.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/pool/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Pool/Index',
            'editor' => 'Admin/Pool/Editor',
        ],
        'admin' => [
            'title' => 'Vertretungs-Pools',
            'group' => 'Personen',
            'icon' => 'mdi mdi-pool',
            'route' => 'admin.pools.index',
            'ability' => 'index',
        ],
        'keys' => [
            'singular' => 'pool',
            'plural' => 'pools',
            'prop' => 'pool',
            'input' => 'Pool',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [
                'cities',
                'users',
            ],
            'editor' => [
                'cities',
                'users',
            ],
        ],
        'validation_rules' => [
            'name' => 'required|max:255',
            'groupable' => 'nullable|boolean',
            'contact' => 'nullable|string',
            'office' => 'nullable|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'users.*' => 'nullable|int|exists:users,id',
            'cities.*' => 'nullable|int|exists:cities,id',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [
                'cities' => SupportCollection::class,
                'users' => SupportCollection::class,
            ],
        ],
    ],
    'poolmaster' => [
        'model' => Poolmaster::class,
        'web_controller' => PoolmasterController::class,
        'api_controller' => ApiPoolmasterController::class,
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
        'events' => [
            'create' => CreatedPoolmaster::class,
            'update' => UpdatedPoolmaster::class,
            'delete' => DeletedPoolmaster::class,
        ],
        'routes' => [
            'web' => [
                'admin.poolmasters.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/poolmaster',
                    'action' => 'index',
                ],
                'admin.poolmasters.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/poolmaster/neu',
                    'action' => 'create',
                ],
                'admin.poolmaster.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/poolmaster/{modelId}',
                    'action' => 'edit',
                ],
                'admin.poolmasters.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/poolmaster',
                    'action' => 'store',
                ],
                'admin.poolmaster.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/poolmaster/{modelId}',
                    'action' => 'update',
                ],
                'admin.poolmaster.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/poolmaster/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.poolmasters.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/poolmaster',
                    'action' => 'index',
                ],
                'api.poolmasters.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/poolmaster',
                    'action' => 'store',
                ],
                'api.poolmaster.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/poolmaster/{modelId}',
                    'action' => 'update',
                ],
                'api.poolmaster.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/poolmaster/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Poolmaster/Index',
            'editor' => 'Admin/Poolmaster/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'poolmaster',
            'plural' => 'poolmasters',
            'prop' => 'poolmaster',
            'input' => 'Poolmaster',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'pool_id' => 'required|integer|exists:pools,id',
            'user_id' => 'required|integer|exists:users,id',
            'start' => 'required|date',
            'end' => 'required|date',
        ],
        'empty_model' => [
            'include_name' => false,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'replacement' => [
        'model' => Replacement::class,
        'web_controller' => ReplacementController::class,
        'api_controller' => ApiReplacementController::class,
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
        'events' => [
            'create' => CreatedReplacement::class,
            'update' => UpdatedReplacement::class,
            'delete' => DeletedReplacement::class,
        ],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Replacement/Index',
            'editor' => 'Replacement/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'replacement',
            'plural' => 'replacements',
            'prop' => 'replacement',
            'input' => 'Replacement',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'absence_id' => 'required|integer|exists:absences,id',
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'pool_id' => 'nullable|integer|exists:pools,id',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'psalm' => [
        'model' => Psalm::class,
        'web_controller' => PsalmController::class,
        'api_controller' => ApiPsalmController::class,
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
        'events' => [
            'create' => CreatedPsalm::class,
            'update' => UpdatedPsalm::class,
            'delete' => DeletedPsalm::class,
        ],
        'routes' => [
            'web' => [
                'admin.psalms.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/psalms',
                    'action' => 'index',
                ],
                'admin.psalms.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/psalms/neu',
                    'action' => 'create',
                ],
                'admin.psalm.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/psalm/{modelId}',
                    'action' => 'edit',
                ],
                'admin.psalms.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/psalms',
                    'action' => 'store',
                ],
                'admin.psalm.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/psalm/{modelId}',
                    'action' => 'update',
                ],
                'admin.psalm.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/psalm/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.psalms.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/psalms',
                    'action' => 'index',
                ],
                'api.psalms.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/psalms',
                    'action' => 'store',
                ],
                'api.psalm.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/psalm/{modelId}',
                    'action' => 'update',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Psalm/Index',
            'editor' => 'Admin/Psalm/PsalmEditor',
        ],
        'admin' => [
            'title' => 'Psalmen',
            'group' => 'Liturgie',
            'icon' => 'mdi mdi-hands-pray',
            'route' => 'admin.psalms.index',
            'ability' => 'viewAny',
        ],
        'keys' => [
            'singular' => 'psalm',
            'plural' => 'psalms',
            'prop' => 'psalm',
            'input' => 'Psalm',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'title' => 'required|string',
            'intro' => 'nullable|string',
            'text' => 'nullable|string',
            'copyrights' => 'nullable|string',
            'songbook' => 'nullable|string',
            'songbook_abbreviation' => 'nullable|string',
            'reference' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'song' => [
        'model' => Song::class,
        'web_controller' => SongController::class,
        'api_controller' => ApiSongController::class,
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
        'events' => [
            'create' => CreatedSong::class,
            'update' => UpdatedSong::class,
            'delete' => DeletedSong::class,
        ],
        'routes' => [
            'web' => [
                'admin.songs.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/lieder',
                    'action' => 'index',
                ],
                'admin.songs.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/lieder/neu',
                    'action' => 'create',
                ],
                'admin.song.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/lied/{modelId}',
                    'action' => 'edit',
                ],
                'admin.songs.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/lieder',
                    'action' => 'store',
                ],
                'admin.song.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/lied/{modelId}',
                    'action' => 'update',
                ],
                'admin.song.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/lied/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/Song/Index',
            'editor' => 'Admin/Song/SongEditor',
        ],
        'admin' => [
            'title' => 'Lieder',
            'group' => 'Liturgie',
            'icon' => 'mdi mdi-music',
            'route' => 'admin.songs.index',
            'ability' => 'viewAny',
        ],
        'keys' => [
            'singular' => 'song',
            'plural' => 'songs',
            'prop' => 'song',
            'input' => 'Song',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [
                'verses',
                'songbooks',
            ],
        ],
        'validation_rules' => [
            'title' => 'required|string',
            'refrain' => 'nullable|string',
            'copyrights' => 'nullable|string',
            'key' => 'nullable|string',
            'measure' => 'nullable|string',
            'note_length' => 'nullable|string',
            'notation' => 'nullable|string',
            'refrain_notation' => 'nullable|string',
            'refrain_text_notation' => 'nullable|string',
            'verses.*.number' => 'nullable',
            'verses.*.text' => 'nullable|string',
            'verses.*.refrain_before' => 'nullable|bool',
            'verses.*.refrain_after' => 'nullable|bool',
            'verses.*.notation' => 'nullable|string',
            'songbooks.*.code' => 'nullable|string',
            'songbooks.*.pivot.songbook_id' => 'nullable|int|exists:songbooks,id',
            'songbooks.*.pivot.reference' => 'nullable|string',
            'songbooks.*.pivot.color' => 'nullable|string',
            'alt_eg' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'title' => '',
                'refrain' => '',
                'copyrights' => '',
                'key' => '',
                'measure' => '',
                'note_length' => '',
                'prolog' => '',
                'notation' => '',
                'refrain_notation' => '',
                'refrain_text_notation' => '',
                'alt_eg' => '',
            ],
            'relations' => [
                'verses' => EloquentCollection::class,
                'songbooks' => EloquentCollection::class,
            ],
        ],
    ],
    'songbook' => [
        'model' => Songbook::class,
        'web_controller' => SongbookController::class,
        'api_controller' => ApiSongbookController::class,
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
        'events' => [
            'create' => CreatedSongbook::class,
            'update' => UpdatedSongbook::class,
            'delete' => DeletedSongbook::class,
        ],
        'routes' => [
            'web' => [
                'admin.songbooks.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/liederbuecher',
                    'action' => 'index',
                ],
                'admin.songbooks.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/liederbuecher/neu',
                    'action' => 'create',
                ],
                'admin.songbook.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/liederbuch/{modelId}',
                    'action' => 'edit',
                ],
                'admin.songbooks.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/liederbuecher',
                    'action' => 'store',
                ],
                'admin.songbook.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/liederbuch/{modelId}',
                    'action' => 'update',
                ],
                'admin.songbook.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/liederbuch/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.songbooks.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/liederbuecher',
                    'action' => 'index',
                ],
                'api.songbooks.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/liederbuecher',
                    'action' => 'store',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Songbook/Index',
            'editor' => 'Admin/Songbook/SongbookEditor',
        ],
        'admin' => [
            'title' => 'Liederbücher',
            'group' => 'Liturgie',
            'icon' => 'mdi mdi-book-music-outline',
            'route' => 'admin.songbooks.index',
            'ability' => 'index',
        ],
        'keys' => [
            'singular' => 'songbook',
            'plural' => 'songbooks',
            'prop' => 'songbook',
            'input' => 'Songbook',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|string',
            'code' => 'required|string',
            'isbn' => 'nullable|string',
            'description' => 'nullable|string',
            'image' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'location' => [
        'model' => Location::class,
        'web_controller' => LocationController::class,
        'api_controller' => ApiLocationController::class,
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
        'events' => [
            'create' => CreatedLocation::class,
            'update' => UpdatedLocation::class,
            'delete' => DeletedLocation::class,
        ],
        'routes' => [
            'web' => [
                'admin.locations.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/orte',
                    'action' => 'index',
                ],
                'admin.locations.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/orte/neu',
                    'action' => 'create',
                ],
                'admin.location.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/ort/{modelId}',
                    'action' => 'edit',
                ],
                'admin.locations.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/orte',
                    'action' => 'store',
                ],
                'admin.location.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/ort/{modelId}',
                    'action' => 'update',
                ],
                'admin.location.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/ort/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.locations.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/orte',
                    'action' => 'index',
                ],
                'api.locations.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/orte',
                    'action' => 'store',
                ],
                'api.location.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/ort/{modelId}',
                    'action' => 'update',
                ],
                'api.location.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/ort/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Location/Index',
            'editor' => 'Admin/Location/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'location',
            'plural' => 'locations',
            'prop' => 'location',
            'input' => 'Location',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|max:255',
            'city_id' => 'required|exists:cities,id',
            'default_time' => 'nullable|date_format:H:i',
            'cc_default_location' => 'nullable|string',
            'alternate_location_id' => 'nullable|int|exists:locations,id',
            'general_location_name' => 'nullable|string',
            'at_text' => 'nullable|string',
            'instructions' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'offeringsettlement' => [
        'model' => OfferingSettlement::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/OfferingSettlement/Index',
            'editor' => 'Admin/OfferingSettlement/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'offeringsettlement',
            'plural' => 'offeringsettlements',
            'prop' => 'offeringSettlement',
            'input' => 'OfferingSettlement',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'offeringsettlementcorrection' => [
        'model' => OfferingSettlementCorrection::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/OfferingSettlementCorrection/Index',
            'editor' => 'Admin/OfferingSettlementCorrection/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'offeringsettlementcorrection',
            'plural' => 'offeringsettlementcorrections',
            'prop' => 'offeringSettlementCorrection',
            'input' => 'OfferingSettlementCorrection',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'parish' => [
        'model' => Parish::class,
        'web_controller' => ParishController::class,
        'api_controller' => ApiParishController::class,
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
        'events' => [
            'create' => CreatedParish::class,
            'update' => UpdatedParish::class,
            'delete' => DeletedParish::class,
        ],
        'routes' => [
            'web' => [
                'admin.parishes.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pfarraemter',
                    'action' => 'index',
                ],
                'admin.parishes.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pfarraemter/neu',
                    'action' => 'create',
                ],
                'admin.parish.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/pfarramt/{modelId}',
                    'action' => 'edit',
                ],
                'admin.parishes.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/pfarraemter',
                    'action' => 'store',
                ],
                'admin.parish.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/pfarramt/{modelId}',
                    'action' => 'update',
                ],
                'admin.parish.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/pfarramt/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.parishes.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/pfarraemter',
                    'action' => 'index',
                ],
                'api.parishes.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/pfarraemter',
                    'action' => 'store',
                ],
                'api.parish.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/pfarramt/{modelId}',
                    'action' => 'update',
                ],
                'api.parish.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/pfarramt/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Parish/Index',
            'editor' => 'Admin/Parish/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'parish',
            'plural' => 'parishes',
            'prop' => 'parish',
            'input' => 'Parish',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'city_id' => 'required|int|exists:cities,id',
            'name' => 'required|string',
            'code' => 'required|string',
            'congregation_name' => 'nullable|string',
            'congregation_url' => 'nullable|string',
            'address' => 'nullable|string',
            'zip' => 'nullable|zip',
            'city' => 'nullable|string',
            'phone' => 'nullable|phone_number',
            'email' => 'nullable|email',
            'assistant' => 'nullable|string',
            'opening_hours' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'team' => [
        'model' => Team::class,
        'web_controller' => TeamController::class,
        'api_controller' => ApiTeamController::class,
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
        'events' => [
            'create' => CreatedTeam::class,
            'update' => UpdatedTeam::class,
            'delete' => DeletedTeam::class,
        ],
        'routes' => [
            'web' => [
                'admin.teams.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/teams',
                    'action' => 'index',
                ],
                'admin.teams.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/teams/neu',
                    'action' => 'create',
                ],
                'admin.team.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/team/{modelId}',
                    'action' => 'edit',
                ],
                'admin.teams.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/teams',
                    'action' => 'store',
                ],
                'admin.team.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/team/{modelId}',
                    'action' => 'update',
                ],
                'admin.team.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/team/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.teams.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/teams',
                    'action' => 'index',
                ],
                'api.teams.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/teams',
                    'action' => 'store',
                ],
                'api.team.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/team/{modelId}',
                    'action' => 'update',
                ],
                'api.team.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/team/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Teams/Index',
            'editor' => 'Teams/TeamEditor',
        ],
        'admin' => [
            'title' => 'Teams',
            'group' => 'Personen',
            'icon' => 'mdi mdi-account-multiple',
            'route' => 'admin.teams.index',
            'ability' => 'index',
        ],
        'keys' => [
            'singular' => 'team',
            'plural' => 'teams',
            'prop' => 'team',
            'input' => 'Team',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [
                'city',
                'users',
            ],
            'editor' => [
                'city',
                'users',
            ],
        ],
        'validation_rules' => [
            'name' => 'required|string',
            'city_id' => 'required|int|exists:cities,id',
            'users' => 'nullable|array',
            'users.*' => 'nullable|int|exists:users,id',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'users' => [],
            ],
            'relations' => [],
        ],
    ],
    'twofactorrecoveryaudit' => [
        'model' => TwoFactorRecoveryAudit::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/TwoFactorRecoveryAudit/Index',
            'editor' => 'Admin/TwoFactorRecoveryAudit/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'twofactorrecoveryaudit',
            'plural' => 'twofactorrecoveryaudits',
            'prop' => 'twoFactorRecoveryAudit',
            'input' => 'TwoFactorRecoveryAudit',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'calendardefinition' => [
        'model' => CalendarDefinition::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/CalendarDefinition/Index',
            'editor' => 'Admin/CalendarDefinition/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'calendardefinition',
            'plural' => 'calendardefinitions',
            'prop' => 'calendarDefinition',
            'input' => 'CalendarDefinition',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'calendarentry' => [
        'model' => CalendarEntry::class,
        'web_controller' => null,
        'api_controller' => ApiCalendarEntryController::class,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [
                'api.calendarentries.index' => [
                    'methods' => ['GET', 'HEAD'],
                    'uri' => '/api',
                    'action' => 'index',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/CalendarEntry/Index',
            'editor' => 'Admin/CalendarEntry/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'calendarentry',
            'plural' => 'calendarentries',
            'prop' => 'calendarEntry',
            'input' => 'CalendarEntry',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'city' => [
        'model' => City::class,
        'web_controller' => CityController::class,
        'api_controller' => ApiCityController::class,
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
        'events' => [
            'create' => CreatedCity::class,
            'update' => UpdatedCity::class,
            'delete' => DeletedCity::class,
        ],
        'routes' => [
            'web' => [
                'admin.cities.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kirchengemeinden',
                    'action' => 'index',
                ],
                'admin.cities.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kirchengemeinden/neu',
                    'action' => 'create',
                ],
                'admin.city.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kirchengemeinde/{modelId}',
                    'action' => 'edit',
                ],
                'admin.cities.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/kirchengemeinden',
                    'action' => 'store',
                ],
                'admin.city.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/kirchengemeinde/{modelId}',
                    'action' => 'update',
                ],
                'admin.city.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/kirchengemeinde/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.cities.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/kirchengemeinden',
                    'action' => 'index',
                ],
                'api.cities.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/kirchengemeinden',
                    'action' => 'store',
                ],
                'api.city.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/kirchengemeinde/{modelId}',
                    'action' => 'update',
                ],
                'api.city.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/kirchengemeinde/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/City/Index',
            'editor' => 'Admin/City/Editor',
        ],
        'admin' => [
            'title' => 'Kirchengemeinden',
            'group' => 'Orte',
            'icon' => 'mdi mdi-church',
            'route' => 'admin.cities.index',
            'ability' => 'index',
        ],
        'keys' => [
            'singular' => 'city',
            'plural' => 'cities',
            'prop' => 'city',
            'input' => 'City',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|max:255',
            'public_events_calendar_url' => 'nullable',
            'default_offering_goal' => 'nullable',
            'default_offering_description' => 'nullable',
            'default_funeral_offering_goal' => 'nullable',
            'default_funeral_offering_description' => 'nullable',
            'default_wedding_offering_goal' => 'nullable',
            'default_wedding_offering_description' => 'nullable',
            'op_domain' => 'nullable',
            'op_customer_key' => 'nullable',
            'op_customer_token' => 'nullable',
            'podcast_title' => 'nullable|string',
            'podcast_logo' => 'nullable|string',
            'sermon_default_image' => 'nullable|string',
            'homepage' => 'nullable|string',
            'podcast_owner_name' => 'nullable|string',
            'podcast_owner_email' => 'nullable|string',
            'google_auth_code' => 'nullable|string',
            'google_access_token' => 'nullable|string',
            'google_refresh_token' => 'nullable|string',
            'youtube_channel_url' => 'nullable|string',
            'konfiapp_apikey' => 'nullable|string',
            'youtube_active_stream_id' => 'nullable|string',
            'youtube_passive_stream_id' => 'nullable|string',
            'youtube_auto_startstop' => 'nullable|int',
            'youtube_cutoff_days' => 'nullable|int',
            'default_offering_url' => 'nullable|string',
            'offering_certificate_email' => 'nullable|email',
            'electronic_offering_signatures' => 'nullable|boolean',
            'youtube_self_declared_for_children' => 'nullable|int',
            'communiapp_url' => 'nullable|string',
            'communiapp_token' => 'nullable|string',
            'communiapp_default_group_id' => 'nullable|int',
            'communiapp_use_outlook' => 'nullable|int',
            'communiapp_use_op' => 'nullable|int',
            'konfiapp_default_type' => 'nullable|string',
            'official_name' => 'nullable|string',
            'default_ministries' => 'nullable',
            'iban' => 'nullable|string',
            'bic' => 'nullable|string',
            'is_org' => 'nullable|bool',
            'parent_id' => 'nullable|int|exists:cities,id',
            'childIds' => 'nullable|array',
            'childIds.*' => 'nullable|int|exists:cities,id',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'default_ministries' => [],
            ],
            'relations' => [],
        ],
    ],
    'streetrange' => [
        'model' => StreetRange::class,
        'web_controller' => StreetRangeController::class,
        'api_controller' => ApiStreetRangeController::class,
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
        'events' => [
            'create' => CreatedStreetRange::class,
            'update' => UpdatedStreetRange::class,
            'delete' => DeletedStreetRange::class,
        ],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'StreetRange/Index',
            'editor' => 'StreetRange/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'streetrange',
            'plural' => 'streetranges',
            'prop' => 'streetRange',
            'input' => 'StreetRange',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'parish_id' => 'required|integer|exists:parishes,id',
            'name' => 'required|string|max:255',
            'odd_start' => 'nullable|integer|min:0',
            'odd_end' => 'nullable|integer|min:0',
            'even_start' => 'nullable|integer|min:0',
            'even_end' => 'nullable|integer|min:0',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'baptism' => [
        'model' => Baptism::class,
        'web_controller' => BaptismController::class,
        'api_controller' => null,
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
        'events' => [
            'create' => CreatedBaptism::class,
            'update' => UpdatedBaptism::class,
            'delete' => DeletedBaptism::class,
        ],
        'routes' => [
            'web' => [
                'baptisms.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/baptisms/create',
                    'action' => 'create',
                ],
                'baptisms.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/baptisms/{modelId}',
                    'action' => 'edit',
                ],
                'baptisms.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/baptisms/{modelId}',
                    'action' => 'update',
                ],
                'baptisms.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/baptisms/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Baptism/Index',
            'editor' => 'Rites/BaptismEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'baptism',
            'plural' => 'baptisms',
            'prop' => 'baptism',
            'input' => 'Baptism',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [
                'attachments',
            ],
        ],
        'validation_rules' => [
            'service' => 'nullable|exists:services,id',
            'service_id' => 'nullable|exists:services,id',
            'candidate_name' => 'required|string',
            'candidate_email' => 'nullable|email',
            'candidate_address' => 'nullable|string',
            'candidate_zip' => 'nullable|string',
            'candidate_city' => 'nullable|string',
            'candidate_phone' => 'nullable|string',
            'pronoun_set' => 'nullable|string',
            'city_id' => 'required|integer|exists:cities,id',
            'first_contact_on' => 'nullable|date_format:d.m.Y',
            'first_contact_with' => 'nullable|string',
            'appointment' => 'nullable|date_format:d.m.Y H:i',
            'registered' => 'nullable|integer|between:0,1',
            'signed' => 'nullable|integer|between:0,1',
            'docs_ready' => 'nullable|integer|between:0,1',
            'docs_where' => 'nullable|string',
            'text' => 'nullable|string',
            'notes' => 'nullable|string',
            'processed' => 'nullable|integer|between:0,1',
            'needs_dimissorial' => 'nullable|integer|between:0,1',
            'dimissorial_issuer' => 'nullable|string',
            'dimissorial_requested' => 'nullable|date_format:d.m.Y',
            'dimissorial_received' => 'nullable|date_format:d.m.Y',
            'dob' => 'nullable|date_format:d.m.Y',
            'birth_place' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'candidate_name' => '',
                'candidate_address' => '',
                'candidate_zip' => '',
                'candidate_city' => '',
                'candidate_email' => '',
                'candidate_phone' => '',
                'first_contact_with' => '',
                'registered' => 0,
                'signed' => 0,
                'docs_ready' => 0,
                'docs_where' => '',
                'text' => '',
                'notes' => '',
                'processed' => 0,
            ],
            'relations' => [],
        ],
    ],
    'funeral' => [
        'model' => Funeral::class,
        'web_controller' => FuneralController::class,
        'api_controller' => null,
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
        'events' => [
            'create' => CreatedFuneral::class,
            'update' => UpdatedFuneral::class,
            'delete' => DeletedFuneral::class,
        ],
        'routes' => [
            'web' => [
                'funerals.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/funerals/create',
                    'action' => 'create',
                ],
                'funerals.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/funerals/{modelId}',
                    'action' => 'edit',
                ],
                'funerals.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/funerals/{modelId}',
                    'action' => 'update',
                ],
                'funerals.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/funerals/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Funeral/Index',
            'editor' => 'Rites/FuneralEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'funeral',
            'plural' => 'funerals',
            'prop' => 'funeral',
            'input' => 'Funeral',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [
                'attachments',
                'service.pastors',
                'service.sermon',
            ],
        ],
        'validation_rules' => [
            'service_id' => 'required|int|exists:services,id',
            'buried_name' => 'required|string',
            'buried_address' => 'nullable|string',
            'buried_zip' => 'nullable|zip',
            'buried_city' => 'nullable|string',
            'pronoun_set' => 'nullable|string',
            'text' => 'nullable|string',
            'type' => 'nullable|string',
            'relative_name' => 'nullable|string',
            'relative_address' => 'nullable|string',
            'relative_zip' => 'nullable|zip',
            'relative_city' => 'nullable|string',
            'relative_contact_data' => 'nullable|string',
            'wake_location' => 'nullable|string',
            'wake' => 'nullable|date_format:d.m.Y',
            'dob' => 'nullable|date_format:d.m.Y',
            'dod' => 'nullable|date_format:d.m.Y',
            'announcement' => 'nullable|date_format:d.m.Y',
            'appointment' => 'nullable|date_format:d.m.Y H:i',
            'spouse' => 'nullable|string',
            'parents' => 'nullable|string',
            'children' => 'nullable|string',
            'further_family' => 'nullable|string',
            'baptism' => 'nullable|string',
            'confirmation' => 'nullable|string',
            'undertaker' => 'nullable|string',
            'eulogies' => 'nullable|string',
            'notes' => 'nullable|string',
            'announcements' => 'nullable|string',
            'childhood' => 'nullable|string',
            'profession' => 'nullable|string',
            'family' => 'nullable|string',
            'further_life' => 'nullable|string',
            'faith' => 'nullable|string',
            'events' => 'nullable|string',
            'character' => 'nullable|string',
            'death' => 'nullable|string',
            'life' => 'nullable|string',
            'attending' => 'nullable|string',
            'quotes' => 'nullable|string',
            'spoken_name' => 'nullable|string',
            'professional_life' => 'nullable|string',
            'birth_place' => 'nullable|string',
            'death_place' => 'nullable|string',
            'processed' => 'nullable|integer|between:0,1',
            'needs_dimissorial' => 'nullable|integer|between:0,1',
            'dimissorial_issuer' => 'nullable|string',
            'dimissorial_requested' => 'nullable|date_format:d.m.Y',
            'dimissorial_received' => 'nullable|date_format:d.m.Y',
            'birth_name' => 'nullable|string',
            'appointment_address' => 'nullable|string',
            'baptism_date' => 'nullable|date_format:d.m.Y',
            'confirmation_date' => 'nullable|date_format:d.m.Y',
            'confirmation_text' => 'nullable|string',
            'wedding_date' => 'nullable|date_format:d.m.Y',
            'wedding_text' => 'nullable|string',
            'dod_spouse' => 'nullable|date_format:d.m.Y',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'buried_name' => '',
                'buried_address' => '',
                'buried_zip' => '',
                'buried_city' => '',
                'pronoun_set' => '',
                'text' => '',
                'type' => 'Erdbestattung',
                'relative_name' => '',
                'relative_address' => '',
                'relative_zip' => '',
                'relative_city' => '',
                'relative_contact_data' => '',
                'wake_location' => '',
                'spouse' => '',
                'parents' => '',
                'children' => '',
                'further_family' => '',
                'baptism' => '',
                'confirmation' => '',
                'undertaker' => '',
                'eulogies' => '',
                'notes' => '',
                'announcements' => '',
                'childhood' => '',
                'profession' => '',
                'family' => '',
                'further_life' => '',
                'faith' => '',
                'events' => '',
                'character' => '',
                'death' => '',
                'life' => '',
                'attending' => '',
                'quotes' => '',
                'spoken_name' => '',
                'professional_life' => '',
                'birth_place' => '',
                'death_place' => '',
                'processed' => 0,
                'needs_dimissorial' => 0,
                'dimissorial_issuer' => '',
                'birth_name' => '',
                'appointment_address' => '',
                'confirmation_text' => '',
                'wedding_text' => '',
            ],
            'relations' => [],
        ],
    ],
    'wedding' => [
        'model' => Wedding::class,
        'web_controller' => WeddingController::class,
        'api_controller' => null,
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
        'events' => [
            'create' => CreatedWedding::class,
            'update' => UpdatedWedding::class,
            'delete' => DeletedWedding::class,
        ],
        'routes' => [
            'web' => [
                'weddings.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/weddings/create',
                    'action' => 'create',
                ],
                'weddings.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/weddings/{modelId}',
                    'action' => 'edit',
                ],
                'weddings.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/weddings/{modelId}',
                    'action' => 'update',
                ],
                'weddings.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/weddings/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Wedding/Index',
            'editor' => 'Rites/WeddingEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'wedding',
            'plural' => 'weddings',
            'prop' => 'wedding',
            'input' => 'Wedding',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [
                'attachments',
                'service.pastors',
            ],
        ],
        'validation_rules' => [
            'service' => 'nullable|exists:services,id',
            'service_id' => 'nullable|exists:services,id',
            'spouse1_name' => 'required|string',
            'spouse1_birth_name' => 'nullable|string',
            'pronoun_set1' => 'nullable|string',
            'spouse1_phone' => 'nullable|phone_number',
            'spouse1_email' => 'nullable|email',
            'spouse2_name' => 'required|string',
            'spouse2_birth_name' => 'nullable|string',
            'spouse2_phone' => 'nullable|phone_number',
            'spouse2_email' => 'nullable|email',
            'pronoun_set2' => 'nullable|string',
            'text' => 'nullable|string',
            'registered' => 'nullable|bool',
            'signed' => 'nullable|bool',
            'docs_ready' => 'nullable|bool',
            'docs_where' => 'nullable|string',
            'appointment' => 'nullable|date_format:d.m.Y H:i',
            'spouse1_dob' => 'nullable|date_format:d.m.Y',
            'spouse1_address' => 'nullable|string',
            'spouse1_zip' => 'nullable|string',
            'spouse1_city' => 'nullable|string',
            'spouse1_needs_dimissorial' => 'nullable|int',
            'spouse1_dimissorial_issuer' => 'nullable|string',
            'spouse1_dimissorial_requested' => 'nullable|date_format:d.m.Y',
            'spouse1_dimissorial_received' => 'nullable|date_format:d.m.Y',
            'spouse2_dob' => 'nullable|date_format:d.m.Y',
            'spouse2_address' => 'nullable|string',
            'spouse2_zip' => 'nullable|string',
            'spouse2_city' => 'nullable|string',
            'spouse2_needs_dimissorial' => 'nullable|int',
            'spouse2_dimissorial_issuer' => 'nullable|string',
            'spouse2_dimissorial_requested' => 'nullable|date_format:d.m.Y',
            'spouse2_dimissorial_received' => 'nullable|date_format:d.m.Y',
            'needs_permission' => 'nullable|int',
            'permission_requested' => 'nullable|date_format:d.m.Y',
            'permission_received' => 'nullable|date_format:d.m.Y',
            'music' => 'nullable|string',
            'gift' => 'nullable|string',
            'flowers' => 'nullable|string',
            'docs_format' => 'nullable|int',
            'notes' => 'nullable|string',
            'processed' => 'nullable|integer|between:0,1',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'spouse1_name' => '',
                'spouse1_birth_name' => '',
                'spouse1_email' => '',
                'spouse1_phone' => '',
                'spouse2_name' => '',
                'spouse2_birth_name' => '',
                'spouse2_email' => '',
                'spouse2_phone' => '',
                'text' => '',
                'registered' => 0,
                'registration_document' => '',
                'signed' => 0,
                'docs_ready' => 0,
                'docs_where' => '',
                'notes' => '',
                'music' => '',
                'gift' => '',
                'flowers' => '',
                'docs_format' => 0,
                'needs_permission' => 0,
                'processed' => 0,
            ],
            'relations' => [],
        ],
    ],
    'booking' => [
        'model' => Booking::class,
        'web_controller' => BookingController::class,
        'api_controller' => ApiBookingController::class,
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
        'events' => [
            'create' => CreatedBooking::class,
            'update' => UpdatedBooking::class,
            'delete' => DeletedBooking::class,
        ],
        'routes' => [
            'web' => [
                'booking.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/anmeldung',
                    'action' => 'store',
                ],
                'booking.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/anmeldung/{modelId}',
                    'action' => 'edit',
                ],
                'booking.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/anmeldung/{modelId}',
                    'action' => 'update',
                ],
                'booking.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/anmeldung/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.booking.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/booking/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Booking/Index',
            'editor' => 'Service/Registrations/BookingEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'booking',
            'plural' => 'bookings',
            'prop' => 'booking',
            'input' => 'Booking',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'service_id' => 'required|int|exists:services,id',
            'code' => 'nullable|string',
            'name' => 'required|string',
            'first_name' => 'nullable|string',
            'contact' => 'required|string',
            'number' => [
                'required',
                'int',
                'min:1',
            ],
            'fixed_seat' => [
                'nullable',
                'string',
            ],
            'override_seats' => 'nullable|int',
            'override_split' => 'nullable|string',
            'email' => 'nullable|email',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'name' => '',
                'first_name' => '',
                'contact' => '',
                'email' => '',
                'number' => 1,
                'fixed_seat' => '',
                'override_seats' => '',
                'override_split' => '',
            ],
            'relations' => [],
        ],
    ],
    'seatingrow' => [
        'model' => SeatingRow::class,
        'web_controller' => SeatingRowController::class,
        'api_controller' => ApiSeatingRowController::class,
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
        'events' => [
            'create' => CreatedSeatingRow::class,
            'update' => UpdatedSeatingRow::class,
            'delete' => DeletedSeatingRow::class,
        ],
        'routes' => [
            'web' => [
                'seatingRow.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/ort/{location}/reihe',
                    'action' => 'create',
                ],
                'seatingRow.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/reihe/{modelId}',
                    'action' => 'edit',
                ],
                'seatingRow.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/reihe',
                    'action' => 'store',
                ],
                'seatingRow.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/reihe/{modelId}',
                    'action' => 'update',
                ],
                'seatingRow.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/reihe/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.seatingRows.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/reihen',
                    'action' => 'index',
                ],
                'api.seatingRows.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/reihen',
                    'action' => 'store',
                ],
                'api.seatingRow.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/reihe/{modelId}',
                    'action' => 'update',
                ],
                'api.seatingRow.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/reihe/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'SeatingRow/Index',
            'editor' => 'Admin/Location/SeatingRowEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'seatingRow',
            'plural' => 'seatingRows',
            'prop' => 'seatingRow',
            'input' => 'SeatingRow',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'seating_section_id' => 'required|int|exists:seating_sections,id',
            'title' => 'required|regex:/[0-9]+/i',
            'divides_into' => 'nullable|int',
            'seats' => 'nullable|int',
            'spacing' => 'nullable|int',
            'split' => 'nullable|string|regex:/^((\\d+)(,\\s*\\d+)+)$/i',
            'color' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'seats' => 1,
                'divides_into' => 1,
                'spacing' => 0,
                'split' => '',
                'color' => '',
            ],
            'relations' => [],
        ],
    ],
    'seatingsection' => [
        'model' => SeatingSection::class,
        'web_controller' => SeatingSectionController::class,
        'api_controller' => ApiSeatingSectionController::class,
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
        'events' => [
            'create' => CreatedSeatingSection::class,
            'update' => UpdatedSeatingSection::class,
            'delete' => DeletedSeatingSection::class,
        ],
        'routes' => [
            'web' => [
                'seatingSection.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/ort/{location}/bereich',
                    'action' => 'create',
                ],
                'seatingSection.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/bereich/{modelId}',
                    'action' => 'edit',
                ],
                'seatingSection.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/bereich',
                    'action' => 'store',
                ],
                'seatingSection.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/bereich/{modelId}',
                    'action' => 'update',
                ],
                'seatingSection.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/bereich/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.seatingSections.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/bereiche',
                    'action' => 'index',
                ],
                'api.seatingSections.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/bereiche',
                    'action' => 'store',
                ],
                'api.seatingSection.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/bereich/{modelId}',
                    'action' => 'update',
                ],
                'api.seatingSection.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/bereich/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'SeatingSection/Index',
            'editor' => 'Admin/Location/SeatingSectionEditor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'seatingSection',
            'plural' => 'seatingSections',
            'prop' => 'seatingSection',
            'input' => 'SeatingSection',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'location_id' => 'required|int|exists:locations,id',
            'title' => 'required|string',
            'seating_model' => 'nullable|string',
            'priority' => 'nullable|int',
            'color' => 'nullable|string',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [
                'seating_model' => 'App\\Seating\\RowBasedSeatingModel',
                'priority' => 1,
                'color' => '',
            ],
            'relations' => [],
        ],
    ],
    'servicegroup' => [
        'model' => ServiceGroup::class,
        'web_controller' => ServiceGroupController::class,
        'api_controller' => ApiServiceGroupController::class,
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
        'events' => [
            'create' => CreatedServiceGroup::class,
            'update' => UpdatedServiceGroup::class,
            'delete' => DeletedServiceGroup::class,
        ],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'ServiceGroup/Index',
            'editor' => 'ServiceGroup/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'servicegroup',
            'plural' => 'servicegroups',
            'prop' => 'serviceGroup',
            'input' => 'ServiceGroup',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|string|max:255',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'tag' => [
        'model' => Tag::class,
        'web_controller' => TagController::class,
        'api_controller' => ApiTagController::class,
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
        'events' => [
            'create' => CreatedTag::class,
            'update' => UpdatedTag::class,
            'delete' => DeletedTag::class,
        ],
        'routes' => [
            'web' => [
                'admin.tags.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kennzeichnungen',
                    'action' => 'index',
                ],
                'admin.tags.create' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kennzeichnungen/neu',
                    'action' => 'create',
                ],
                'admin.tag.edit' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/admin/kennzeichnung/{modelId}',
                    'action' => 'edit',
                ],
                'admin.tags.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/admin/kennzeichnungen',
                    'action' => 'store',
                ],
                'admin.tag.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/admin/kennzeichnung/{modelId}',
                    'action' => 'update',
                ],
                'admin.tag.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/admin/kennzeichnung/{modelId}',
                    'action' => 'destroy',
                ],
            ],
            'api' => [
                'api.tags.index' => [
                    'methods' => [
                        'GET',
                        'HEAD',
                    ],
                    'uri' => '/api/kennzeichnungen',
                    'action' => 'index',
                ],
                'api.tags.store' => [
                    'methods' => [
                        'POST',
                    ],
                    'uri' => '/api/kennzeichnungen',
                    'action' => 'store',
                ],
                'api.tag.update' => [
                    'methods' => [
                        'PATCH',
                        'PUT',
                    ],
                    'uri' => '/api/kennzeichnung/{modelId}',
                    'action' => 'update',
                ],
                'api.tag.destroy' => [
                    'methods' => [
                        'DELETE',
                    ],
                    'uri' => '/api/kennzeichnung/{modelId}',
                    'action' => 'destroy',
                ],
            ],
        ],
        'vue' => [
            'index' => 'Admin/Tag/Index',
            'editor' => 'Admin/Tag/Editor',
        ],
        'admin' => [
            'title' => 'Tags',
            'group' => 'Veranstaltungen',
            'icon' => 'mdi mdi-tag',
            'route' => 'admin.tags.index',
            'ability' => 'index',
        ],
        'keys' => [
            'singular' => 'tag',
            'plural' => 'tags',
            'prop' => 'tag',
            'input' => 'Tag',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [
            'name' => 'required|max:255',
            'code' => 'nullable|max:255',
        ],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'organization' => [
        'model' => Organization::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/Organization/Index',
            'editor' => 'Admin/Organization/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'organization',
            'plural' => 'organizations',
            'prop' => 'organization',
            'input' => 'Organization',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
    'district' => [
        'model' => District::class,
        'web_controller' => null,
        'api_controller' => null,
        'contracts' => [],
        'actions' => [],
        'events' => [],
        'routes' => [
            'web' => [],
            'api' => [],
        ],
        'vue' => [
            'index' => 'Admin/District/Index',
            'editor' => 'Admin/District/Editor',
        ],
        'admin' => null,
        'keys' => [
            'singular' => 'district',
            'plural' => 'districts',
            'prop' => 'district',
            'input' => 'District',
            'route' => 'id',
        ],
        'relations' => [
            'index' => [],
            'editor' => [],
        ],
        'validation_rules' => [],
        'empty_model' => [
            'include_name' => true,
            'defaults' => [],
            'relations' => [],
        ],
    ],
];
