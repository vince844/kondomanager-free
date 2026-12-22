<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\EventoTipo;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\ScritturaContabile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Il bonifico segnalato dal portale, quando il suo compito si chiude: la rata segnalata non resta «in verifica» (`reported`) per sempre. Pagata, in parte
 * pagata o di nuovo da versare, come dicono le quote dopo l'incasso; se il versamento è andato, tutto o in parte, su altre rate della persona (l'imputazione
 * dell'art. 1194 c.c. lo mette sulle più vecchie), la frase del portale lo dice, con le rate e le cifre (`meta.esito_segnalazione`). Il condòmino può segnalare
 * di nuovo una rata tornata da versare. Il rifiuto («Non serve») resta quello di sempre ({@see RispostePromemoria::nonServeDelCompito()}).
 *
 * Lo chiamano la chiusura del compito con l'incasso da «Registra l'incasso» (`IncassoRateController::store`), «Fatto» e «Completa»
 * ({@see RispostePromemoria::fattoDelCompito()}), e la correzione una volta sola delle rate rimaste bloccate prima ({@see sbloccaLeChiuse()}).
 */
final class SegnalazioneDelBonifico
{
    public function __construct(private readonly EventiRataCondomino $eventi) {}

    /** La rata segnalata dal compito, se c'è ancora: con più rate (la cifra unica), la prima di quelle che ci sono ancora. */
    public static function rataSegnalata(Evento $compito): ?Evento
    {
        return self::rateSegnalate($compito)->first();
    }

    /**
     * Gli id delle rate della segnalazione (1.13.0-beta.6, cifra unica, Coda 1054): `related_event_ids` del compito, nell'ordine della scadenza; un
     * compito di prima, di una rata sola, ha solo `related_event_id`.
     *
     * @return list<int>
     */
    public static function idDelleRate(Evento $compito): array
    {
        $context = is_array($compito->meta['context'] ?? null) ? $compito->meta['context'] : [];
        $ids = is_array($context['related_event_ids'] ?? null) && $context['related_event_ids'] !== []
            ? $context['related_event_ids'] : [$context['related_event_id'] ?? null];

        return array_values(array_unique(array_filter(array_map('intval', array_filter($ids, fn ($id) => $id !== null)))));
    }

