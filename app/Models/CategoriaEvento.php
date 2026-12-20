<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use App\Enums\CategoriaEventoEnum;
use App\Traits\RegistraLeModifiche;
use Illuminate\Database\Eloquent\Model;

/**
 * Una categoria dell'agenda (Coda 936): quelle di serie, che hanno la chiave fissa (`slug`), e quelle aggiunte dallo studio, che non l'hanno.
 *
 * Di quelle di serie si cambia solo il colore; le altre si modificano e si eliminano ({@see \App\Policies\CategoriaEventoPolicy}).
 *
 * `colore` è il nome di uno dei dodici pronti ({@see \App\Enums\ColoreCategoriaEvento}); vuoto, la pagina mostra il grigio.
 */
class CategoriaEvento extends Model
{
    use RegistraLeModifiche;

    protected $table = 'categorie_evento';

    /** `slug` non è assegnabile in massa: è la chiave con cui il programma ritrova le sue, e non arriva da un modulo. */
    protected $fillable = ['name', 'description', 'colore'];

    public function eventi()
    {
        return $this->hasMany(Evento::class, 'category_id');
    }

    public function eDiSerie(): bool
    {
        return $this->getAttribute('slug') !== null;
    }

    /**
     * Una categoria di serie, per chi scrive un evento dal programma (le rate, le fatture, le assemblee, i compiti): per chiave, poi per nome (quella
     * che c'era prima della chiave la prende). Se non c'è, nasce.
     */
    public static function diSerie(CategoriaEventoEnum $quale): self
    {
        $categoria = static::cercaDiSerie($quale)
            ?? new static(['name' => $quale->value, 'description' => $quale->description()]);

        if (! $categoria->eDiSerie()) {
            $categoria->forceFill([
                'slug' => $quale->chiave(),
                'colore' => $categoria->colore ?? $quale->colore()->value,
            ])->saveQuietly();
        }

        return $categoria;
    }

    /**
     * La stessa ricerca di {@see diSerie()}, senza farla nascere: per chi deve sapere se c'è (il «Pagare» della fattura non nasce se la categoria dei compiti
     * è stata tolta, `CompitoPagareDellaFattura`).
     */
    public static function cercaDiSerie(CategoriaEventoEnum $quale): ?self
    {
        return static::query()->where('slug', $quale->chiave())->first()
            ?? static::query()->whereNull('slug')->where('name', $quale->value)->orderBy('id')->first();
    }
}
