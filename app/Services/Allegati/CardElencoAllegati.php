<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Allegati;

use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Comunicazione;
use App\Models\Documento;
use App\Models\Segnalazione;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * La ricerca, le card dei numeri e il menu «Filtri» della pagina «Allegati» dello studio (decisione 940), come quelli
 * dell'archivio ({@see \App\Services\Documenti\CardElencoDocumenti}).
 *
 * - Le linguette dello stato (decisione 971), come nei documenti: «Tutti», «Pubblicati», «Da approvare» (parametro
 *   `stato`, con i valori dei collegamenti di prima: `pubblicato` e `in_attesa`). Le due si escludono: un allegato o è
 *   approvato e pubblicato, o aspetta.
 * - La card «Questo mese» (parametro `card`). Le card «Nelle segnalazioni» e «Nelle comunicazioni» della pagina sono le voci
 *   del gruppo «Dove» del menu, scelte da sole.
 * - Il menu «Filtri», per gruppo: dove (segnalazioni, comunicazioni), il tipo di file (immagini, PDF, altri file), chi li
 *   ha caricati (lo studio, i condòmini dal portale), la dimensione (più di 5 MB). Dentro un gruppo le voci si sommano;
 *   fra gruppi diversi valgono tutte insieme. «Pubblicati» è uscito dal menu: è una linguetta.
 * - La ricerca: il nome del file, l'oggetto della segnalazione o della comunicazione, il nome di chi l'ha caricato.
 *
 * I numeri contano gli allegati che chi guarda può vedere (il perimetro di `AllegatoService::queryPerPagina`) e non
 * dipendono dalla card, dai filtri né dalla ricerca.
 */
class CardElencoAllegati
{
    public const CARD_DA_APPROVARE = 'da_approvare';

    public const CARD_QUESTO_MESE = 'questo_mese';

    /** @var list<string> */
    public const CARD = [self::CARD_QUESTO_MESE];

    /** Le card di prima, che i segnalibri possono ancora avere: diventano la linguetta. @var list<string> */
    public const CARD_DI_PRIMA = [self::CARD_DA_APPROVARE];

    public const STATO_PUBBLICATO = 'pubblicato';

    public const STATO_IN_ATTESA = 'in_attesa';

    /** I valori del parametro `stato`, cioè delle linguette. @var list<string> */
    public const STATI = [self::STATO_PUBBLICATO, self::STATO_IN_ATTESA];

    /** Le voci del menu di prima, che i segnalibri possono ancora avere: diventano la linguetta. @var list<string> */
    public const FILTRI_DI_PRIMA = ['pubblicati'];

    /**
     * Le voci del menu «Filtri», per gruppo, nell'ordine in cui la pagina le mostra.
     *
     * @var array<string, list<string>>
     */
    public const GRUPPI_FILTRI = [
        'dove' => ['segnalazioni', 'comunicazioni'],
        'tipo_file' => ['immagini', 'pdf', 'altri_file'],
        'chi' => ['studio', 'portale'],
        'dimensione' => ['pesanti'],
    ];

    /** «Più di 5 MB», in byte: la pagina scrive le dimensioni in unità decimali (decisione 933), 1 MB = 1.000.000 byte. */
    public const SOGLIA_PESANTI = 5_000_000;

    /** @return list<string> */
    public static function filtri(): array
    {
        return array_merge(...array_values(self::GRUPPI_FILTRI));
    }

