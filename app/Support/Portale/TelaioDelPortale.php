<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\DateHelper;
use App\Http\Resources\Portale\PalazziDelCondomino;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Il telaio del portale dei condòmini (1.13.0-beta.5, tappa 11): ciò che ogni pagina del portale riceve, scritto una volta sola e condiviso dal
 * middleware `portale.telaio` ({@see \App\Http\Middleware\TelaioDelPortale}).
 *
 * - `palazzi`: i palazzi della persona, quelli della sua anagrafica ({@see PalazziDelCondomino::ids()}), in ordine di id. Mai il nome di un altro
 *   palazzo dello studio. Ognuno con la qualifica della persona in quel palazzo: i ruoli delle sue unità attive, con la parola di
 *   {@see RuoloAnagraficaImmobile::label()} («Proprietario», decisione 1474), uniti con «e» nell'ordine proprietario, nudo proprietario,
 *   usufruttuario, inquilino (1475): «Proprietario e inquilino».
 * - `scelto`: il palazzo scelto. `?condominio=N` deve essere uno dei suoi, altrimenti 404 (non 403: non dice che il palazzo esiste), e resta in
 *   sessione; senza il parametro vale quello in sessione **se è ancora suo**, poi il primo. Senza palazzi, `null`.
 * - `conteggi`: il numero sulle voci «Assemblee» e «Documenti» del menu: i documenti nuovi del palazzo scelto (tappa 12) e le assemblee in arrivo
 *   del palazzo scelto (tappa 15, {@see AssembleeDelPortale::quanteInArrivo()}).
 *
 * Le cifre del palazzo (`disponibile`, `motivo`, `riepilogo`) stanno in un metodo solo, {@see cifre()} (tappa 13). Si leggono solo nelle pagine che
 * le mostrano, la Casa e «La mia posizione», che lo chiedono con {@see conLeCifre()} prima di tutto: leggerle per ogni palazzo a ogni pagina del
 * portale costerebbe una lettura dei debiti per palazzo. Nelle altre pagine un palazzo con l'interruttore spento dice «spenta»; uno acceso dice
 * `disponibile` falso e `motivo` nullo (le cifre non sono lette lì), e nessuna di quelle pagine le mostra.
 */
final class TelaioDelPortale
{
    /** La chiave della sessione con l'ultimo palazzo scelto. */
    public const SESSIONE = 'portale.palazzo';

    /** L'attributo della richiesta che chiede le cifre dei palazzi ({@see conLeCifre()}). */
    private const CON_LE_CIFRE = 'portale.telaio.con_le_cifre';

    /** L'ordine dei ruoli nella qualifica unita (1475, con il nudo proprietario dopo il proprietario). */
    public const ORDINE_DEI_RUOLI = [
        RuoloAnagraficaImmobile::PROPRIETARIO,
        RuoloAnagraficaImmobile::NUDA_PROPRIETA,
        RuoloAnagraficaImmobile::USUFRUTTUARIO,
        RuoloAnagraficaImmobile::INQUILINO,
    ];

    /**
     * Controlla il palazzo chiesto dall'indirizzo e lo tiene in sessione. Un palazzo che non è della persona è un 404, e la sessione non cambia.
     * Un precaricamento (di Inertia, il menu del palazzo della Casa, o del browser: {@see \App\Support\Precaricamento}) risponde per quel palazzo, perché
     * {@see scelto()} legge prima l'indirizzo, ma non lo ricorda: la persona non l'ha ancora aperto.
     */
    public static function scegliDallIndirizzo(Request $request): void
    {
        if (! $request->query->has('condominio')) {
            return;
        }
        $chiesto = self::chiesto($request);
        abort_if($chiesto === null || ! in_array($chiesto, self::ids($request), true), 404);
        if ($request->hasSession() && ! \App\Support\Precaricamento::e($request)) {
            $request->session()->put(self::SESSIONE, $chiesto);
        }
    }

    /** Le tre prop del telaio. @return array{palazzi: list<array<string, mixed>>, scelto: int|null, conteggi: array{assemblee: int, documenti: int}} */
    public static function per(Request $request): array
    {
        return ['palazzi' => self::palazzi($request), 'scelto' => self::scelto($request), 'conteggi' => self::conteggi($request)];
    }

