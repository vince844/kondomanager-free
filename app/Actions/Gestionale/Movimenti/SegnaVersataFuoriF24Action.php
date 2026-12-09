<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\StatoPagamentoFornitore;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\RigaF24;
use App\Services\Gestionale\F24\PromemoriaDelleRitenute;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Le ritenute di una delega in bozza segnate «versate fuori dal programma»: l'F24 l'ha già fatto un altro programma, o la banca, e il programma
 * non lo deve chiedere di nuovo.
 *
 * Nasce una delega **versata**, di origine `fuori` ({@see DelegaF24::ORIGINE_FUORI}), con le sole ritenute scelte, la data del versamento e il
 * riferimento dell'F24 se c'è. Le ritenute non scelte restano nella bozza, che scende della cifra scelta; scelte tutte, la bozza non resta vuota
 * e si cancella (una bozza è una proposta, come in «Aggiorna scadenze»). Le ritenute in una delega versata non tornano nei ricalcoli
 * (`GeneraDelegheF24Action::ritenuteDaVersare`).
 *
 * L'uscita dalla banca la sceglie l'amministratore:
 * - **da registrare**: la scrittura del versamento, DARE 2202 / AVERE banca alla data del versamento, come «Registra versamento»
 *   ({@see ConfermaVersamentoF24Action::scriviVersamento()}), nell'esercizio che contiene la data, che deve essere aperto;
 * - **già nel programma**: nessuna scrittura. Il debito verso l'Erario resta sul conto finché non lo chiude la registrazione che l'amministratore
 *   aveva fatto; la ritenuta conta versata lo stesso dalla data del versamento (`RitenuteGiaVersateDelleFatture`).
 *
 * Il doppio invio non scrive due volte: la chiave della finestra è la `idempotency_key` della delega nuova. Le ritenute si rileggono nella
 * transazione col lucchetto: del condominio, non stornate, nella bozza e in nessun'altra delega viva.
 */
class SegnaVersataFuoriF24Action
{
    public function __construct(private ConfermaVersamentoF24Action $conferma) {}

