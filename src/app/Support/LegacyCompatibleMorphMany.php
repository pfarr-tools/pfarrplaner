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

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Polymorphe Beziehung, die neben dem Alias auch historische FQCN-Werte liest.
 *
 * Neue Datensätze werden weiterhin über die registrierte Morph-Map mit dem
 * stabilen Alias angelegt. Abfragen und Eager Loading berücksichtigen jedoch
 * zusätzlich bestehende FQCN- und Altklassen-Werte, bis alle Daten migriert
 * oder zurückgerollt sind.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphMany<TRelatedModel, TDeclaringModel>
 */
final class LegacyCompatibleMorphMany extends MorphMany
{
    /**
     * Ermittelt alle zulässigen gespeicherten Morph-Typen des Elternmodells.
     *
     * @return list<string> Kanonischer Alias sowie kompatible FQCN-Werte.
     */
    private function allowedMorphTypes(): array
    {
        return MorphMap::storageValuesForClass($this->parent::class);
    }

    /**
     * Setzt die Abfragebedingungen inklusive kompatibler Morph-Typen.
     *
     * @return void
     */
    public function addConstraints()
    {
        if (! self::$constraints) {
            return;
        }

        $query = $this->getRelationQuery();
        $query->whereIn($this->morphType, $this->allowedMorphTypes());
        $query->where($this->foreignKey, '=', $this->getParentKey());
        $query->whereNotNull($this->foreignKey);
    }

    /**
     * Setzt die Eager-Loading-Bedingungen inklusive kompatibler Morph-Typen.
     *
     * @param  array<int, TDeclaringModel>  $models  Geladene Elternmodelle.
     * @return void
     */
    public function addEagerConstraints(array $models)
    {
        $whereIn = $this->whereInMethod($this->parent, $this->localKey);
        $this->whereInEager(
            $whereIn,
            $this->foreignKey,
            $this->getKeys($models, $this->localKey),
            $this->getRelationQuery()
        );
        $this->getRelationQuery()->whereIn($this->morphType, $this->allowedMorphTypes());
    }

    /**
     * Erzeugt die Existenzabfrage für whereHas mit kompatiblen Morph-Typen.
     *
     * @param  Builder<TRelatedModel>  $query  Abfrage des Zielmodells.
     * @param  Builder<TDeclaringModel>  $parentQuery  Abfrage des Elternmodells.
     * @param  mixed  $columns  Auszuwählende Spalten.
     * @return Builder<TRelatedModel> Abfrage mit Morph- und Fremdschlüsselbedingung.
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        if ($query->getQuery()->from == $parentQuery->getQuery()->from) {
            $query = $this->getRelationExistenceQueryForSelfRelation($query, $parentQuery, $columns);
        } else {
            $query->select($columns)->whereColumn(
                $this->getQualifiedParentKeyName(),
                '=',
                $this->getQualifiedForeignKeyName()
            );
        }

        return $query->whereIn($query->qualifyColumn($this->getMorphType()), $this->allowedMorphTypes());
    }
}
