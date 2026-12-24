<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Assemblee\OggettoDelPunto;
use App\Models\Assemblee\PuntoDellOrdineDelGiorno;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use App\Services\Gestionale\InvioDellaStampaDelRiporto;
use App\Services\Gestionale\VersioniDelRendiconto;

/**
 * La strada della chiusura (1.13.0-beta.3, tappa 5): dove è arrivato il condominio fra «Apri il 2027» e «Blocca», in sei passi — Apri, Rendiconto presentato,
 * Assemblea, Approva, Chiedi il conguaglio, Blocca —, ognuno fatto, di adesso o dopo, con la data o una riga grigia. Un solo pulsante nero, quello del passo di
 * adesso; dopo l'approvazione, fino al blocco, anche «Rifai le scelte» e «Annulla l'approvazione», chiari.
 *
 * Non scrive niente e legge ciò che è già scritto; calcola il riporto solo con righe rimaste fuori, per sapere se si possono ancora riportare. Va sull'esercizio più vecchio terminato o approvato, non bloccato, con un esercizio
 * dopo; se ce n'è un altro, lo dice con una riga grigia sotto.
 */
final class StradaDellaChiusura
{
    /**
     * La strada per le schede del rendiconto (rotte `esercizi.rendiconto.*`, lo stato patrimoniale): solo se l'esercizio della pagina è quello che la strada segue.
     *
     * @return array<string,mixed>|null
     */
    public static function perLaPaginaDelRendiconto(\Illuminate\Http\Request $request): ?array
    {
        $nome = (string) $request->route()?->getName();
        if (! str_starts_with($nome, 'admin.gestionale.esercizi.rendiconto.') && $nome !== 'admin.gestionale.esercizi.stato-patrimoniale.index') {
            return null;
        }
        $condominio = $request->route('condominio');
        $esercizio = $request->route('esercizio');
        $condominio = $condominio instanceof Condominio ? $condominio : Condominio::find($condominio);
        $id = $esercizio instanceof Esercizio ? $esercizio->id : $esercizio;
        if ($condominio === null || $id === null) {
            return null;
        }
        $strada = self::per($condominio);

        return $strada !== null && (int) $strada['esercizio']['id'] === (int) $id ? $strada : null;
    }

    /** @return array<string,mixed>|null null: nessun esercizio da chiudere */
    public static function per(Condominio $condominio): ?array
    {
        $esercizi = Esercizio::query()->where('condominio_id', $condominio->id)->orderBy('data_inizio')->get();
        $daChiudere = $esercizi->filter(fn (Esercizio $e) => in_array($e->stato, [Esercizio::TERMINATO, Esercizio::APPROVATO], true)
            && $esercizi->contains(fn (Esercizio $d) => $d->data_inizio->gt($e->data_inizio)))->values();
        if ($daChiudere->isEmpty()) {
            return null;
        }
        /** @var Esercizio $e */
        $e = $daChiudere->first();
        $dopo = $esercizi->first(fn (Esercizio $d) => $d->data_inizio->gt($e->data_inizio));
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $e->id);
        $versioni = RendicontoVersione::query()->where('esercizio_id', $e->id)->whereIn('stato', [RendicontoVersione::PRESENTATA, RendicontoVersione::APPROVATA, RendicontoVersione::SOSTITUITA])
            ->orderBy('numero')->get();
        $approvata = $versioni->first(fn (RendicontoVersione $v) => $v->stato === RendicontoVersione::APPROVATA);
        $ultima = $versioni->last();
        $c = ['condominio' => $condominio->id, 'esercizio' => $e->id];
        $il = AperturaDellEsercizio::detto($e, 'il');
        $approvato = in_array($e->stato, [Esercizio::APPROVATO], true) && $chiusura !== null;
        $rinviato = $chiusura?->stato === ChiusuraEsercizio::RIPORTO_RINVIATO;
        $fuori = (array) ($chiusura?->righe['fuori'] ?? []);
        $versione = $approvato ? VersioniDelRendiconto::perLaChiusura($e) : null;
        $riparto = $versione === null ? null : ChiusuraDellEsercizio::ripartoDi($versione);
        $saldiLiberi = $chiusura === null ? 0 : Saldo::query()->where('chiusura_id', $chiusura->id)->whereNull('piano_rate_id')->where('is_applicato', false)->where('saldo_iniziale', '!=', 0)->count();
        // Una riga rimasta fuori che non ha ancora una cifra non ferma la strada: resta fuori, e la finestra «Blocca» ne chiede la conferma (Coda 1172).
        $siRiportaAncora = $approvato && ! $rinviato && $fuori !== [] && ChiusuraDellEsercizio::leRigheFuoriSiRiportano($condominio, $e);
        $conguaglioChiesto = $approvato && ! $rinviato && ! $siRiportaAncora && $saldiLiberi === 0;
        $blocco = match (true) {
            ! $approvato => ['dal' => null, 'perche' => 'non_approvato'],
            $fuori !== [] && ! $rinviato && ! $siRiportaAncora => ChiusuraDellEsercizio::quandoSiBloccaDa($versione, false, []),
            default => ChiusuraDellEsercizio::quandoSiBlocca($e),
        };
        $inAssemblea = $ultima === null || $approvata !== null ? null : self::assemblea($ultima, $condominio);