    /**
     * @param  list<int>  $pagamentiIds  i pagamenti le cui ritenute si segnano versate
     * @param  int|null  $contoBancarioId  il conto da cui è uscito il denaro, solo con l'uscita da registrare
     * @return array{delega: DelegaF24, resta: int, ripetuta: bool}  la delega nata, quanto resta nella bozza, e se la richiesta era già stata fatta
     *
     * @throws \DomainException con la chiave del campo nel codice: 1 le ritenute, 2 lo stato della delega, 3 l'uscita
     */
    public function esegui(
        Condominio $condominio,
        DelegaF24 $bozza,
        array $pagamentiIds,
        string $dataVersamento,
        ?string $protocollo,
        bool $registraUscita,
        ?int $contoBancarioId,
        ?int $cassaId,
        string $chiave,
    ): array {
        $esito = DB::transaction(function () use ($condominio, $bozza, $pagamentiIds, $dataVersamento, $protocollo, $registraUscita, $contoBancarioId, $cassaId, $chiave) {
            $bozza = DelegaF24::whereKey($bozza->id)->lockForUpdate()->firstOrFail();

            // La stessa finestra inviata due volte: la delega c'è già, e non si scrive niente.
            $gia = DelegaF24::where('condominio_id', $condominio->id)->where('idempotency_key', $chiave)->first();
            if ($gia !== null) {
                return ['delega' => $gia, 'resta' => $bozza->stato === StatoDelegaF24::BOZZA ? (int) $bozza->totale_debito : 0, 'ripetuta' => true];
            }

            if ((int) $bozza->condominio_id !== (int) $condominio->id || $bozza->stato !== StatoDelegaF24::BOZZA) {
                throw new \DomainException(self::SOLO_BOZZA, 2);
            }

            $pagamentiIds = array_values(array_unique(array_map('intval', $pagamentiIds)));
            $pagamenti = PagamentoFornitore::whereIn('id', $pagamentiIds)->lockForUpdate()->get()->keyBy('id');
            foreach ($pagamentiIds as $id) {
                $p = $pagamenti->get($id);
                if ($p === null || (int) $p->condominio_id !== (int) $condominio->id || $p->pagamento_padre_id !== null
                    || $p->stato === StatoPagamentoFornitore::STORNATO || $p->stato === StatoPagamentoFornitore::STORNATO->value) {
                    throw new \DomainException('Una delle ritenute scelte non si può segnare: il pagamento non c\'è più o è stato stornato. Ricarica la pagina.', 1);
                }
            }

            // Le righe della bozza con le ritenute scelte: ogni ritenuta scelta deve essere in questa bozza.
            $legami = DB::table('riga_f24_pagamento as rp')
                ->join('righe_f24 as r', 'r.id', '=', 'rp.riga_f24_id')
                ->where('r.delega_f24_id', $bozza->id)
                ->whereIn('rp.pagamento_fornitore_id', $pagamentiIds)
                ->orderBy('r.ordine')->orderBy('rp.pagamento_fornitore_id')
                ->get(['rp.id as legame_id', 'rp.pagamento_fornitore_id', 'rp.importo', 'r.id as riga_id', 'r.codice_tributo', 'r.rateazione_mese_rif', 'r.anno_riferimento', 'r.sezione']);
            if ($legami->pluck('pagamento_fornitore_id')->map(fn ($id) => (int) $id)->unique()->count() !== count($pagamentiIds)) {
                throw new \DomainException(self::NON_PIU_IN_DELEGA, 1);
            }

            // E in nessun'altra delega viva.
            $altrove = DB::table('riga_f24_pagamento as rp')
                ->join('righe_f24 as r', 'r.id', '=', 'rp.riga_f24_id')
                ->join('deleghe_f24 as d', 'd.id', '=', 'r.delega_f24_id')
                ->whereIn('rp.pagamento_fornitore_id', $pagamentiIds)
                ->where('d.id', '!=', $bozza->id)
                ->whereNotIn('d.stato', [StatoDelegaF24::STORNATA->value, StatoDelegaF24::ANNULLATA->value])
                ->exists();
            if ($altrove) {
                throw new \DomainException('Una delle ritenute scelte è anche in un\'altra delega: ricarica la pagina.', 1);
            }

            $esercizio = $this->esercizioDellaData((int) $condominio->id, $dataVersamento);
            if ($registraUscita) {
                $this->verificaUscita($esercizio, $dataVersamento);
            }

            $totale = (int) $legami->sum('importo');
            $fuori = DelegaF24::create([
                'uuid' => (string) Str::uuid(),
                'condominio_id' => $condominio->id,
                'esercizio_id' => $esercizio?->id ?? $bozza->esercizio_id,
                // Nasce in bozza solo per il passo della scrittura, che la porta a «versata» con la sua riga di banca; senza l'uscita, versata subito.
                'stato' => $registraUscita ? StatoDelegaF24::BOZZA : StatoDelegaF24::VERSATA,
                'origine' => DelegaF24::ORIGINE_FUORI,
                'plafond' => $bozza->plafond,
                'data_scadenza' => $bozza->data_scadenza->toDateString(),
                'data_versamento' => $dataVersamento,
                'cf_contribuente' => $bozza->cf_contribuente,
                'denominazione_contribuente' => $bozza->denominazione_contribuente,
                'totale_debito' => $totale,
                'saldo' => $registraUscita ? $totale : 0,
                'motivo_codice' => $bozza->motivo_codice,
                'protocollo' => $protocollo,
                'idempotency_key' => $chiave,
                'user_id' => Auth::id(),
            ]);

            // Le righe della delega nuova: le stesse della bozza (codice tributo, mese e anno), con le sole ritenute scelte.
            $ordine = 0;
            foreach ($legami->groupBy('riga_id') as $perRiga) {
                $prima = $perRiga->first();
                $riga = RigaF24::create([
                    'delega_f24_id' => $fuori->id,
                    'ordine' => ++$ordine,
                    'sezione' => $prima->sezione ?? 'erario',
                    'codice_tributo' => $prima->codice_tributo,
                    'rateazione_mese_rif' => $prima->rateazione_mese_rif,
                    'anno_riferimento' => $prima->anno_riferimento,
                    'importo_debito' => (int) $perRiga->sum('importo'),
                ]);
                foreach ($perRiga as $l) {
                    $riga->pagamenti()->attach((int) $l->pagamento_fornitore_id, ['importo' => (int) $l->importo]);
                }
            }

            $resta = $this->togliDallaBozza($bozza, $legami);

            if ($registraUscita) {
                $fuori = $this->conferma->scriviVersamento($fuori->fresh('righe'), $dataVersamento, (int) $contoBancarioId, $cassaId, null);
            } else {
                // Senza la scrittura nessuna riga del registro racconterebbe la segnatura: la scrive il gesto, nella stessa transazione.
                \App\Services\RegistroModifiche\RegistroModifiche::gesto(\App\Services\RegistroModifiche\GestiDelRegistro::versataFuoriSegnata($fuori->fresh()));
            }

            return ['delega' => $fuori->fresh(['righe', 'scrittura']), 'resta' => $resta, 'ripetuta' => false];
        });

        // Dopo il commit: la bozza è cambiata o non c'è più, e il suo promemoria la segue.
        if (! $esito['ripetuta']) {
            app(PromemoriaDelleRitenute::class)->allineaSenzaFermare($condominio);
        }

        return $esito;
    }

