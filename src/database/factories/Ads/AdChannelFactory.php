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

namespace Database\Factories\Ads;

use App\Models\Ads\AdChannel;
use App\Models\Places\City;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AdChannel> */
class AdChannelFactory extends Factory
{
    protected $model = AdChannel::class;

    /**
     * Erzeugt die Attribute eines Anzeigenkanals mit zufälligem Namen und daraus abgeleitetem Slug.
     *
     * Der Kanal wird einer neu erzeugten Gemeinde zugeordnet.
     *
     * @return array<string, mixed> Attribute für einen Anzeigenkanal
     */
    public function definition(): array
    {
        return [
            'name' => $name = fake()->sentence(2),
            'slug' => Str::slug($name),
            'city_id' => City::factory(),
        ];
    }
}
