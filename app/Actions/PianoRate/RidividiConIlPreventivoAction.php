<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\PianoRate;

use App\Enums\StatoPianoRate;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Immobile;
use App\Services\Gestionale\RidivisioneDelPiano;
use App\Services\Gestionale\TettoSulleVoci;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Ridividi e porta nel 2026» (Coda 1009, decisioni 1233 (4), 1214 e 1352 (4)): un gesto solo, in una transazione. Il piano cambia esercizio (le stesse guardie di
 * «Cambia esercizio») e si ricalcola con gli importi del preventivo del nuovo anno (il percorso di «Ricalcola»). Il registro ha una riga, con le cifre di prima e di
 * dopo per ogni persona e la nota se c'è. Un rifiuto è un `DomainException` con la sua frase, o un errore sull'`impronta` se le cifre non sono più quelle che la
 * finestra ha mostrato (decisione 1365 (1)): niente resta scritto.
 */
final class RidividiConIlPreventivoAction
{
    /** La frase del rifiuto quando le cifre di adesso non sono quelle che la finestra ha mostrato (decisione 1365 (1)). */
    public const CIFRE_CAMBIATE = 'Le cifre sono cambiate dopo che hai aperto la finestra: chiudila e riaprila per vedere quelle di adesso.';

    public function __construct(
        private readonly RidivisioneDelPiano $ridivisione,
        private readonly GeneratePianoRateAction $genera,
        private readonly RigeneraRateTenendoILegami $rigenera,
    ) {
    }

    /**
     * @param  string|null  $impronta  l'impronta delle cifre che la finestra ha mostrato (`RidivisioneDelPiano::lettura`); senza, il gesto si rifiuta
     * @return array{piano: PianoRate, nuovo: Esercizio, persone: int}
     *
     * @throws ValidationException sull'`impronta` se le cifre di adesso non sono quelle mostrate
     */
    public function execute(Condominio $condominio, PianoRate $piano, ?string $nota = null, ?string $impronta = null): array
    {
        abort_unless((int) $piano->condominio_id === (int) $condominio->id, 404);
        $euro = fn (int $c) => RidivisioneDelPiano::euro($c);

        return DB::transaction(function () use ($condominio, $piano, $nota, $impronta, $euro) {
            // Le unità bloccate come prima istruzione, come il ricalcolo: la generazione legge titolari e saldi, e la lettura qui sotto è quella che si scrive.
            Immobile::bloccaDelCondominio((int) $condominio->id);
            $dove = $this->ridivisione->dove($piano);
            if ($dove['motivo'] !== null) {
                throw new \DomainException($dove['motivo']);
            }
            // E le quote bloccate: un'emissione arrivata in questo istante, che la lettura qui sopra non vede ancora, ferma il gesto (Coda 1228).
            RigeneraRateTenendoILegami::fermaSeIntantoSonoCambiate($piano);
            $lettura = $this->ridivisione->lettura($piano);
            if ($lettura === null) {
                throw new \DomainException('Con il preventivo del nuovo anno il piano si divide come adesso: non c\'è niente da ridividere.');
            }
            // Decisione 1365 (1): il gesto scrive le cifre che la finestra ha mostrato. Rifatte qui, prima di scrivere: se il preventivo, un titolare o i
            // millesimi sono cambiati dopo che la finestra si è aperta, l'impronta non è la stessa e il gesto si rifiuta. Così anche una richiesta senza
            // l'impronta, che non dice quali cifre si sono viste.
            if ($impronta === null || ! hash_equals($lettura['impronta'], $impronta)) {
                throw ValidationException::withMessages(['impronta' => self::CIFRE_CAMBIATE]);
            }
            /** @var Esercizio $nuovo */
            $nuovo = $dove['nuovo'];
            $attuale = $dove['attuale'];

            $gesto = Gesto::sulModello($piano)
                ->riepilogo('Piano rate «' . $piano->nome . '» ridiviso con il preventivo ' . $lettura['nuovo']['anno'] . ' e portato dall\'esercizio «' . $attuale->nome
                    . '» all\'esercizio «' . $nuovo->nome . '»: ' . count($lettura['persone']) . (count($lettura['persone']) === 1 ? ' condòmino cambia' : ' condòmini cambiano'))
                ->perche($nota)
                ->campo('esercizio_id', 'Esercizio del piano', (string) $attuale->nome, (string) $nuovo->nome, (int) $attuale->id, (int) $nuovo->id);
            foreach ($lettura['persone'] as $p) {
                $gesto->campo('quote_' . $p['id'], $p['nome'] . ' (piano intero)', $euro($p['oggi']), $euro($p['dopo']), $p['oggi'], $p['dopo']);
            }

            return RegistroModifiche::durante($gesto, fn () => $this->scrivi($condominio, $piano, $nuovo, $attuale, $lettura));
        });
    }

    /**
     * Il cambio d'esercizio e il ricalcolo, dentro il gesto del registro.
     *
     * @return array{piano: PianoRate, nuovo: Esercizio, persone: int}
     */
    private function scrivi(Condominio $condominio, PianoRate $piano, Esercizio $nuovo, Esercizio $attuale, array $lettura): array
    {
        $vecchioStato = $piano->stato;
        $piano->esercizio_id = $nuovo->id;
        $piano->save();
        if (($perche = $this->sforo($piano, $nuovo, $attuale)) !== null) {
            throw new \DomainException('Il piano «' . $piano->nome . '» non passa all\'esercizio «' . $nuovo->nome . '»: ' . $perche
                . ' Lascialo nel suo esercizio, o togli la voce da uno dei due piani prima di ridividerlo.');
        }
        if ($vecchioStato === StatoPianoRate::APPROVATO) {
            PianoRateStatusUpdated::dispatch($condominio, $nuovo, $piano, Auth::user(), $vecchioStato, StatoPianoRate::BOZZA);
        }
        $this->rigenera->esegui($piano, fn () => $this->genera->execute(pianoRate: $piano, esercizio: $nuovo, scriviLaRigaVuota: true));
        if ($vecchioStato === StatoPianoRate::APPROVATO) {
            PianoRateStatusUpdated::dispatch($condominio, $nuovo, $piano, Auth::user(), StatoPianoRate::BOZZA, $vecchioStato);
        }

        return ['piano' => $piano->refresh(), 'nuovo' => $nuovo, 'persone' => count($lettura['persone'])];
    }

    /** Il tetto sulle voci nell'esercizio di arrivo (`PianoRateController::sforoNellEsercizio`), dopo aver scritto l'esercizio. */
    private function sforo(PianoRate $piano, Esercizio $nuovo, Esercizio $prima): ?string
    {
        $sforo = app(TettoSulleVoci::class)->primoSforo($piano, $nuovo, null, $prima);
        if ($sforo === null) {
            return null;
        }
        if (($sforo['intero'] ?? false) && $sforo['piani'] === []) {
            return TettoSulleVoci::giaChiesta($sforo, false) . ' e questo piano ne chiede ' . TettoSulleVoci::euro($sforo['chiede']) . '.';
        }

        return TettoSulleVoci::giaChiesta($sforo, false) . ', restano ' . TettoSulleVoci::euro($sforo['residuo']) . ' da chiedere e questo piano ne chiede '
            . TettoSulleVoci::euro($sforo['chiede']) . ($sforo['capitolo'] !== null ? ' con il capitolo «' . $sforo['capitolo'] . '»' : '') . '.';
    }
}
