<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Segnalazioni;

use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\SegnalazioneService;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Support\Segnalazioni\AssegnazioneSegnalazioni;
use App\Support\Segnalazioni\AvvisiDopoLaModifica;
use Illuminate\Support\Facades\Log;

/**
 * Le azioni in blocco dell'elenco «Segnalazioni» dello studio (decisioni 941 e 943). A ogni segnalazione scelta si applica
 * la regola dell'azione della scheda, con il suo permesso e i suoi avvisi, una per volta:
 *
 * - stato e priorità come le azioni veloci (`SegnalazioneController::aggiornaParametro`): nessuna email, «Chiusa» chiude il
 *   compito dell'Action inbox per il salvataggio del modello (`CompitoDellaSegnalazione`);
 * - l'assegnazione come `SegnalazioneAssegnazioneController` (`AssegnazioneSegnalazioni::assegna`, con i suoi avvisi);
 * - l'approvazione come `SegnalazioneApprovalController`: approvata e pubblicata, poi l'evento per chi l'ha scritta; con il
 *   portale dei condòmini spento approvata e basta (decisione 1555 (1));
 * - l'evidenza come «Modifica», che oggi è l'unico posto dove si cambia;
 * - la cancellazione come `destroy`: il modello porta via gli allegati e il compito dell'Action inbox.
 *
 * Il server fa dove può: ogni metodo dice quante ha fatto e quante no. Il giro è quello comune (`ApplicaInBlocco`), con
 * il perimetro dell'elenco dello studio (`SegnalazioneService::baseDellElencoStudio`): un id che l'elenco non mostra è
 * rifiutato come uno che il permesso non lascia toccare.
 */
class SegnalazioniInBlocco
{
    public function __construct(private readonly SegnalazioneService $segnalazioni) {}

    /**
     * @param  list<int>  $ids
     * @param  'stato'|'priority'  $campo
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    public function parametro(User $user, array $ids, string $campo, string $valore): array
    {
        return $this->perOgnuna($user, $ids, 'update', function (Segnalazione $s) use ($user, $campo, $valore) {
            if ((string) $s->{$campo} === $valore) {
                return true;
            }

            $prima = AvvisiDopoLaModifica::destinatariPrima($s);
            $s->update([$campo => $valore, 'updated_by' => $user->id]);
            AvvisiDopoLaModifica::avvisa($s, $prima, [$campo => $valore]);

            return true;
        });
    }

    /**
     * Chi la riceve si controlla prima, una volta, nel controller (`AssegnazioneSegnalazioni::puoRicevere`).
     *
     * @param  list<int>  $ids
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    public function assegna(User $user, array $ids, ?User $aChi): array
    {
        return $this->perOgnuna($user, $ids, 'assegna', function (Segnalazione $s) use ($user, $aChi) {
            AssegnazioneSegnalazioni::assegna($s, $aChi, $user);

            return true;
        });
    }

    /**
     * Con il portale dei condòmini spento (decisione 1555 (1), come le comunicazioni e i documenti) l'approvazione vale, ma la
     * segnalazione resta non pubblicata e l'evento per chi l'ha scritta non parte. Lo stato del portale lo legge il controller, una
     * volta, perché ne dipende anche il messaggio.
     *
     * @param  list<int>  $ids
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    public function approva(User $user, array $ids, bool $portaleSpento = false): array
    {
        return $this->perOgnuna($user, $ids, 'approve', function (Segnalazione $s) use ($user, $portaleSpento) {
            if ($s->is_approved) {
                return null;
            }

            $s->is_approved = true;
            $s->is_published = ! $portaleSpento;
            $s->save();

            if ($portaleSpento) {
                return true;
            }

            try {
                NotifyUserOfApprovedSegnalazione::dispatch($s, $user);
            } catch (\Throwable $e) {
                Log::error('Error sending email for approved ticket ID: ' . $s->id . ' - ' . $e->getMessage());
            }

            return true;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    public function evidenza(User $user, array $ids, bool $inEvidenza): array
    {
        return $this->perOgnuna($user, $ids, 'update', function (Segnalazione $s) use ($user, $inEvidenza) {
            if ((bool) $s->is_featured !== $inEvidenza) {
                $s->forceFill(['is_featured' => $inEvidenza, 'updated_by' => $user->id])->save();
            }

            return true;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    public function elimina(User $user, array $ids): array
    {
        return $this->perOgnuna($user, $ids, 'delete', function (Segnalazione $s) {
            $s->delete();

            return true;
        });
    }

    /**
     * Il giro comune (`ApplicaInBlocco`): la segnalazione che non c'è più, che l'elenco non mostra o che chi guarda non può
     * toccare è un «no»; un errore anche, e va nel registro. Il lavoro torna `true` se fatto, `null` se non serviva
     * (contato in `gia`).
     *
     * @param  list<int>  $ids
     * @param  callable(Segnalazione): (bool|null)  $lavoro
     * @return array{fatti: int, gia: int, rifiutati: int}
     */
    private function perOgnuna(User $user, array $ids, string $permesso, callable $lavoro): array
    {
        $esito = ApplicaInBlocco::aOgnuno(
            $user,
            Segnalazione::class,
            $ids,
            $permesso,
            fn (Segnalazione $s) => $lavoro($s) === true ? ApplicaInBlocco::FATTO : ApplicaInBlocco::GIA,
            fn ($q) => $q->whereIn('segnalazioni.id', $this->segnalazioni->baseDellElencoStudio()->select('segnalazioni.id')),
        );

        return ['fatti' => $esito['fatti'], 'gia' => $esito['gia'], 'rifiutati' => $esito['rifiutati']];
    }
}