    public const SOLO_BOZZA = 'Solo le ritenute di una delega in bozza si segnano versate fuori dal programma.';

    public const NON_PIU_IN_DELEGA = 'Una delle ritenute scelte non è più in questa delega: ricarica la pagina.';

    /**
     * L'esercizio del condominio che contiene il giorno del versamento (con due, quello che comincia più tardi), o `null`.
     */
    public function esercizioDellaData(int $condominioId, string $data): ?Esercizio
    {
        return Esercizio::where('condominio_id', $condominioId)
            ->whereDate('data_inizio', '<=', $data)
            ->whereDate('data_fine', '>=', $data)
            ->orderByDesc('data_inizio')->orderByDesc('id')
            ->first();
    }

    /**
     * Perché l'uscita dalla banca, a quella data, non si registra, o `null` se si può: la data deve cadere in un esercizio aperto. La banca di un
     * esercizio chiuso non si tocca più; resta «È già nel programma».
     */
    public static function motivoUscitaNonRegistrabile(?Esercizio $esercizio, string $data): ?string
    {
        $giorno = Carbon::parse($data)->format('d/m/Y');
        if ($esercizio === null) {
            return "Il {$giorno} non cade in nessun esercizio del condominio: l'uscita dalla banca non si registra. Scegli «È già nel programma».";
        }
        // F02 (1.13.0-beta.2): nel terminato l'uscita si registra ancora; in un anno approvato o bloccato no.
        if (! $esercizio->scrivibile()) {
            return "Il {$giorno} è nell'esercizio «{$esercizio->nome}», {$esercizio->stato}: l'uscita dalla banca non si registra più. Scegli «È già nel programma».";
        }

        return null;
    }

    private function verificaUscita(?Esercizio $esercizio, string $data): void
    {
        $motivo = self::motivoUscitaNonRegistrabile($esercizio, $data);
        if ($motivo !== null) {
            throw new \DomainException($motivo, 3);
        }
    }

    /**
     * Toglie dalla bozza le ritenute passate alla delega nuova: le righe scendono della cifra, quelle rimaste a zero si tolgono, il totale si rifà.
     * Senza più righe, la bozza si cancella. Restituisce quanto resta da versare nella bozza.
     *
     * @param  \Illuminate\Support\Collection<int,object>  $legami
     */
    private function togliDallaBozza(DelegaF24 $bozza, \Illuminate\Support\Collection $legami): int
    {
        DB::table('riga_f24_pagamento')->whereIn('id', $legami->pluck('legame_id')->all())->delete();
        foreach ($legami->groupBy('riga_id') as $rigaId => $perRiga) {
            $riga = RigaF24::find((int) $rigaId);
            $rimasta = (int) $riga->importo_debito - (int) $perRiga->sum('importo');
            $conAltre = DB::table('riga_f24_pagamento')->where('riga_f24_id', $riga->id)->exists();
            if ($rimasta <= 0 && ! $conAltre) {
                $riga->delete();
            } else {
                $riga->update(['importo_debito' => max(0, $rimasta)]);
            }
        }

        $righe = RigaF24::where('delega_f24_id', $bozza->id)->orderBy('ordine')->get();
        if ($righe->isEmpty()) {
            $bozza->delete();

            return 0;
        }
        foreach ($righe->values() as $i => $riga) {
            if ((int) $riga->ordine !== $i + 1) {
                $riga->update(['ordine' => $i + 1]);
            }
        }
        $totale = (int) $righe->sum('importo_debito');
        $bozza->update(['totale_debito' => $totale, 'saldo' => $totale]);

        return $totale;
    }
}
