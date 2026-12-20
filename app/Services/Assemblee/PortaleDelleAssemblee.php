<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Assemblee;

use App\Enums\Assemblee\StatoVerbale;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\User;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Support\Portale\EmailDelleAssemblee;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * I tre gesti dello studio sul portale dei condòmini (tappa 15, decisione 684): «Mostra l'assemblea ai convocati» (`assemblee.nel_portale_dal`, di serie
 * spento), «Deleghe dal portale» (`assemblee.deleghe_dal_portale`, di serie acceso) e «Pubblica nel portale» sul verbale registrato
 * (`assemblee_verbali.nel_portale_dal`). Ognuno è una riga del registro, dentro `RegistroModifiche::durante`; spegnere o togliere chiede un motivo, che è il
 * perché della riga. Lo stesso valore due volte non scrive niente. Le frasi «Adesso: …» per le pagine dello studio le scrive questa classe.
 *
 * Mostrare l'assemblea e pubblicare il verbale possono mandare le due email del portale «Nuova assemblea nel portale» e «Verbale pubblicato»: una volta sola,
 * la prima volta che i convocati le vedono con il portale acceso (decisione 1554 (3), {@see EmailDelleAssemblee}).
 */
final class PortaleDelleAssemblee
{
    /**
     * «Mostra l'assemblea ai convocati». Acceso, se i convocati la vedono per la prima volta con il portale acceso parte «Nuova assemblea nel portale» a chi
     * ha la voce accesa (decisione 1554 (3), {@see EmailDelleAssemblee::dopoUnGesto()}); spenta e riaccesa non riparte. In preparazione non la vede
     * nessuno: l'email parte quando la convocazione è spedita.
     */
    public static function mostra(Assemblea $assemblea, bool $acceso, ?string $motivo, User $utente): void
    {
        $adesso = $assemblea->nel_portale_dal !== null;
        if ($acceso === $adesso) {
            return;
        }
        $motivo = self::motivo($acceso, $motivo);
        RegistroModifiche::durante(GestiDelRegistro::nelPortale($assemblea, $acceso ? 'mostrata ai convocati nel portale' : 'tolta dal portale dei condòmini', $motivo),
            fn () => $assemblea->update(['nel_portale_dal' => $acceso ? now() : null, 'updated_by' => $utente->id]));
        if ($acceso) {
            EmailDelleAssemblee::dopoUnGesto($assemblea);
        }
    }

    /** «Deleghe dal portale». */
    public static function deleghe(Assemblea $assemblea, bool $acceso, ?string $motivo, User $utente): void
    {
        if ($acceso === (bool) $assemblea->deleghe_dal_portale) {
            return;
        }
        $motivo = self::motivo($acceso, $motivo);
        RegistroModifiche::durante(GestiDelRegistro::nelPortale($assemblea, $acceso ? 'deleghe dal portale accese' : 'deleghe dal portale spente', $motivo),
            fn () => $assemblea->update(['deleghe_dal_portale' => $acceso, 'updated_by' => $utente->id]));
    }

    /**
     * «Come si firmano» le deleghe dal portale (decisione 1541): con l'accesso o a mano (di serie), o solo a mano. Una riga del registro; senza motivo, perché
     * non toglie niente a chi ha già dato la delega: le deleghe firmate con l'accesso restano valide.
     */
    public static function firmaDelleDeleghe(Assemblea $assemblea, bool $soloAMano, User $utente): void
    {
        if ($soloAMano === (bool) $assemblea->deleghe_solo_a_mano) {
            return;
        }
        RegistroModifiche::durante(GestiDelRegistro::nelPortale($assemblea, $soloAMano ? 'deleghe dal portale solo firmate a mano'
            : 'deleghe dal portale firmate con l\'accesso o a mano', null),
            fn () => $assemblea->update(['deleghe_solo_a_mano' => $soloAMano, 'updated_by' => $utente->id]));
    }

    /**
     * «Pubblica nel portale» sul verbale registrato: la copia sottoscritta, con l'esito dei punti e il voto di ognuno, si legge nel portale. La prima volta
     * che i convocati la leggono con il portale acceso parte «Verbale pubblicato» a chi ha la voce accesa (decisione 1554 (3),
     * {@see EmailDelleAssemblee::dopoLaPubblicazione()}); tolta e ripubblicata non riparte.
     */
    public static function verbale(VerbaleDellAssemblea $verbale, bool $acceso, ?string $motivo, User $utente): void
    {
        if ($verbale->stato !== StatoVerbale::REGISTRATO) {
            throw ValidationException::withMessages(['acceso' => 'Nel portale si pubblica il verbale registrato.']);
        }
        if ($acceso === ($verbale->nel_portale_dal !== null)) {
            return;
        }
        $motivo = self::motivo($acceso, $motivo);
        $nome = 'Verbale' . ($verbale->numero !== null ? ' n. ' . $verbale->numero : '');
        RegistroModifiche::durante(
            GestiDelRegistro::delVerbale($verbale, $nome . ': ' . ($acceso ? 'copia pubblicata nel portale dei condòmini' : 'copia tolta dal portale dei condòmini'), null, $motivo),
            fn () => $verbale->update(['nel_portale_dal' => $acceso ? now() : null]),
        );
        if ($acceso) {
            EmailDelleAssemblee::dopoLaPubblicazione($verbale);
        }
    }