    /**
     * Le rate della segnalazione che ci sono ancora e che sono ancora sue, nell'ordine della segnalazione. Mario Rossi ha segnalato la rata 1 e la R3
     * insieme: il compito le riallinea, le rifiuta e manda l'avviso per tutte e due.
     *
     * Una rata che nel frattempo è in un'altra segnalazione non è più di questo compito ({@see self::dellaSegnalazione()}). Il caso: Anna Rossi segnala
     * € 200,00 per la rata 1 dell'ordinaria e la rata 1 dei lavori (compito A); lo studio registra € 50,00 sull'ordinaria dalla pagina degli incassi, e
     * Anna segnala i € 50,00 che restano (compito B). «Non serve» o «Registra l'incasso» su A toccano solo la rata dei lavori: la rata dell'ordinaria resta
     * in verifica per B, e l'avviso di A non la nomina.
     *
     * @return \Illuminate\Support\Collection<int, Evento>
     */
    public static function rateSegnalate(Evento $compito): \Illuminate\Support\Collection
    {
        $ids = self::idDelleRate($compito);
        if ($ids === []) {
            return collect();
        }
        $trovate = Evento::query()->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $trovate->get($id))->filter()
            ->filter(fn (Evento $rata) => self::dellaSegnalazione($rata, (int) $compito->id))->values();
    }

    /**
     * La rata è ancora della segnalazione del compito: la sua `meta.segnalazione_id` è l'id del compito. Una rata senza la chiave è di una segnalazione
     * di prima della cifra unica, di una rata sola, che la chiave non la scriveva: resta del compito che la nomina.
     */
    public static function dellaSegnalazione(Evento $rata, int $compitoId): bool
    {
        $id = is_array($rata->meta) ? ($rata->meta['segnalazione_id'] ?? null) : null;

        return $id === null || (int) $id === $compitoId;
    }

    /**
     * L'incasso risponde alla segnalazione se è a nome della persona che ha segnalato, se l'ha versato lei per un altro («Versato da»: gli eredi hanno le
     * spese che Neri aveva segnalato e pagato), o se ha pagato una sua rata. Il caso contrario: lo studio apre «Registra l'incasso» dal compito di Sala, cambia
     * la persona in Moro e registra un versamento di Moro. Quel versamento non è il bonifico di Sala: il suo compito resta aperto, e Sala non legge la cifra di
     * Moro. Un compito senza persona si chiude come sempre.
     */
    public static function laRiguarda(Evento $compito, ScritturaContabile $incasso, int $paganteId, ?int $versatoDaId = null): bool
    {
        $persone = $compito->anagrafiche()->pluck('anagrafiche.id')->map(fn ($id) => (int) $id);
        if ($persone->isEmpty() || $persone->contains($paganteId) || ($versatoDaId !== null && $persone->contains($versatoDaId))) {
            return true;
        }
        $incasso->loadMissing(['quotePagate', 'figlie.quotePagate']);

        return $incasso->quotePagate->merge($incasso->figlie->flatMap->quotePagate)
            ->contains(fn ($q) => $persone->contains((int) $q->anagrafica_id) && (int) $q->pivot->importo_pagato > 0);
    }

    /**
     * «Fatto» sul bonifico si accetta quando la segnalazione non è più in verifica, o quando dopo la segnalazione c'è un incasso della persona (registrato
     * anche dalla pagina degli incassi, senza «Registra l'incasso», e andato magari su altre rate). Altrimenti il condòmino resterebbe in verifica senza un incasso.
     */
    public function fattoSpento(Evento $compito): bool
    {
        // Con più rate, basta una ancora in verifica: la segnalazione è una sola.
        $rata = self::rateSegnalate($compito)->first(fn (Evento $r) => ($r->meta['status'] ?? null) === 'reported');
        if ($rata === null) {
            return false;
        }

        return $this->incassoDopoLaSegnalazione($rata, $compito) === null;
    }

    /**
     * Il compito della segnalazione si è chiuso (con l'incasso dato, o con «Fatto»): la rata segnalata si riallinea alle quote, e se il versamento è andato su
     * altre rate la frase lo dice. Una rata pagata, respinta o già riallineata prima non si tocca.
     *
     * «Bonifico rivisto, registrato» parte solo con `$avvisa`, cioè quando il compito si chiude adesso. Il caso: lo studio registra metà della rata da
     * «Registra l'incasso», il compito si chiude e l'avviso parte; poi registra l'altra metà dallo stesso collegamento, con il compito già chiuso. La rata si
     * allinea ancora, ma l'avviso non riparte.
     */
    public function chiusa(Evento $compito, ?ScritturaContabile $incasso = null, bool $avvisa = true): void
    {
        // L'incasso registrato da questo compito si scrive nel compito (1.13.0-beta.6, Coda 1219): con un'altra segnalazione ancora aperta il portale non lo
        // prende per il suo bonifico ({@see \App\Support\Portale\BonificiInViaggio}). Senza eventi: è un dato del programma, non un gesto dello studio.
        if ($incasso !== null) {
            $meta = is_array($compito->meta) ? $compito->meta : [];
            $meta['incassi'] = array_values(array_unique([...(is_array($meta['incassi'] ?? null) ? $meta['incassi'] : []), (int) $incasso->id]));
            $compito->forceFill(['meta' => $meta])->saveQuietly();
        }
        $rate = self::rateSegnalate($compito);
        if ($rate->isEmpty()) {
            return;
        }
        // Con più rate (la cifra unica) tutte si riallineano con lo stesso incasso, e la frase di dove è andato il versamento guarda la segnalazione
        // intera: le sorelle non sono «altre rate». Mario Rossi segnala la rata 1 e la R3 (€ 200,00); lo studio registra € 200,00 su tutte e due e non
        // c'è nessuna frase; ne registra € 150,00, e le rate dicono quanto resta.
        $queste = $rate->map(fn (Evento $r) => (int) ($r->meta['context']['rata_id'] ?? 0))->filter()->values()->all();
        foreach ($rate as $rata) {
            if (in_array($rata->meta['status'] ?? null, ['reported', 'partial', 'pending'], true)) {
                $incasso ??= $this->incassoDopoLaSegnalazione($rata, $compito);
                $this->riallinea($rata, $incasso, $queste);
            }
        }
        // «Bonifico rivisto» (1.13.0-beta.5): l'incasso c'è (dato da «Registra l'incasso», o scritto dopo la segnalazione), o le rate sono già
        // pagate (l'incasso le ha allineate prima di qui). Con la frase di dove è andato il versamento, se è andato altrove. Una volta per la
        // segnalazione, non una per rata.
        $pagate = $rate->every(fn (Evento $r) => ($r->meta['status'] ?? null) === 'paid');
        if ($avvisa && ($incasso !== null || $pagate)) {
            $frase = $rate->map(fn (Evento $r) => $r->meta['esito_segnalazione'] ?? null)->filter()->first();
            \App\Support\Portale\AvvisoDelBonifico::mandaPerLeRate($rate, \App\Notifications\Portale\BonificoRivistoNotification::REGISTRATO, $frase);
        }
    }

    /**
     * Le rate rimaste in verifica con il compito della segnalazione già chiuso o tolto (prima di questa correzione l'incasso andato su altre rate le lasciava
     * così): si riallineano come alla chiusura, con l'incasso della persona dopo la segnalazione. Rieseguita non trova niente. Rende quante.
     */
    public function sbloccaLeChiuse(): int
    {
        // Le rate dei compiti aperti, tutte quelle della segnalazione (la cifra unica): una rata sorella non è «chiusa» finché il compito è aperto. Per
        // rata, i compiti aperti che la nominano: conta solo quello di cui la rata è ancora ({@see self::dellaSegnalazione()}).
        $aperte = [];
        foreach (Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->where('is_completed', false)->get(['id', 'meta']) as $c) {
            foreach (self::idDelleRate($c) as $id) {
                $aperte[$id][] = (int) $c->id;
            }
        }
        $quante = 0;
        // Solo le rate in verifica, a blocchi: le altre non si leggono.
        Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->where('meta->status', 'reported')->chunkById(200, function ($blocco) use ($aperte, &$quante) {
            foreach ($blocco as $rata) {
                $suoAperto = collect($aperte[(int) $rata->id] ?? [])->contains(fn (int $compito) => self::dellaSegnalazione($rata, $compito));
                if (($rata->meta['status'] ?? null) !== 'reported' || $suoAperto) {
                    continue;
                }
                $this->riallinea($rata, $this->incassoDopoLaSegnalazione($rata));
                $quante++;
            }
        });

        return $quante;
    }

    /**
     * L'incasso è stornato: la frase di dove è andato non è più vera, e si toglie dalle rate che la dicono. Il caso: Sala segnala € 427,25 per la rata 2, lo
     * studio li registra sulla rata 1 e poi storna; sulla rata 2 restava «Il tuo versamento del 10/10/2026, € 427,25, è andato su altre rate: rata 1 …». Le
     * frasi scritte da una versione di prima non hanno l'incasso: si trovano fra le rate di chi l'ha pagato, dal giorno e dalla cifra con cui cominciano.
     */
    public function stornato(int $incassoId): void
    {
        $rate = Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->where('meta->esito_incasso_id', $incassoId)->get()->concat($this->diPrima($incassoId));
        foreach ($rate as $rata) {
            if (isset($rata->meta['esito_segnalazione'])) {
                $meta = $rata->meta;
                unset($meta['esito_segnalazione'], $meta['esito_incasso_id']);
                $rata->forceFill(['meta' => $meta])->saveQuietly();
            }
        }
    }

    /**
     * Le rate con una frase scritta da una versione di prima (senza `esito_incasso_id`) che parla di questo incasso.
     *
     * @return \Illuminate\Support\Collection<int, Evento>
     */
    private function diPrima(int $incassoId): \Illuminate\Support\Collection
    {
        $incasso = ScritturaContabile::with(['quotePagate', 'figlie.quotePagate'])->find($incassoId);
        if ($incasso === null) {
            return collect();
        }

        // `concat` e non `merge`: la rettifica dello storno ha le stesse quote con il segno meno, e `merge` le metterebbe al posto di quelle pagate.
        return $incasso->quotePagate->concat($incasso->figlie->flatMap->quotePagate)->filter(fn ($q) => (int) $q->importo > 0 && (int) $q->pivot->importo_pagato > 0)->groupBy('anagrafica_id')
            ->flatMap(function (\Illuminate\Support\Collection $righe, int $persona) use ($incasso) {
                $inizio = self::inizioDellaFrase($incasso, $righe);

                return Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $persona))
                    ->whereHas('condomini', fn ($q) => $q->where('condomini.id', $incasso->condominio_id))->get()
                    ->filter(fn (Evento $r) => ! isset($r->meta['esito_incasso_id']) && str_starts_with((string) ($r->meta['esito_segnalazione'] ?? ''), $inizio));
            });
    }

    /**
     * «Il tuo versamento del 10/03/2026, € 150,00, »: il giorno, e ciò che l'incasso ha pagato delle rate di una persona.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Gestionale\RataQuote>  $righe  le quote pagate di quella persona, con la pivot
     */
    private static function inizioDellaFrase(ScritturaContabile $incasso, \Illuminate\Support\Collection $righe): string
    {
        $giorno = $righe->map(fn ($q) => $q->pivot->data_pagamento)->filter()->min() ?? $incasso->data_registrazione;

        return 'Il tuo versamento del ' . CarbonImmutable::parse((string) $giorno)->format('d/m/Y') . ', '
            . self::euro((int) $righe->sum(fn ($q) => (int) $q->pivot->importo_pagato)) . ', ';
    }

    /**
     * Lo stato della rata dalle quote di oggi, senza tenere la segnalazione; la frase di dove è andato il versamento, se è andato altrove.
     *
     * @param  list<int>  $queste  le rate (`rate.id`) della stessa segnalazione: per la frase non sono «altre rate»
     */
    private function riallinea(Evento $rata, ?ScritturaContabile $incasso, array $queste = []): void
    {
        $persona = $rata->anagrafiche()->first();
        $rataId = (int) ($rata->meta['context']['rata_id'] ?? 0);
        $r = $rataId > 0 ? Rata::with('rateQuote.immobile', 'pianoRate')->find($rataId) : null;
        if ($persona === null || $r === null) {
            // Senza le quote non si sa quanto è pagato: una rata in verifica torna da versare, e il condòmino può segnalare di nuovo; le altre restano.
            $meta = $rata->meta ?? [];
            if (($meta['status'] ?? null) === 'reported') {
                $meta['status'] = 'pending';
                $rata->update(['meta' => $meta]);
            }

            return;
        }
        $stato = $this->eventi->stato($r->rateQuote->where('anagrafica_id', $persona->id)->values());
        $this->eventi->applica($rata, $stato, $persona, $r);
        $meta = $rata->meta;
        $frase = $incasso !== null && $stato['status'] !== 'paid' ? $this->doveEAndato($incasso, $persona, $r, $queste) : null;
        if ($frase !== null) {
            $meta['esito_segnalazione'] = $frase;
            $meta['esito_incasso_id'] = (int) $incasso->id;
        } else {
            unset($meta['esito_segnalazione'], $meta['esito_incasso_id']);
        }
        $meta['segnalazione_chiusa_il'] = now()->toIso8601String();
        $rata->meta = $meta;
        $rata->save();
    }

    /**
     * «Il tuo versamento del 10/03/2026, € 150,00, ha pagato € 50,00 di questa rata; il resto è andato su altre rate: rata 1 di «Preventivo 2026», € 100,00.»
     * Oppure, se questa rata non l'ha toccata: «… è andato su altre rate: …. Questa rata resta da versare: quando l'hai pagata, puoi segnalarlo di nuovo.»
     * Null se il versamento è tutto su questa rata.
     */
    private function doveEAndato(ScritturaContabile $incasso, Anagrafica $persona, Rata $questa, array $queste = []): ?string
    {
        $incasso->loadMissing(['quotePagate.rata.pianoRate', 'figlie.quotePagate.rata.pianoRate']);
        $righe = $incasso->quotePagate->merge($incasso->figlie->flatMap->quotePagate)
            ->filter(fn ($q) => (int) $q->anagrafica_id === (int) $persona->id && (int) $q->importo > 0 && (int) $q->pivot->importo_pagato > 0);
        // Le rate della segnalazione (la cifra unica): con più rate la frase parla delle «rate che hai segnalato», e le sorelle non sono «altre rate».
        $segnalate = array_values(array_unique([(int) $questa->id, ...array_map('intval', $queste)]));
        $piu = count($segnalate) > 1;
        $restano = $piu ? 'Le rate che hai segnalato restano da versare: quando le hai pagate, puoi segnalarlo di nuovo.'
            : 'Questa rata resta da versare: quando l\'hai pagata, puoi segnalarlo di nuovo.';
        if ($righe->isEmpty()) {
            // Un acconto non paga nessuna rata: sta sulla sua gestione, e il portale lo dice (Coda 1244). Solo a chi l'ha versato: la cifra è sua.
            $acconto = $incasso->quotePagate->isEmpty() && $incasso->figlie->flatMap->quotePagate->isEmpty()
                && $incasso->righe()->where('anagrafica_id', $persona->id)->exists() ? (string) $incasso->gestione?->nome : '';

            return $acconto === '' ? null : 'Il tuo versamento del ' . CarbonImmutable::parse((string) $incasso->data_competenza)->format('d/m/Y') . ', '
                . self::euro((int) $incasso->righe()->where('tipo_riga', 'dare')->sum('importo')) . ", è un acconto sulla gestione «{$acconto}». " . $restano;
        }
        $suQuesta = (int) $righe->filter(fn ($q) => in_array((int) $q->rata_id, $segnalate, true))->sum(fn ($q) => (int) $q->pivot->importo_pagato);
        $altrove = $righe->filter(fn ($q) => ! in_array((int) $q->rata_id, $segnalate, true))->groupBy('rata_id')
            ->map(fn ($g) => ['rata' => $g->first()->rata, 'cifra' => (int) $g->sum(fn ($q) => (int) $q->pivot->importo_pagato)])
            ->sortBy(fn ($x) => [$x['rata']?->data_scadenza?->format('Y-m-d') ?? '', $x['rata']?->numero_rata ?? 0])->values();
        if ($altrove->isEmpty()) {
            return null;
        }
        // Una rata emessa e non ancora pubblicata non si nomina (Coda 1218): il portale la dice con le parole dei versamenti, «rate non ancora emesse».
        $nascoste = EventiRataCondomino::nascosteA((int) $persona->id, (int) $incasso->condominio_id);
        [$ignote, $note] = $altrove->partition(fn ($x) => isset($nascoste[(int) ($x['rata']?->id ?? 0)]));
        $elenco = $note->map(fn ($x) => 'rata ' . ($x['rata']?->numero_rata ?? '?') . ' di «' . ($x['rata']?->pianoRate?->nome ?? '') . '», ' . self::euro($x['cifra']))
            ->when($ignote->isNotEmpty(), fn ($e) => $e->push(($ignote->count() === 1 ? 'una rata non ancora emessa' : 'rate non ancora emesse') . ', ' . self::euro((int) $ignote->sum('cifra'))))
            ->implode('; ');
        $inizio = self::inizioDellaFrase($incasso, $righe);

        if ($piu) {
            return $suQuesta > 0
                ? $inizio . 'ha pagato ' . self::euro($suQuesta) . ' delle rate che hai segnalato; il resto è andato su altre rate: ' . $elenco . '.'
                : $inizio . 'è andato su altre rate: ' . $elenco . '. ' . $restano;
        }

        return $suQuesta > 0
            ? $inizio . 'ha pagato ' . self::euro($suQuesta) . ' di questa rata; il resto è andato su altre rate: ' . $elenco . '.'
            : $inizio . 'è andato su altre rate: ' . $elenco . '. ' . $restano;
    }

    /**
     * La stessa frase per il portale, prima che lo studio chiuda il compito (Coda 1244): l'incasso con la cifra del bonifico è già nei conti, su altre rate.
     *
     * @param  list<int>  $queste  le rate (`rate.id`) della segnalazione
     */
    public function doveEAndatoLIncasso(int $incassoId, int $anagraficaId, int $rataId, array $queste): ?string
    {
        $incasso = ScritturaContabile::find($incassoId);
        $persona = Anagrafica::find($anagraficaId);
        $rata = Rata::find($rataId);

        return $incasso === null || $persona === null || $rata === null ? null : $this->doveEAndato($incasso, $persona, $rata, $queste);
    }

    /**
     * L'ultimo incasso della persona nel palazzo della rata dopo la segnalazione, se c'è. Solo nel palazzo della rata (1554 (5), lente decide R5):
     * Anna Rossi segnala il bonifico della rata di via Roma, e lo studio registra un suo incasso di via Po; quell'incasso non chiude la segnalazione di via
     * Roma né le manda «registrato». Una rata senza palazzo non ha incasso. Né un incasso che lo studio, registrandolo, ha detto diverso dal bonifico del
     * compito (Coda 1244), né uno che è già tutto di un'altra segnalazione: Sala segnala € 427,25 per la rata 2 e € 427,25 per la 3, e l'incasso che chiude la
     * prima non chiude la seconda. Un incasso solo di € 854,50 le contiene tutte e due, e conta.
     */
    private function incassoDopoLaSegnalazione(Evento $rata, ?Evento $compito = null): ?ScritturaContabile
    {
        $persona = $rata->anagrafiche()->first();
        $dal = $rata->meta['reported_at'] ?? null;
        $palazzi = $rata->condomini()->pluck('condomini.id')->map(fn ($id) => (int) $id)->all();
        if ($persona === null || $dal === null || $palazzi === []) {
            return null;
        }
        $altri = $compito === null ? [] : Incassi\BonificiSegnalati::altriVersamenti($compito);
        $ids = DB::table('quota_scrittura')
            ->join('rate_quote', 'rate_quote.id', '=', 'quota_scrittura.rate_quota_id')
            ->join('scritture_contabili', 'scritture_contabili.id', '=', 'quota_scrittura.scrittura_contabile_id')
            ->where('rate_quote.anagrafica_id', $persona->id)
            ->whereIn('scritture_contabili.condominio_id', $palazzi)
            ->where('scritture_contabili.tipo_movimento', 'incasso_rata')
            ->where('scritture_contabili.created_at', '>=', CarbonImmutable::parse((string) $dal)->utc()->format('Y-m-d H:i:s'))
            ->distinct()->orderByDesc('scritture_contabili.id')->pluck('scritture_contabili.id')->map(fn ($id) => (int) $id)->all();
        // «Rimetti in ordine» registra di nuovo gli incassi: conta quello da cui vengono, che può essere di prima della segnalazione.
        $origini = \App\Support\Portale\BonificiInViaggio::origini($ids);
        $giaDiAltre = $compito === null ? [] : $this->giaDiAltre($ids, $origini, $persona, $palazzi, (int) $compito->id);
        foreach ($ids as $id) {
            $o = $origini[$id] ?? null;
            if ($o !== null && ! in_array($id, $giaDiAltre, true) && ! in_array($o['id'], $altri, true) && ! $o['registrato']->lessThan(CarbonImmutable::parse((string) $dal))) {
                return ScritturaContabile::find($id);
            }
        }

        return null;
    }

    /**
     * Gli incassi che le altre segnalazioni della persona, chiuse con quelli (`meta.incassi`), prendono per intero.
     *
     * @param  list<int>  $ids
     * @param  array<int, array{id: int, registrato: CarbonImmutable}>  $origini
     * @param  list<int>  $palazzi
     * @return list<int>
     */
    private function giaDiAltre(array $ids, array $origini, Anagrafica $persona, array $palazzi, int $tranne): array
    {
        $chiuse = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->where('is_completed', true)->whereKeyNot($tranne)
            ->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $persona->id))->whereHas('condomini', fn ($q) => $q->whereIn('condomini.id', $palazzi))
            ->get(['id', 'meta']);
        $prese = \App\Support\Portale\BonificiInViaggio::preseDa($chiuse);
        if ($prese === []) {
            return [];
        }
        $importi = DB::table('righe_scritture')->whereIn('scrittura_id', $ids)->where('tipo_riga', 'dare')->groupBy('scrittura_id')->selectRaw('scrittura_id, SUM(importo) as importo')->pluck('importo', 'scrittura_id');

        return array_values(array_filter($ids, fn (int $id) => isset($origini[$id], $prese[$origini[$id]['id']]) && $prese[$origini[$id]['id']] >= (int) ($importi[$id] ?? 0)));
    }

    private static function euro(int $centesimi): string
    {
        return '€ ' . number_format($centesimi / 100, 2, ',', '.');
    }
}