    /**
     * I parametri dei collegamenti di prima, nella forma della pagina nuova. «Modera gli allegati» dell'Action inbox porta
     * a `?stato=in_attesa&tipo=segnalazioni&elemento=12`: lo stato resta, ed è la linguetta «Da approvare»; il tipo diventa
     * la voce del gruppo «Dove» (con un elemento resta: il numero da solo non dice se è una segnalazione o una
     * comunicazione), l'autore la ricerca. La card «Da approvare» e la voce «Pubblicati» della pagina di prima (decisione
     * 940) diventano la loro linguetta.
     *
     * @param  array<string, mixed>  $filtri
     * @return array<string, mixed>
     */
    public static function daiParametriDiPrima(array $filtri): array
    {
        $voci = array_values((array) ($filtri['filtri'] ?? []));

        $stato = in_array($filtri['stato'] ?? null, self::STATI, true) ? $filtri['stato'] : null;
        if (($filtri['card'] ?? null) === self::CARD_DA_APPROVARE) {
            $stato ??= self::STATO_IN_ATTESA;
            unset($filtri['card']);
        }
        if (in_array('pubblicati', $voci, true)) {
            $stato ??= self::STATO_PUBBLICATO;
            $voci = array_values(array_diff($voci, self::FILTRI_DI_PRIMA));
        }
        if ($stato === null) {
            unset($filtri['stato']);
        } else {
            $filtri['stato'] = $stato;
        }

        if (! empty($filtri['tipo']) && empty($filtri['elemento'])) {
            $voci[] = (string) $filtri['tipo'];
            unset($filtri['tipo']);
        }

        if (! empty($filtri['autore']) && empty($filtri['cerca'])) {
            $filtri['cerca'] = (string) $filtri['autore'];
        }
        unset($filtri['autore']);

        $filtri['filtri'] = array_values(array_unique($voci));

        return $filtri;
    }

    /**
     * I numeri delle linguette e della card «Questo mese».
     *
     * @param  Closure(): Builder<Documento>  $perimetro  gli allegati che chi guarda può vedere, ogni volta da capo
     * @return array{tutti: int, pubblicati: int, da_approvare: int, questo_mese: int}
     */
    public function conteggi(Closure $perimetro): array
    {
        return [
            'tutti' => $perimetro()->count(),
            'pubblicati' => $this->applicaStato($perimetro(), self::STATO_PUBBLICATO)->count(),
            'da_approvare' => $this->applicaStato($perimetro(), self::STATO_IN_ATTESA)->count(),
            'questo_mese' => $this->applicaCard($perimetro(), self::CARD_QUESTO_MESE)->count(),
        ];
    }

    /**
     * Il numero accanto a ogni voce del menu «Filtri».
     *
     * @param  Closure(): Builder<Documento>  $perimetro
     * @return array<string, int>
     */
    public function conteggiFiltri(Closure $perimetro): array
    {
        $conteggi = [];
        foreach (self::filtri() as $voce) {
            $conteggi[$voce] = $perimetro()->where(fn (Builder $q) => $this->applicaVoce($q, $voce))->count();
        }

        return $conteggi;
    }

    /**
     * Lo spazio degli allegati che chi guarda può vedere, sotto l'elenco: i byte in tutto e quanti sono, per la media.
     *
     * @param  Closure(): Builder<Documento>  $perimetro
     * @return array{byte: int, allegati: int}
     */
    public function spazio(Closure $perimetro): array
    {
        $riga = $perimetro()->toBase()->selectRaw('COALESCE(SUM(documenti.file_size), 0) AS byte, COUNT(*) AS allegati')->first();

        return ['byte' => (int) ($riga->byte ?? 0), 'allegati' => (int) ($riga->allegati ?? 0)];
    }

    /**
     * La linguetta: «Da approvare» sono gli allegati non approvati o non pubblicati, che nel portale non si vedono;
     * «Pubblicati» quelli approvati e pubblicati.
     *
     * @param  Builder<Documento>  $query
     * @return Builder<Documento>
     */
    public function applicaStato(Builder $query, ?string $stato): Builder
    {
        return match ($stato) {
            self::STATO_IN_ATTESA => $query->where(fn (Builder $q) => $q->where('documenti.is_approved', false)->orWhere('documenti.is_published', false)),
            self::STATO_PUBBLICATO => $query->where('documenti.is_published', true)->where('documenti.is_approved', true),
            default => $query,
        };
    }

    /**
     * @param  Builder<Documento>  $query
     * @return Builder<Documento>
     */
    public function applicaCard(Builder $query, ?string $card): Builder
    {
        return match ($card) {
            // La card di prima, se arriva qui senza passare dai parametri di prima: è la linguetta «Da approvare».
            self::CARD_DA_APPROVARE => $this->applicaStato($query, self::STATO_IN_ATTESA),
            // Dal primo del mese di chi guarda (Roma), come nell'archivio: un intervallo e non `MONTH()`, che SQLite non conosce.
            self::CARD_QUESTO_MESE => $query->where('documenti.created_at', '>=', $this->inizioMese())
                ->where('documenti.created_at', '<', $this->inizioMese()->addMonth()),
            default => $query,
        };
    }