    /** Spegnere o togliere vuole il perché; accendere no. @throws ValidationException */
    private static function motivo(bool $acceso, ?string $motivo): ?string
    {
        $motivo = $motivo === null ? null : trim($motivo);
        if (! $acceso && ($motivo === null || $motivo === '')) {
            throw ValidationException::withMessages(['motivo' => 'Scrivi perché lo togli dal portale: resta nel registro.']);
        }

        return $acceso ? null : $motivo;
    }

    // ── Ciò che le pagine dello studio leggono ──────────────────────────────────────────────────────────────

    /**
     * Le due righe del passo «Convocazione»: `acceso`, la frase «Adesso: …», se chi guarda può cambiare (e il perché se no) e la rotta del gesto.
     *
     * @return array{mostra: array<string, mixed>, deleghe: array<string, mixed>} `deleghe` porta anche «Come si firmano»: `solo_a_mano`, `firma_adesso`,
     *     `firma_rotta`.
     */
    public static function perLaConvocazione(Assemblea $assemblea, bool $siAgisce): array
    {
        $p = ['condominio' => $assemblea->condominio_id, 'assemblea' => $assemblea->id];
        $rotta = fn (string $nome) => Route::has($nome) ? route($nome, $p) : '';
        $perche = $siAgisce ? null : 'Serve «Gestisce le assemblee».';
        $visibile = $assemblea->nel_portale_dal !== null;

        return [
            'mostra' => [
                'acceso' => $visibile,
                'adesso' => $visibile
                    ? 'i convocati la vedono nel portale dal ' . self::giorno($assemblea->nel_portale_dal) . '.'
                    : 'nel portale i convocati non la vedono. Quando la mostri, ognuno vede la sua convocazione, i punti e dà la delega; chi ha acceso l\'avviso «Nuova assemblea nel portale» riceve un\'email, una volta sola, quando la vede per la prima volta.',
                'si_puo' => $siAgisce,
                'perche' => $perche,
                'rotta' => $rotta('admin.gestionale.assemblee.convocazione.nel-portale'),
            ],
            'deleghe' => [
                'acceso' => (bool) $assemblea->deleghe_dal_portale,
                'adesso' => $assemblea->deleghe_dal_portale
                    ? 'i convocati danno la delega dal portale, finché la sala non si apre. Quelle date si vedono nella sala e nella scheda delle deleghe.'
                    : 'la delega si dà solo con il modulo di carta. Quelle già date dal portale restano, e chi le ha date le vede.',
                'si_puo' => $siAgisce,
                'perche' => $perche,
                'rotta' => $rotta('admin.gestionale.assemblee.convocazione.deleghe-dal-portale'),
                // «Come si firmano» (decisione 1541): solo a mano, o anche con l'accesso.
                'solo_a_mano' => (bool) $assemblea->deleghe_solo_a_mano,
                'firma_adesso' => $assemblea->deleghe_solo_a_mano
                    ? 'il condòmino scarica la delega intestata, la firma e ne carica la foto o il PDF.'
                    : 'il condòmino sceglie: con il suo accesso (il programma fa il PDF con il nome, il giorno e l\'ora: è una firma elettronica semplice) o a mano, con la foto o il PDF caricato.',
                'firma_rotta' => $rotta('admin.gestionale.assemblee.convocazione.firma-delle-deleghe'),
            ],
        ];
    }

    /**
     * La riga «Pubblica nel portale» di un verbale del passo «Verbale»: solo se è registrato; il perché se non si può.
     *
     * @return array{acceso: bool, adesso: string, si_puo: bool, perche: ?string, rotta: string}
     */
    public static function perIlVerbale(VerbaleDellAssemblea $verbale, Assemblea $assemblea, bool $siAgisce): array
    {
        $registrato = $verbale->stato === StatoVerbale::REGISTRATO;
        $pubblicato = $verbale->nel_portale_dal !== null;
        $visibile = $assemblea->nel_portale_dal !== null;

        return [
            'acceso' => $pubblicato,
            'adesso' => $pubblicato
                ? 'i convocati leggono la copia, l\'esito dei punti e il loro voto nel portale dal ' . self::giorno($verbale->nel_portale_dal) . '.'
                    . ($visibile ? '' : ' L\'assemblea però non è mostrata ai convocati: finché non la mostri nel passo «Convocazione» non si vede.')
                : 'il verbale non è nel portale: i convocati non leggono né la copia né l\'esito dei punti. Quando lo pubblichi, chi legge la copia e ha acceso l\'avviso «Verbale pubblicato» riceve un\'email, una volta sola, quando la vede per la prima volta.',
            'si_puo' => $siAgisce && $registrato,
            'perche' => ! $siAgisce ? 'Serve «Gestisce le assemblee».' : (! $registrato ? 'Si pubblica il verbale registrato.' : null),
            'rotta' => Route::has('admin.gestionale.assemblee.verbale.nel_portale')
                ? route('admin.gestionale.assemblee.verbale.nel_portale', [$assemblea->condominio_id, $assemblea->id, $verbale->id]) : '',
        ];
    }

    private static function giorno(?CarbonInterface $quando): string
    {
        return $quando === null ? '' : $quando->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');
    }
}