        $fatti = [true, $versioni->isNotEmpty(), $approvata !== null, $approvato, $conguaglioChiesto, false];
        $adesso = array_search(false, $fatti, true);
        $nomi = ['Apri', 'Rendiconto presentato', 'Assemblea', 'Approva', 'Chiedi il conguaglio', 'Blocca'];
        $date = [$dopo->created_at?->format('Y-m-d'), $ultima === null ? null : VersioniDelRendiconto::emessaIl($ultima)->format('Y-m-d'), $approvata?->data_delibera?->format('Y-m-d'),
            $chiusura?->approvata_il?->format('Y-m-d'), $conguaglioChiesto ? $chiusura?->riportata_il?->format('Y-m-d') : null, null];
        $righe = [
            'Aperto ' . AperturaDellEsercizio::detto($dopo, 'il'),
            $ultima === null ? 'Non ancora fermato' : 'Versione ' . $ultima->numero,
            $inAssemblea !== null ? $inAssemblea['frase'] : ($approvata === null ? 'Non ancora deliberata' : 'Verbale ' . ($approvata->numero_verbale ?? 'senza numero')),
            $approvato ? ($rinviato ? 'Riporto rinviato' : 'Conguaglio riportato') : 'Dopo la delibera',
            $conguaglioChiesto ? 'Saldi nei piani rate' : ($saldiLiberi > 0 ? $saldiLiberi . ($saldiLiberi === 1 ? ' saldo fuori da un piano' : ' saldi fuori da un piano') : 'Dopo l\'approvazione'),
            // Corta come le altre: la frase intera è nella finestra «Blocca».
            $blocco['dal'] !== null ? 'Dal ' . ApprovazioneDellEsercizio::giorno($blocco['dal']) : ($approvato ? self::rigaDelBlocco($blocco['perche']) : 'Dopo i trenta giorni'),
        ];
        $passi = [];
        foreach ($nomi as $i => $nome) {
            $passi[] = ['chiave' => ['apri', 'presentato', 'assemblea', 'approva', 'conguaglio', 'blocca'][$i], 'nome' => $nome,
                'stato' => $fatti[$i] ? 'fatto' : ($i === $adesso ? 'adesso' : 'dopo'), 'data' => $fatti[$i] ? $date[$i] : null, 'riga' => $righe[$i]];
        }

        $altri = $daChiudere->slice(1)->map(fn (Esercizio $x) => AperturaDellEsercizio::detto($x, 'il'))->values()->all();