    /**
     * Le voci accese del menu «Filtri»: in OR dentro il gruppo, in AND fra i gruppi.
     *
     * @param  Builder<Documento>  $query
     * @param  list<string>  $voci
     * @return Builder<Documento>
     */
    public function applicaFiltri(Builder $query, array $voci): Builder
    {
        foreach (self::GRUPPI_FILTRI as $gruppo) {
            $accese = array_values(array_intersect($gruppo, $voci));
            if ($accese === []) {
                continue;
            }

            $query->where(function (Builder $q) use ($accese) {
                foreach ($accese as $voce) {
                    $q->orWhere(fn (Builder $una) => $this->applicaVoce($una, $voce));
                }
            });
        }

        return $query;
    }

    /**
     * La ricerca: il nome del file, l'oggetto della segnalazione o della comunicazione, il nome di chi l'ha caricato
     * (l'utente o la sua anagrafica, come lo mostra la card).
     *
     * @param  Builder<Documento>  $query
     * @return Builder<Documento>
     */
    public function applicaRicerca(Builder $query, ?string $cerca): Builder
    {
        $testo = trim((string) $cerca);
        if ($testo === '') {
            return $query;
        }

        // «%» e «_» si cercano come sono, come nella ricerca dell'Action inbox: `ESCAPE '!'` vale su MySQL e su SQLite.
        $simile = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $testo) . '%';

        return $query->where(function (Builder $q) use ($simile) {
            $q->whereRaw("documenti.name LIKE ? ESCAPE '!'", [$simile])
                ->orWhereHasMorph('documentable', [Segnalazione::class, Comunicazione::class], fn (Builder $el) => $el->whereRaw("subject LIKE ? ESCAPE '!'", [$simile]))
                ->orWhereHas('createdBy', fn (Builder $u) => $u->where(fn (Builder $nome) => $nome
                    ->whereRaw("users.name LIKE ? ESCAPE '!'", [$simile])
                    ->orWhereHas('anagrafica', fn (Builder $a) => $a->whereRaw("anagrafiche.nome LIKE ? ESCAPE '!'", [$simile]))));
        });
    }

    private function inizioMese(): \Carbon\Carbon
    {
        return DateHelper::adessoUtente()->startOfMonth()->setTimezone(config('app.timezone'));
    }

    /**
     * Una voce del menu «Filtri».
     *
     * @param  Builder<Documento>  $q
     * @return Builder<Documento>
     */
    private function applicaVoce(Builder $q, string $voce): Builder
    {
        return match ($voce) {
            'segnalazioni' => $q->where('documenti.documentable_type', (new Segnalazione)->getMorphClass()),
            'comunicazioni' => $q->where('documenti.documentable_type', (new Comunicazione)->getMorphClass()),
            'immagini' => $q->where('documenti.mime_type', 'like', 'image/%'),
            'pdf' => $q->where('documenti.mime_type', 'application/pdf'),
            'altri_file' => $q->where(fn (Builder $altri) => $altri->whereNull('documenti.mime_type')
                ->orWhere(fn (Builder $n) => $n->where('documenti.mime_type', 'not like', 'image/%')->where('documenti.mime_type', '!=', 'application/pdf'))),
            // Lo studio: chi ha l'accesso al pannello, come `RegoleAllegati::haPannello`. Il resto viene dal portale.
            'studio' => $q->whereIn('documenti.created_by', $this->utentiDelloStudio()),
            'portale' => $q->where(fn (Builder $p) => $p->whereNull('documenti.created_by')->orWhereNotIn('documenti.created_by', $this->utentiDelloStudio())),
            'pesanti' => $q->where('documenti.file_size', '>', self::SOGLIA_PESANTI),
            default => $q,
        };
    }

    /** @var list<int>|null */
    private ?array $studio = null;

    /** @return list<int> */
    private function utentiDelloStudio(): array
    {
        if ($this->studio !== null) {
            return $this->studio;
        }

        try {
            return $this->studio = User::permission(Permission::ACCESS_ADMIN_PANEL->value)->pluck('id')->map(fn ($id) => (int) $id)->all();
        } catch (PermissionDoesNotExist) {
            return $this->studio = [];
        }
    }
}
