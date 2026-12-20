<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Commenti;

use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Segnalazione;
use App\Models\User;
use App\Support\Commenti\RegoleCommenti;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * La ricerca, le card dei numeri e il menu «Filtri» della pagina «Commenti» dello studio (decisione 940), come quelli
 * degli allegati ({@see \App\Services\Allegati\CardElencoAllegati}).
 *
 * - Le linguette dello stato (decisione 971), come nei documenti: «Tutti», «Pubblicati», «In attesa», «Nascosti» (solo a
 *   chi modera: gli altri i nascosti non li vedono). Il parametro è `stato`, con i valori del commento e dei collegamenti
 *   di prima: `pubblicato`, `in_attesa`, `nascosto`. Si escludono: un commento ha uno stato solo.
 * - La card «Questo mese» (parametro `card`). Le card «Nelle segnalazioni» e «Nelle comunicazioni» della pagina sono le voci
 *   del gruppo «Dove» del menu, scelte da sole.
 * - Il menu «Filtri», per gruppo: dove (segnalazioni, comunicazioni), la discussione (con una persona), chi li ha scritti
 *   (lo studio, i condòmini dal portale), il testo (modificati). Dentro un gruppo le voci si sommano; fra gruppi diversi
 *   valgono tutte insieme. «Pubblicati» è uscito dal menu: è una linguetta.
 * - La ricerca: il testo del commento, l'oggetto della segnalazione o della comunicazione, il nome di chi l'ha scritto.
 *
 * I numeri contano i commenti che chi guarda può vedere (il perimetro di `CommentiPaginaService::queryPerPagina`) e non
 * dipendono dalla card, dai filtri né dalla ricerca.
 */
class CardElencoCommenti
{
    public const CARD_IN_ATTESA = 'in_attesa';

    public const CARD_NASCOSTI = 'nascosti';

    public const CARD_QUESTO_MESE = 'questo_mese';

    /** @var list<string> */
    public const CARD = [self::CARD_QUESTO_MESE];

    /** Le card di prima, che i segnalibri possono ancora avere: diventano la linguetta. @var list<string> */
    public const CARD_DI_PRIMA = [self::CARD_IN_ATTESA, self::CARD_NASCOSTI];

    /** I valori del parametro `stato`, cioè delle linguette: quelli del commento. @var list<string> */
    public const STATI = ['pubblicato', 'in_attesa', 'nascosto'];

    /** Le voci del menu di prima, che i segnalibri possono ancora avere: diventano la linguetta. @var list<string> */
    public const FILTRI_DI_PRIMA = ['pubblicati'];

    /**
     * Le voci del menu «Filtri», per gruppo, nell'ordine in cui la pagina le mostra.
     *
     * @var array<string, list<string>>
     */
    public const GRUPPI_FILTRI = [
        'dove' => ['segnalazioni', 'comunicazioni'],
        'discussione' => ['discussioni'],
        'chi' => ['studio', 'portale'],
        'testo' => ['modificati'],
    ];

    /** @return list<string> */
    public static function filtri(): array
    {
        return array_merge(...array_values(self::GRUPPI_FILTRI));
    }

    /**
     * Chi modera i commenti di almeno un tipo: lui vede la card «Nascosti», gli altri no.
     */
    public static function modera(User $user): bool
    {
        return RegoleCommenti::haPannello($user)
            && (RegoleCommenti::haPermesso($user, RegoleCommenti::permesso('segnalazioni', 'approva'))
                || RegoleCommenti::haPermesso($user, RegoleCommenti::permesso('comunicazioni', 'approva')));
    }