        return [
            'esercizio' => ['id' => (int) $e->id, 'nome' => (string) $e->nome, 'il' => $il, 'anno' => AperturaDellEsercizio::anno($e), 'stato' => $e->stato],
            'passi' => $passi,
            'azione' => self::azione((int) $adesso, $e, $condominio, $c, $riparto, $rinviato, $siRiportaAncora, $chiusura, $dopo, $inAssemblea, $il),
            'secondarie' => $approvato ? array_merge(
                // Il verbale non diceva del riparto e il conguaglio è già riportato (1313 (3)): la delibera del riparto si registra dopo, senza toccare una cifra.
                $riparto === 'non_detto' && ! $rinviato ? [['chiave' => 'riparto', 'etichetta' => 'Registra l\'approvazione del riparto']] : [],
                // La stampa del riporto si manda con il conguaglio già riportato: con il riporto rinviato non c'è ancora niente da dire alle persone.
                $rinviato ? [] : [['chiave' => 'stampa_riporto', 'etichetta' => 'Manda la stampa del riporto']],
                [['chiave' => 'rifai', 'etichetta' => 'Rifai le scelte'], ['chiave' => 'annulla', 'etichetta' => 'Annulla l\'approvazione']]
            ) : [],
            'altro_anno' => $altri === [] ? null : 'Dopo ' . $il . ' c\'è da chiudere anche ' . implode(' e ', $altri) . '.',
            'blocco' => $blocco + ['frase' => $approvato ? ApprovazioneDellEsercizio::fraseDelBlocco($blocco) : null],
            'con_le_righe_fuori' => $fuori !== [],
            'fuori' => array_map(fn (array $f) => ['nome' => $f['nome'], 'unita' => $f['unita'], 'frase' => $f['frase']], $fuori),
            // Una persona una volta sola: con la gestione finita sull'ordinaria ha due saldi di riporto, uno per gestione di partenza.
            'con_un_riporto' => $approvato ? array_values(array_unique(array_map(fn (array $r) => ['nome' => $r['nome'] ?? '', 'unita' => $r['unita'] ?? null],
                array_filter((array) ($chiusura->righe['persone'] ?? []), fn (array $r) => ($r['saldo_id'] ?? null) !== null)), SORT_REGULAR)) : [],
            'indirizzi' => [
                'riparto' => route('admin.gestionale.esercizi.approvazione.riparto', $c, false),
                'annulla' => route('admin.gestionale.esercizi.approvazione.annulla', $c, false),
                'rifai' => route('admin.gestionale.esercizi.approvazione.rifai', $c, false),
                'blocca' => route('admin.gestionale.esercizi.approvazione.blocca', $c, false),
                // Le quattro rotte della finestra «Manda la stampa del riporto»: solo con il conguaglio riportato.
                'stampa_riporto' => $approvato && ! $rinviato ? [
                    'opzioni' => route('admin.gestionale.esercizi.stampa-riporto.opzioni', $c, false),
                    'anteprima' => route('admin.gestionale.esercizi.stampa-riporto.anteprima', $c, false),
                    'invia' => route('admin.gestionale.esercizi.stampa-riporto.invia', $c, false),
                    'pdf' => route('admin.gestionale.esercizi.stampa-riporto.pdf', $c, false),
                ] : null,
            ],
            // Chi ha già ricevuto la stampa del riporto, per la finestra «Annulla l'approvazione»: l'annullamento non la ritira.
            'stampa_riporto_partita' => $approvato ? InvioDellaStampaDelRiporto::chiLHaRicevuta($condominio, $e, $chiusura) : ['partita' => [], 'in_coda' => []],
            'verbale' => $approvata === null ? null : ['data' => $approvata->data_delibera?->format('Y-m-d'), 'numero' => $approvata->numero_verbale],
        ];
    }

    /**
     * Il pulsante nero del passo di adesso: `link` (una pagina) o `finestra` (un gesto con la sua finestra).
     *
     * @param array<string,int> $c
     * @param array{frase:string, assemblea_id:int}|null $inAssemblea
     * @return array<string,mixed>
     */
    private static function azione(int $adesso, Esercizio $e, Condominio $condominio, array $c, ?string $riparto, bool $rinviato, bool $siRiportaAncora, ?ChiusuraEsercizio $chiusura,
        Esercizio $dopo, ?array $inAssemblea, string $il): array
    {
        $pagina = route('admin.gestionale.esercizi.approvazione', $c, false);

        return match (true) {
            $adesso === 1 => ['tipo' => 'link', 'etichetta' => 'Ferma il rendiconto per l\'assemblea', 'href' => route('admin.gestionale.esercizi.rendiconto.sintesi', $c, false)],
            $adesso === 2 && $inAssemblea !== null => ['tipo' => 'link', 'etichetta' => 'Apri l\'assemblea', 'href' => route('admin.gestionale.assemblee.show',
                ['condominio' => $condominio->id, 'assemblea' => $inAssemblea['assemblea_id']], false)],
            $adesso === 2 => ['tipo' => 'link', 'etichetta' => 'Registra l\'approvazione del rendiconto', 'href' => route('admin.gestionale.esercizi.rendiconto.sintesi', $c, false)],
            $adesso === 3 => ['tipo' => 'link', 'etichetta' => 'Approva ' . $il, 'href' => $pagina],
            $adesso === 4 && ($rinviato || $siRiportaAncora) => $riparto !== null && $riparto !== 'si' && $rinviato
                ? ['tipo' => 'finestra', 'chiave' => 'riparto', 'etichetta' => 'Registra l\'approvazione del riparto']
                : ['tipo' => 'link', 'etichetta' => 'Riporta il conguaglio', 'href' => $pagina],
            $adesso === 4 => ['tipo' => 'link', 'etichetta' => 'Rendi incassabili questi saldi', 'href' => route('admin.gestionale.esercizi.piani-rate.create', [
                'condominio' => $condominio->id, 'esercizio' => $dopo->id, 'origine' => 'saldi', 'gestione_id' => self::primaGestioneConSaldoLibero($chiusura)], false)],
            default => ['tipo' => 'finestra', 'chiave' => 'blocca', 'etichetta' => 'Blocca'],
        };
    }

    private static function primaGestioneConSaldoLibero(?ChiusuraEsercizio $chiusura): ?int
    {
        return $chiusura === null ? null : Saldo::query()->where('chiusura_id', $chiusura->id)->whereNull('piano_rate_id')->where('is_applicato', false)->where('saldo_iniziale', '!=', 0)->orderBy('id')->value('gestione_id');
    }

    /** @return array{frase:string, assemblea_id:int}|null */
    private static function assemblea(RendicontoVersione $versione, Condominio $condominio): ?array
    {
        $punto = PuntoDellOrdineDelGiorno::query()->whereIn('id', OggettoDelPunto::query()->where('oggetto_tipo', 'rendiconto_versione')->where('oggetto_id', $versione->id)->select('punto_id'))
            ->with('assemblea')->orderByDesc('id')->first();
        if ($punto === null || $punto->assemblea === null) {
            return null;
        }

        return ['frase' => 'In assemblea il ' . ($punto->assemblea->data?->format('d/m/Y') ?? ''), 'assemblea_id' => (int) $punto->assemblea->id];
    }

    /** La riga grigia sotto «Blocca» quando il giorno non si sa ancora: che cosa manca, in poche parole. */
    private static function rigaDelBlocco(?string $perche): string
    {
        return match ($perche) {
            'riporto_rinviato' => 'Dopo il riporto',
            'righe_fuori' => 'Dopo le righe rimaste fuori',
            'impugnata' => 'Delibera impugnata',
            'manca_una_consegna' => 'Manca una consegna del verbale',
            default => 'Dopo i trenta giorni',
        };
    }
}