    /** Il palazzo scelto: quello dell'indirizzo, poi quello in sessione se è ancora suo, poi il primo; `null` senza palazzi. */
    public static function scelto(Request $request): ?int
    {
        $ids = self::ids($request);
        if ($ids === []) {
            return null;
        }
        $chiesto = self::chiesto($request);
        if ($chiesto !== null && in_array($chiesto, $ids, true)) {
            return $chiesto;
        }
        $inSessione = $request->hasSession() ? $request->session()->get(self::SESSIONE) : null;
        if (is_numeric($inSessione) && in_array((int) $inSessione, $ids, true)) {
            return (int) $inSessione;
        }

        return $ids[0];
    }

    /**
     * I palazzi della persona, nella forma `PalazzoDelPortale` delle pagine. Letti una volta per richiesta.
     *
     * @return list<array{id: int, nome: string, qualifica: string|null, disponibile: bool, motivo: string|null, riepilogo: array<string, mixed>|null}>
     */
    public static function palazzi(Request $request): array
    {
        $chiave = 'portale.telaio.palazzi.' . ($request->user()?->getKey() ?? 0) . ($request->attributes->get(self::CON_LE_CIFRE) ? '.cifre' : '');
        if ($request->attributes->has($chiave)) {
            return $request->attributes->get($chiave);
        }
        $ids = self::ids($request);
        $palazzi = [];
        if ($ids !== []) {
            $ruoli = self::unitaAttive($request->user()?->anagrafica, $ids)
                ->groupBy(fn (Immobile $i) => (int) $i->condominio_id)
                ->map(fn (Collection $unita) => $unita->map(fn (Immobile $i) => (string) $i->pivot->tipologia)->all());
            $palazzi = Condominio::query()->whereIn('id', $ids)->orderBy('id')->get(['id', 'nome'])
                ->map(fn (Condominio $c) => [
                    'id' => (int) $c->id,
                    'nome' => (string) $c->nome,
                    'qualifica' => self::qualifica($ruoli->get((int) $c->id, [])),
                    ...self::cifre($request, $c),
                ])->values()->all();
        }
        $request->attributes->set($chiave, $palazzi);

        return $palazzi;
    }

    /** Il palazzo scelto, nella forma `PalazzoDelPortale`; `null` senza palazzi. @return array<string, mixed>|null */
    public static function palazzoScelto(Request $request): ?array
    {
        $scelto = self::scelto($request);

        return collect(self::palazzi($request))->firstWhere('id', $scelto);
    }

    /**
     * I numeri del menu, contati una volta per richiesta: i documenti nuovi del palazzo scelto, contati come le righe della pagina (tappa 12,
     * decisione 1494: {@see DocumentiDelPortale::quantiNuovi()}) e le assemblee in arrivo del palazzo scelto, che la persona vede (tappa 15: la
     * stessa regola di chi vede dell'elenco, {@see AssembleeDelPortale::quanteInArrivo()}). Senza richiesta, quella in corso.
     *
     * @return array{assemblee: int, documenti: int}
     */
    public static function conteggi(?Request $request = null): array
    {
        $request ??= request();
        $chiave = 'portale.telaio.conteggi.' . ($request->user()?->getKey() ?? 0);
        if (! $request->attributes->has($chiave)) {
            $request->attributes->set($chiave, ['assemblee' => AssembleeDelPortale::quanteInArrivo($request), 'documenti' => DocumentiDelPortale::quantiNuovi($request)]);
        }

        return $request->attributes->get($chiave);
    }

    /** La richiesta che mostra le cifre (la Casa, «La mia posizione»): i palazzi le portano. Va chiamato prima di leggere i palazzi. */
    public static function conLeCifre(Request $request): void
    {
        $request->attributes->set(self::CON_LE_CIFRE, true);
    }

