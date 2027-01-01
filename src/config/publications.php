<?php

use App\Publications\Adapters\CommuniAppPublicationAdapter;
use App\Publications\Adapters\StoryPublicationAdapter;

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

return [
    'adapters' => [
        'story' => StoryPublicationAdapter::class,
        'communiapp' => CommuniAppPublicationAdapter::class,
    ],
];
