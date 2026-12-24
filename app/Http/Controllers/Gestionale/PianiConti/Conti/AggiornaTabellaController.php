<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiConti\Conti;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Tabella;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\MillesimiConIlTerminato;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use App\Support\Errori\MessaggioPerLaPagina;
use App\Support\PercentualiDeiSoggetti;
use Illuminate\Support\Facades\Log;

class AggiornaTabellaController extends Controller
{
    public function __invoke(
        Request $request,
        Condominio $condominio,
        Esercizio $esercizio,
        PianoConto $pianoConto,
        Conto $conto,
        Tabella $tabella
    ): RedirectResponse {
        // Una voce che un piano approvato, emesso o chiuso tiene, con la sua riga o con quella di un capitolo sopra di lei, non cambia tabella né
        // percentuali: il motore la ripartirebbe ad altre persone (`Conto::pianiCheBloccanoLaVoce`, la stessa regola del salvataggio della voce).
        if ($rifiuto = BloccoDellaVoce::rifiutoPerLaVoce($conto)) {
            return redirect()->back()->with('message', ['message' => $rifiuto, 'type' => 'error']);
        }

        // Un coefficiente zero non ripartisce niente: il motore salta la tabella in silenzio e la voce va sulle altre. Il dialogo lo
        // impedisce già; qui si rifiuta sulla sua casella, fuori dal `try`, perché l'errore arrivi al campo e non come messaggio generico.
        PercentualiDeiSoggetti::conIlPunto($request, 'coefficiente');
        $request->validate(
            ['coefficiente' => 'required|numeric|gt:0|max:100'],
            ['coefficiente.gt' => 'Il coefficiente deve essere più di 0 e al massimo 100.', 'coefficiente.max' => 'Il coefficiente deve essere più di 0 e al massimo 100.'],
        );

        // Coda 956: con un esercizio non in corso il cambio delle tabelle della voce chiede da quando vale (`MillesimiConIlTerminato`). Fuori dal `try`: senza
        // il permesso di cambiare un anno fatto la risposta è un 403, non un messaggio generico.
        $terminato = MillesimiConIlTerminato::apri((int) $condominio->id, $request->input(MillesimiConIlTerminato::CAMPO), voce: $conto);

        try {
            DB::beginTransaction();
            $terminato->primaDelCambio();
            // Gesto 7 del registro delle modifiche, voci e tabelle: le tabelle della voce prima, per il campo «Tabelle millesimali».
            $tabelleDellaVocePrima = GestiDelRegistro::tabelleDellaVoce((int) $conto->id);

            $data = $request->validate([
                'coefficiente'              => 'required|numeric|gt:0|max:100',
                'percentuale_proprietario'  => 'required|' . PercentualiDeiSoggetti::REGOLE,
                'percentuale_inquilino'     => 'required|' . PercentualiDeiSoggetti::REGOLE,
                'percentuale_usufruttuario' => 'required|' . PercentualiDeiSoggetti::REGOLE,
            ], PercentualiDeiSoggetti::messaggi());

            // Verifica somma percentuali soggetti = 100
            $sommaPercentuali = PercentualiDeiSoggetti::somma(array_intersect_key($data, array_flip(PercentualiDeiSoggetti::CAMPI)));

            if ($sommaPercentuali !== 100.0) {
                throw new \Exception("La somma delle percentuali deve essere 100%. Attuale: {$sommaPercentuali}%");
            }

            // Recupera l'associazione esistente
            $contoTabella = DB::table('conto_tabella_millesimale')
                ->where('conto_id', $conto->id)
                ->where('tabella_id', $tabella->id)
                ->first();

            if (!$contoTabella) {
                throw new \Exception('Associazione tabella-conto non trovata.');
            }

            // -------------------------------------------------------
            // BLOCCO HARD: somma delle ALTRE tabelle + nuovo valore <= 100
            // Escludiamo la riga corrente (quella che stiamo modificando)
            // -------------------------------------------------------
            $sommaAltri = DB::table('conto_tabella_millesimale')
                ->where('conto_id', $conto->id)
                ->where('id', '!=', $contoTabella->id)
                ->sum('coefficiente');

            $nuovaSomma = round($sommaAltri + (float) $data['coefficiente'], 2);

            if ($nuovaSomma > 100) {
                $maxConsentito = round(100 - $sommaAltri, 2);
                throw new \Exception(
                    "Impossibile aggiornare: la somma dei coefficienti supererebbe il 100% " .
                    "(altre tabelle: {$sommaAltri}%). " .
                    "Valore massimo consentito per questa tabella: {$maxConsentito}%."
                );
            }
            // -------------------------------------------------------

            // Aggiorna il coefficiente
            DB::table('conto_tabella_millesimale')
                ->where('id', $contoTabella->id)
                ->update([
                    'coefficiente' => $data['coefficiente'],
                    'updated_at'   => now(),
                ]);

            // Ricrea le ripartizioni (delete + insert)
            DB::table('conto_tabella_ripartizioni')
                ->where('conto_tabella_millesimale_id', $contoTabella->id)
                ->delete();

            $ripartizioni = [
                ['soggetto' => 'proprietario',  'percentuale' => $data['percentuale_proprietario']],
                ['soggetto' => 'inquilino',      'percentuale' => $data['percentuale_inquilino']],
                ['soggetto' => 'usufruttuario',  'percentuale' => $data['percentuale_usufruttuario']],
            ];

            foreach ($ripartizioni as $r) {
                if ($r['percentuale'] > 0) {
                    DB::table('conto_tabella_ripartizioni')->insert([
                        'conto_tabella_millesimale_id' => $contoTabella->id,
                        'soggetto'                     => $r['soggetto'],
                        'percentuale'                  => $r['percentuale'],
                        'created_at'                   => now(),
                        'updated_at'                   => now(),
                    ]);
                }
            }

            GestiDelRegistro::scriviTabelleDellaVoce($conto, $tabelleDellaVocePrima, $terminato->perIlRegistro());
            if (($finestra = $terminato->dopoIlCambio()) !== null) {
                DB::rollBack();

                return MillesimiConIlTerminato::finestraPerLaPagina($finestra);
            }
            DB::commit();

            return redirect()->back()->with('message', [
                'message' => 'Associazione aggiornata con successo!',
                'type'    => 'success',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Errore durante l\'aggiornamento della tabella:', [
                'condominio_id'  => $condominio->id,
                'esercizio_id'   => $esercizio->id,
                'piano_conto_id' => $pianoConto->id,
                'conto_id'       => $conto->id,
                'tabella_id'     => $tabella->id,
                'error'          => $e->getMessage(),
            ]);

            return redirect()->back()->with('message', [
                // La frase di una regola resta com'è; un guasto diventa la frase con il riferimento, e il dettaglio va nel registro.
                'message' => MessaggioPerLaPagina::di($e, 'Aggiornamento della tabella della voce', ['conto_id' => $conto->id]),
                'type'    => 'error',
            ]);
        }
    }
}