    /**
     * Le cifre del palazzo per la persona collegata ({@see PosizioneDelPortale::cifre()}): con l'interruttore spento «spenta», senza rate
     * «senza_piano», altrimenti il riepilogo. In una pagina che non le mostra non si leggono (vedi la testa della classe).
     *
     * @return array{disponibile: bool, motivo: string|null, riepilogo: array<string, mixed>|null}
     */
    public static function cifre(Request $request, Condominio $condominio): array
    {
        if (! $request->attributes->get(self::CON_LE_CIFRE)) {
            return ['disponibile' => false, 'motivo' => PosizioneDelPortale::accesa((int) $condominio->id) ? null : 'spenta', 'riepilogo' => null];
        }

        return PosizioneDelPortale::cifre($request, (int) $condominio->id);
    }

    /**
     * Le unità della persona con un legame attivo oggi (`attivo` e senza fine, o con la fine da oggi in poi), con il ruolo nel pivot, la scala e la
     * tipologia; solo nei palazzi dati, se ci sono.
     *
     * @param  list<int>|null  $condomini
     * @return Collection<int, Immobile>
     */
    public static function unitaAttive(?Anagrafica $anagrafica, ?array $condomini = null): Collection
    {
        if ($anagrafica === null || $condomini === []) {
            return collect();
        }
        $oggi = DateHelper::oggiUtente();

        return $anagrafica->immobili()
            ->wherePivot('attivo', true)
            ->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_fine')->orWhere('anagrafica_immobile.data_fine', '>=', $oggi))
            ->when($condomini !== null, fn ($q) => $q->whereIn('immobili.condominio_id', $condomini))
            ->with(['scala:id,name', 'tipologiaImmobile:id,nome'])
            ->orderBy('immobili.id')
            ->get();
    }

    /**
     * La qualifica dai ruoli: le parole di oggi (1474), una volta sola ciascuna, unite con «e» nell'ordine dei ruoli (1475). La prima con la
     * maiuscola, le altre minuscole: «Proprietario e inquilino». `null` senza ruoli.
     *
     * @param  iterable<string|RuoloAnagraficaImmobile>  $ruoli
     */
    public static function qualifica(iterable $ruoli): ?string
    {
        $presenti = collect($ruoli)->map(fn ($r) => $r instanceof RuoloAnagraficaImmobile ? $r : RuoloAnagraficaImmobile::tryFrom((string) $r))
            ->filter()->unique(fn (RuoloAnagraficaImmobile $r) => $r->value);
        $parole = collect(self::ORDINE_DEI_RUOLI)->filter(fn (RuoloAnagraficaImmobile $r) => $presenti->contains($r))
            ->values()->map(fn (RuoloAnagraficaImmobile $r, int $i) => $i === 0 ? $r->label() : mb_strtolower($r->label()))->all();

        return $parole === [] ? null : self::unisci($parole);
    }

    /**
     * Il nome dell'unità per il condòmino (1474): «Scala B, interno 4»; senza scala «Interno 4»; senza interno il nome, «Box 2». Lo studio
     * chiama la scala «B» o «Scala B»: la parola non si ripete («Scala Scala B»).
     */
    public static function nomeUnita(Immobile $immobile): string
    {
        $interno = trim((string) $immobile->interno);
        if ($interno === '') {
            $nome = trim((string) $immobile->nome);

            return $nome !== '' ? $nome : $immobile->etichetta;
        }
        $scala = trim((string) preg_replace('/^scala\b\s*/iu', '', trim((string) $immobile->scala?->name)));

        return $scala !== '' ? 'Scala ' . $scala . ', interno ' . $interno : 'Interno ' . $interno;
    }

    /** Un elenco in italiano: «a», «a e b», «a, b e c». @param list<string> $parti */
    public static function unisci(array $parti): string
    {
        $parti = array_values(array_filter($parti, fn ($p) => $p !== ''));
        if (count($parti) < 2) {
            return $parti[0] ?? '';
        }
        $ultima = array_pop($parti);

        return implode(', ', $parti) . ' e ' . $ultima;
    }

    /** @return list<int> */
    private static function ids(Request $request): array
    {
        $ids = PalazziDelCondomino::ids($request);
        sort($ids);

        return array_values(array_unique($ids));
    }

    private static function chiesto(Request $request): ?int
    {
        $valore = $request->query('condominio');

        return is_string($valore) && ctype_digit($valore) ? (int) $valore : null;
    }
}
