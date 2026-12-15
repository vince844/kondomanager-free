<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Esercizi;

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\StampeDellaChiusura;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Approva il 2026» (1.13.0-beta.3, tappa 5): la pagina a passi e i gesti intorno al clic. Il lavoro è di {@see ChiusuraDellEsercizio}; le proprietà della
 * pagina di {@see ApprovazioneDellEsercizio}. Un rifiuto riapre la pagina al passo dove si risolve, con la sua frase; ciò che la pagina non fa porta
 * all'elenco degli esercizi. Il permesso è quello delle altre pagine degli esercizi: le rotte stanno nel loro gruppo.
 */
class ApprovazioneEsercizioController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio;

    public function show(Request $request, Condominio $condominio, Esercizio $esercizio): Response|RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        try {
            $modo = ApprovazioneDellEsercizio::modo($condominio, $esercizio);
            $scelte = ApprovazioneDellEsercizio::scelteIniziali($condominio, $esercizio, self::scelteMandate($request->query('scelte')));
            $pagina = ApprovazioneDellEsercizio::per($condominio, $esercizio, $modo, $scelte)->pagina();
        } catch (ChiusuraRifiutataException $e) {
            return to_route('admin.gestionale.esercizi.index', $condominio)->with($this->flashWarning($e->getMessage()));
        }

        return Inertia::render('gestionale/esercizi/ApprovaEsercizio', [
            'condominio' => $condominio,
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'condomini' => CondominioResource::collection($this->getCondomini()),
        ] + $pagina);
    }

    /** Il clic: «Approva il 2026», o «Riporta il conguaglio» quando l'esercizio è già approvato. */
    public function store(Request $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $scelte = self::scelteMandate($request->input('scelte'));
        // Ciò che le stampe della chiusura dicono «com'era al clic» dopo non si ricostruisce: si legge adesso, e non può fermare l'approvazione.
        $alClic = StampeDellaChiusura::alClic($condominio, $esercizio, $esercizio->stato === Esercizio::APPROVATO ? ApprovazioneDellEsercizio::MODO_RIPORTA : ApprovazioneDellEsercizio::MODO_APPROVA, $scelte);
        try {
            if ($esercizio->stato === Esercizio::APPROVATO) {
                $chiusura = ChiusuraDellEsercizio::riporta($condominio, $esercizio, $scelte, $request->user());
                $detto = 'Il conguaglio ' . AperturaDellEsercizio::detto($esercizio, 'del') . ' è riportato ' . AperturaDellEsercizio::detto($chiusura->nuovoEsercizio ?? $esercizio, 'nel') . '.';
            } else {
                $chiusura = ChiusuraDellEsercizio::approva($condominio, $esercizio, $scelte, $request->user());
                $detto = ucfirst(AperturaDellEsercizio::detto($esercizio, 'il')) . ' è approvato'
                    . ($chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO ? '; il conguaglio si riporta quando il riparto è approvato.' : ' e il conguaglio è nel nuovo esercizio.');
            }
        } catch (ChiusuraRifiutataException $e) {
            return $this->rifiutato($condominio, $esercizio, $e, $scelte);
        } catch (\Throwable $e) {
            Log::error('Approvazione dell\'esercizio non riuscita', ['condominio_id' => $condominio->id, 'esercizio_id' => $esercizio->id, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return back()->withErrors(['approvazione' => 'L\'approvazione non è riuscita e non è cambiato niente. Riprova; se succede di nuovo, il registro degli errori dice perché.']);
        }

        // Le stampe si scrivono dopo il clic, fuori dalla transazione: se una non riesce l'approvazione resta valida, e la pagina lo dice.
        $nonRiuscite = StampeDellaChiusura::conserva($chiusura, $alClic);
        if ($nonRiuscite !== []) {
            $detto .= ' Ma le stampe della chiusura non sono riuscite: ' . implode(', ', $nonRiuscite) . '.';

            return to_route('admin.gestionale.esercizi.index', $condominio)->with($this->flashWarning('È approvato, ma le stampe della chiusura non sono riuscite: ' . implode(', ', $nonRiuscite)
                . '. Le altre sono conservate; il motivo è nel registro degli errori.') + ['esercizio_approvato' => [
                'esercizio_id' => (int) $esercizio->id, 'nome' => (string) $esercizio->nome, 'anno' => AperturaDellEsercizio::anno($esercizio), 'frase' => $detto,
                'rinviato' => $chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO]]);
        }

        return to_route('admin.gestionale.esercizi.index', $condominio)->with($this->flashSuccess($detto) + ['esercizio_approvato' => [
            'esercizio_id' => (int) $esercizio->id, 'nome' => (string) $esercizio->nome, 'anno' => AperturaDellEsercizio::anno($esercizio), 'frase' => $detto,
            'rinviato' => $chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO]]);
    }

    /** Una stampa della chiusura, in linea: solo se è fra le stampe di una chiusura di questo esercizio e di questo condominio. */
    public function stampa(Condominio $condominio, Esercizio $esercizio, string $documento, ArchivioDocumenti $archivio)
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $d = StampeDellaChiusura::documento($condominio, $esercizio, (int) $documento);
        abort_if($d === null || ! $archivio->esiste($d->path), 404);

        return $archivio->apri($d->path, $d->nomeDiScaricamento(), (string) $d->mime_type);
    }

    /** «Registra l'approvazione del riparto»: la data e il numero del verbale della delibera. */
    public function riparto(Request $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $dati = $request->validate(['data_delibera' => ['required', 'date'], 'numero_verbale' => ['nullable', 'string', 'max:60']],
            ['data_delibera.required' => 'Scrivi il giorno in cui l\'assemblea ha approvato il riparto.', 'data_delibera.date' => 'Il giorno non è valido.']);
        try {
            ChiusuraDellEsercizio::approvaIlRiparto($condominio, $esercizio, $dati, $request->user());
        } catch (ChiusuraRifiutataException $e) {
            return $this->rifiutato($condominio, $esercizio, $e, [], 'riparto');
        }

        return back()->with($this->flashSuccess('Il riparto ' . AperturaDellEsercizio::detto($esercizio, 'del') . ' è approvato: adesso si può riportare il conguaglio.'));
    }

    /** «Annulla l'approvazione»: il motivo fra tre e una nota. */
    public function annulla(Request $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $dati = $request->validate(['motivo' => ['required', 'string'], 'nota' => ['nullable', 'string', 'max:1000']],
            ['motivo.required' => 'Scegli perché l\'approvazione si annulla.']);
        try {
            $esito = ChiusuraDellEsercizio::annulla($condominio, $esercizio, $dati['motivo'], $dati['nota'] ?? null, $request->user());
        } catch (ChiusuraRifiutataException $e) {
            return $this->rifiutato($condominio, $esercizio, $e, [], 'annulla');
        }

        return to_route('admin.gestionale.esercizi.index', $condominio)->with($this->flashSuccess('L\'approvazione ' . AperturaDellEsercizio::detto($esercizio, 'del')
            . ' è annullata' . ($esito['avvisi'] === [] ? '.' : ': ' . implode(' ', $esito['avvisi']))));
    }

    /** «Rifai le scelte»: l'esercizio torna terminato e la pagina riparte dalle scelte di prima. */
    public function rifai(Request $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        try {
            ChiusuraDellEsercizio::rifai($condominio, $esercizio, $request->user());
        } catch (ChiusuraRifiutataException $e) {
            return $this->rifiutato($condominio, $esercizio, $e, [], 'rifai');
        }

        return to_route('admin.gestionale.esercizi.approvazione', [$condominio, $esercizio])->with($this->flashInfo('Le scelte si rifanno: ripartono da quelle di prima.'));
    }

    /** «Blocca»: con righe rimaste fuori serve la conferma esplicita (`con_le_righe_fuori`). */
    public function blocca(Request $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        try {
            ChiusuraDellEsercizio::blocca($condominio, $esercizio, $request->user(), $request->boolean('con_le_righe_fuori'));
        } catch (ChiusuraRifiutataException $e) {
            return $this->rifiutato($condominio, $esercizio, $e, [], 'blocca');
        }

        return to_route('admin.gestionale.esercizi.index', $condominio)->with($this->flashSuccess(ucfirst(AperturaDellEsercizio::detto($esercizio, 'il')) . ' è bloccato.'));
    }

    /**
     * Un rifiuto: dalla pagina si resta sulla pagina (dove l'errore dice il passo), dagli altri gesti si torna dove si era, con la frase.
     *
     * @param array<string,mixed> $scelte
     */
    private function rifiutato(Condominio $condominio, Esercizio $esercizio, ChiusuraRifiutataException $e, array $scelte, ?string $gesto = null): RedirectResponse
    {
        $errori = ['rifiuto' => $e->getMessage(), 'motivo_del_rifiuto' => $e->motivo, 'gesto' => $gesto ?? 'approva'];
        if ($gesto === null || $gesto === 'approva') {
            return back()->withErrors($errori + ['passo_del_rifiuto' => self::passoDel($e)]);
        }

        return back()->withErrors($errori);
    }

    /** Il passo dove un rifiuto si risolve. */
    private static function passoDel(ChiusuraRifiutataException $e): string
    {
        return match ($e->motivo) {
            'fondi', 'scelte' => 'decidere',
            'senza_versione' => 'delibera',
            default => 'conferma',
        };
    }

    /**
     * Le scelte della pagina: la forma è quella del servizio, l'importo di «Due importi» arriva in euro e diventa centesimi qui, una volta sola.
     *
     * @return array<string,mixed>
     */
    public static function scelteMandate(mixed $mandate): array
    {
        if (is_string($mandate) && $mandate !== '') {
            $mandate = json_decode($mandate, true);
        }
        if (! is_array($mandate)) {
            return [];
        }
        $scelte = [];
        foreach (['riparto', 'rate_non_pagate', 'rate_mai_emesse'] as $k) {
            if (isset($mandate[$k]) && is_string($mandate[$k])) {
                $scelte[$k] = $mandate[$k];
            }
        }
        foreach (['gestioni', 'accordi', 'saldi'] as $k) {
            foreach ((array) ($mandate[$k] ?? []) as $id => $valore) {
                if (is_numeric($id) && is_string($valore)) {
                    $scelte[$k][(int) $id] = $valore;
                }
            }
        }
        // Gli acconti rimasti in una gestione che finisce (Coda 1078): una scelta per persona e gestione, in una lista come gli inquilini.
        foreach ((array) ($mandate['acconti'] ?? []) as $a) {
            if (! is_array($a) || ! isset($a['gestione_id'], $a['anagrafica_id'], $a['scelta']) || ! in_array($a['scelta'], ['conguaglio', 'acconto'], true)) {
                continue;
            }
            $scelte['acconti'][] = ['gestione_id' => (int) $a['gestione_id'], 'anagrafica_id' => (int) $a['anagrafica_id'], 'scelta' => (string) $a['scelta']];
        }
        // Le unità della stessa persona compensate (Coda 1057): una scelta per persona; le cifre scritte, per unità a debito, in euro come si scrivono, diventano
        // centesimi qui, una volta sola. Un campo vuoto vale zero: la divisione non torna, e la carta lo dice.
        foreach ((array) ($mandate['compensa'] ?? []) as $c) {
            if (! is_array($c) || ! isset($c['anagrafica_id'], $c['scelta']) || ! in_array($c['scelta'], \App\Services\Gestionale\Esercizi\CompensazioneDelleUnita::SCELTE, true)) {
                continue;
            }
            $voce = ['anagrafica_id' => (int) $c['anagrafica_id'], 'scelta' => (string) $c['scelta']];
            if (is_array($c['importi'] ?? null)) {
                foreach ($c['importi'] as $chiave => $euro) {
                    if (is_string($chiave) && preg_match('/^\d+\|\d+\|\d+$/', $chiave) === 1) {
                        $voce['importi'][$chiave] = self::importoScritto($euro) ?? 0;
                    }
                }
            }
            $scelte['compensa'][] = $voce;
        }
        foreach ((array) ($mandate['inquilini'] ?? []) as $i) {
            if (! is_array($i) || ! isset($i['gestione_id'], $i['immobile_id'], $i['anagrafica_id'], $i['scelta'])) {
                continue;
            }
            $scelte['inquilini'][] = ['gestione_id' => (int) $i['gestione_id'], 'immobile_id' => (int) $i['immobile_id'], 'anagrafica_id' => (int) $i['anagrafica_id'],
                'scelta' => (string) $i['scelta'], 'importo_inquilino' => $i['scelta'] === 'due_importi' ? self::importoScritto($i['importo_inquilino'] ?? null) : null,
                'nota' => isset($i['nota']) && is_string($i['nota']) && $i['nota'] !== '' ? $i['nota'] : null];
        }

        return $scelte;
    }

    /**
     * L'importo di «Due importi» come arriva dalla pagina, in centesimi: `null` se il campo è vuoto o non è un importo («abc»). Un importo che manca non è «€ 0,00»:
     * la scelta resta fra quelle che mancano. «0,00» scritto davvero vale zero.
     */
    private static function importoScritto(mixed $scritto): ?int
    {
        if (is_int($scritto) || is_float($scritto)) {
            return MoneyHelper::toCents($scritto);
        }
        if (! is_string($scritto) || trim($scritto) === '') {
            return null;
        }
        $testo = trim($scritto);
        $numero = str_contains($testo, ',') ? str_replace(',', '.', str_replace('.', '', $testo)) : $testo;

        return is_numeric($numero) ? MoneyHelper::toCents($testo) : null;
    }
}