    /**
     * I parametri dei collegamenti di prima, nella forma della pagina nuova. «Modera i commenti» dell'Action inbox porta a
     * `?stato=in_attesa&tipo=segnalazioni&elemento=12`: lo stato resta, ed è la linguetta «In attesa»; il tipo diventa la
     * voce del gruppo «Dove» (con un elemento resta: il numero da solo non dice se è una segnalazione o una comunicazione),
     * l'autore la ricerca. Le card «In attesa» e «Nascosti» e la voce «Pubblicati» della pagina di prima (decisione 940)
     * diventano la loro linguetta.
     *
     * @param  array<string, mixed>  $filtri
     * @return array<string, mixed>
     */
    public static function daiParametriDiPrima(array $filtri): array
    {
        $voci = array_values((array) ($filtri['filtri'] ?? []));

        $stato = in_array($filtri['stato'] ?? null, self::STATI, true) ? $filtri['stato'] : null;
        $card = $filtri['card'] ?? null;
        if ($card === self::CARD_IN_ATTESA || $card === self::CARD_NASCOSTI) {
            $stato ??= $card === self::CARD_IN_ATTESA ? 'in_attesa' : 'nascosto';
            unset($filtri['card']);
        }
        if (in_array('pubblicati', $voci, true)) {
            $stato ??= 'pubblicato';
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
     * @param  Closure(): Builder<Commento>  $perimetro  i commenti che chi guarda può vedere, ogni volta da capo
     * @return array{tutti: int, pubblicati: int, in_attesa: int, nascosti: int, questo_mese: int}
     */
    public function conteggi(Closure $perimetro): array
    {
        return [
            'tutti' => $perimetro()->count(),
            'pubblicati' => $perimetro()->where('commenti.stato', 'pubblicato')->count(),
            'in_attesa' => $this->applicaCard($perimetro(), self::CARD_IN_ATTESA)->count(),
            'nascosti' => $this->applicaCard($perimetro(), self::CARD_NASCOSTI)->count(),
            'questo_mese' => $this->applicaCard($perimetro(), self::CARD_QUESTO_MESE)->count(),
        ];
    }

    /**
     * Il numero accanto a ogni voce del menu «Filtri».
     *
     * @param  Closure(): Builder<Commento>  $perimetro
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
     * @param  Builder<Commento>  $query
     * @return Builder<Commento>
     */
    public function applicaCard(Builder $query, ?string $card): Builder
    {
        return match ($card) {
            self::CARD_IN_ATTESA => $query->where('commenti.stato', 'in_attesa'),
            self::CARD_NASCOSTI => $query->where('commenti.stato', 'nascosto'),
            // Dal primo del mese di chi guarda (Roma), come negli allegati e nell'archivio.
            self::CARD_QUESTO_MESE => $query->where('commenti.created_at', '>=', $this->inizioMese())
                ->where('commenti.created_at', '<', $this->inizioMese()->addMonth()),
            default => $query,
        };
    }

    /**
     * Le voci accese del menu «Filtri»: in OR dentro il gruppo, in AND fra i gruppi.
     *
     * @param  Builder<Commento>  $query
     * @param  list<string>  $voci
     * @return Builder<Commento>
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
     * La ricerca: il testo del commento, l'oggetto della segnalazione o della comunicazione, il nome di chi l'ha scritto
     * (l'utente o la sua anagrafica, come lo mostra la card).
     *
     * @param  Builder<Commento>  $query
     * @return Builder<Commento>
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
            $q->whereRaw("commenti.corpo LIKE ? ESCAPE '!'", [$simile])
                ->orWhereHasMorph('commentable', [Segnalazione::class, Comunicazione::class], fn (Builder $el) => $el->whereRaw("subject LIKE ? ESCAPE '!'", [$simile]))
                ->orWhereHas('autore', fn (Builder $u) => $u->where(fn (Builder $nome) => $nome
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
     * @param  Builder<Commento>  $q
     * @return Builder<Commento>
     */
    private function applicaVoce(Builder $q, string $voce): Builder
    {
        return match ($voce) {
            'segnalazioni' => $q->where('commenti.commentable_type', (new Segnalazione)->getMorphClass()),
            'comunicazioni' => $q->where('commenti.commentable_type', (new Comunicazione)->getMorphClass()),
            // La discussione con una persona sola di una comunicazione (decisione 458), non quella di tutto il condominio.
            'discussioni' => $q->whereNotNull('commenti.discussione_user_id'),
            // Lo studio: chi ha l'accesso al pannello, come `RegoleCommenti::haPannello`. Il resto viene dal portale.
            'studio' => $q->whereIn('commenti.user_id', $this->utentiDelloStudio()),
            'portale' => $q->where(fn (Builder $p) => $p->whereNull('commenti.user_id')->orWhereNotIn('commenti.user_id', $this->utentiDelloStudio())),
            'modificati' => $q->whereNotNull('commenti.modificato_at'),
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
