<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Comunicazioni;

use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\Permission;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\User;
use App\Notifications\Comunicazioni\ComunicazioneProgrammataPubblicataNotification;
use App\Services\Notifiche\DestinatariNotifica;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class PubblicazioneProgrammata
{
    /** La frase per chi non può pubblicare: sotto la tendina della visibilità e come rifiuto del salvataggio. */
    public const SOLO_CHI_PUBBLICA = 'Resta in bozza: la pubblica chi ha il permesso «Pubblica comunicazioni». Chi l\'ha scritta può farlo con «Pubblica proprie comunicazioni».';

    public static function fuso(): string
    {
        return (string) config('app.user_timezone', 'Europe/Rome');
    }

    public static function daModulo(?string $valore): ?Carbon
    {
        if (empty($valore) || ! is_string($valore)) {
            return null;
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $valore)) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d\TH:i', $valore, static::fuso());
            if (! $parsed) {
                return null;
            }

            return $parsed->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function perModulo(?DateTimeInterface $utc): ?string
    {
        if ($utc === null) {
            return null;
        }

        return Carbon::instance($utc)->setTimezone(static::fuso())->format('Y-m-d\TH:i');
    }

    public static function puoProgrammare(User $user, ?Comunicazione $comunicazione = null): bool
    {
        if (! $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value) || ! $user->hasPermissionTo(Permission::PUBLISH_COMUNICAZIONI->value)) {
            return false;
        }

        if ($comunicazione !== null && ! (bool) $comunicazione->is_approved) {
            return false;
        }

        return true;
    }

    /**
     * Una bozza approvata: pubblicarla la mostra ai condòmini e fa partire l'avviso. Una comunicazione in attesa di approvazione non si vede in nessun
     * caso: la mostra l'approvazione, che ha il suo permesso.
     */
    public static function eBozzaApprovata(Comunicazione $comunicazione): bool
    {
        return (bool) $comunicazione->is_approved && ! (bool) $comunicazione->is_published;
    }

    /**
     * Chi pubblica una bozza approvata dalla modifica (Coda 695): «Pubblica comunicazioni», oppure «Pubblica proprie comunicazioni» sulla propria.
     * La programmazione ha la sua regola ({@see puoProgrammare()}): «Pubblica comunicazioni».
     */
    public static function puoPubblicare(User $user, Comunicazione $comunicazione): bool
    {
        if ($user->checkPermissionTo(Permission::PUBLISH_COMUNICAZIONI->value)) {
            return true;
        }

        return $user->checkPermissionTo(Permission::PUBLISH_OWN_COMUNICAZIONI->value)
            && $comunicazione->created_by !== null
            && (int) $comunicazione->created_by === (int) $user->id;
    }

    /** Il pianificatore vivo, con la stessa misura della pagina «Automazione cloud» e della dashboard ({@see \App\Support\Pianificatore\StatoDelPianificatore}). */
    public static function pianificatoreAttivo(): bool
    {
        return \App\Support\Pianificatore\StatoDelPianificatore::vivo();
    }

    /** La frase della programmata che non esce perché il portale dei condòmini è spento: nel registro delle modifiche e nel compito. */
    public const NON_USCITA_PORTALE_SPENTO = 'Non pubblicata all\'ora programmata: il portale dei condòmini è spento. Resta in bozza; la pubblichi tu quando vuoi.';

    public static function portaleAcceso(): bool
    {
        return (bool) rescue(fn () => \App\Support\PortaleCondomini::acceso(), true, false);
    }

    /**
     * La programmata con l'ora passata a portale spento: non esce. Torna bozza approvata senza l'ora (così riaccendere il portale non la pubblica da sé),
     * nessun avviso parte, e lo dicono una riga nel registro delle modifiche e un compito nell'Action inbox per chi l'aveva programmata, uno per comunicazione.
     */
    public static function nonUscitaPortaleSpento(Comunicazione $comunicazione): bool
    {
        $oraScelta = $comunicazione->programmata_per;
        $programmataDaId = $comunicazione->programmata_da;

        return (bool) DB::transaction(function () use ($comunicazione, $oraScelta, $programmataDaId) {
            $righe = DB::table('comunicazioni')
                ->where('id', $comunicazione->id)
                ->where('is_published', 0)
                ->whereNotNull('programmata_per')
                ->where('programmata_per', '<=', now())
                ->update(['programmata_per' => null, 'programmata_da' => null]);
            if ($righe === 0) {
                return false;
            }

            RegistroModifiche::gesto(Gesto::sulModello($comunicazione)->riepilogo(self::NON_USCITA_PORTALE_SPENTO));

            $quando = $oraScelta === null ? null : Carbon::instance($oraScelta)->setTimezone(static::fuso())->format('d/m/Y \a\l\l\e H:i');
            $condomini = $comunicazione->condomini()->pluck('condomini.id')->all();
            \App\Services\Gestionale\InboxService::createTask(
                tipo: \App\Enums\EventoTipo::SCADENZA,
                title: 'Comunicazione «' . \Illuminate\Support\Str::limit((string) $comunicazione->subject, 120, '…') . '» non pubblicata',
                description: self::NON_USCITA_PORTALE_SPENTO . ($quando !== null ? ' Era programmata per il ' . $quando . '.' : ''),
                scadenza: \App\Helpers\DateHelper::adessoComeSiLegge(),
                createdByUserId: $programmataDaId !== null ? (int) $programmataDaId : null,
                condominioId: count($condomini) === 1 ? (int) $condomini[0] : null,
                context: ['comunicazione_id' => (int) $comunicazione->id, 'portale_spento' => true],
                actionUrl: rescue(fn () => route('admin.comunicazioni.edit', $comunicazione->id, false), null, false),
            );

            return true;
        });
    }

    public static function pubblica(Comunicazione $comunicazione): bool
    {
        $adesso = now();
        $oraScelta = $comunicazione->programmata_per;
        $programmataDaId = $comunicazione->programmata_da;

        // Il registro delle modifiche (la bozza, scena 2): «Pubblicata in bacheca», firmata dal contesto (dal pianificatore «Il programma»), nella stessa
        // transazione della pubblicazione.
        $righe = DB::transaction(function () use ($comunicazione, $adesso, $oraScelta, $programmataDaId) {
            $righe = DB::table('comunicazioni')
                ->where('id', $comunicazione->id)
                ->where('is_published', 0)
                ->where('is_approved', 1)
                ->whereNotNull('programmata_per')
                ->where('programmata_per', '<=', $adesso)
                ->update([
                    'is_published'    => 1,
                    'pubblicata_il'   => $adesso,
                    'programmata_per' => null,
                    'programmata_da'  => null,
                ]);
            if ($righe > 0) {
                // «Avvisa i condòmini» di una delibera: pubblicata adesso, la sua cosa da fare è fatta e il compito si chiude.
                \App\Services\Assemblee\Seguito\AvvisoAiCondomini::dopoLaPubblicazione($comunicazione->newQuery()->findOrFail($comunicazione->id));
                $chi = $programmataDaId === null ? null : \App\Models\User::query()->whereKey($programmataDaId)->value('name');
                $quando = $oraScelta === null ? null : \App\Services\RegistroModifiche\FormatoDelValore::testo($oraScelta, 'data_ora');
                RegistroModifiche::gesto(Gesto::sulModello($comunicazione)->riepilogo('Pubblicata in bacheca'
                    . ($chi !== null ? '. Programmata da ' . $chi . ($quando !== null ? ' per il ' . str_replace(' ', ' alle ', $quando) : '') : '')));
            }

            return $righe;
        });

        if ($righe === 0) {
            return false;
        }

        try {
            $comunicazioneRiletta = Comunicazione::findOrFail($comunicazione->id);

            $destinatari = app(DestinatariNotifica::class)->perModello($comunicazioneRiletta);
            $dellAutore = $comunicazioneRiletta->created_by === null
                ? collect()
                : Anagrafica::where('user_id', $comunicazioneRiletta->created_by)->pluck('id');

            $ids = $destinatari->diff($dellAutore)->values()->all();
            if ($ids !== []) {
                DestinatariDaAvvisare::dispatch($comunicazioneRiletta, $ids, 'nuovo');
            }

            if ($programmataDaId !== null && $oraScelta !== null) {
                $utenteProgrammatore = User::find($programmataDaId);
                if ($utenteProgrammatore && $utenteProgrammatore->hasPermissionTo(Permission::PUBLISH_COMUNICAZIONI->value)) {
                    $preferenzaAccesa = DB::table('notification_preferences')
                        ->where('user_id', $utenteProgrammatore->id)
                        ->where('type', 'scheduled_communication_published')
                        ->value('enabled');

                    if ((bool) $preferenzaAccesa) {
                        Notification::send($utenteProgrammatore, new ComunicazioneProgrammataPubblicataNotification(
                            $comunicazioneRiletta,
                            $oraScelta,
                            $adesso
                        ));
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('Errore durante l\'invio degli avvisi per la comunicazione pubblicata ID ' . $comunicazione->id . ': ' . $e->getMessage());
        }

        return true;
    }

    public static function pubblicaScadute(): int
    {
        $comunicazioni = Comunicazione::query()
            ->where('is_published', false)
            ->where('is_approved', true)
            ->whereNotNull('programmata_per')
            ->where('programmata_per', '<=', now())
            ->orderBy('programmata_per')
            ->orderBy('id')
            ->get();

        // A portale spento non esce niente: ogni programmata con l'ora passata torna bozza e lo dice.
        if (! static::portaleAcceso()) {
            foreach ($comunicazioni as $comunicazione) {
                static::nonUscitaPortaleSpento($comunicazione);
            }

            return 0;
        }

        $uscite = 0;
        foreach ($comunicazioni as $comunicazione) {
            if (static::pubblica($comunicazione)) {
                $uscite++;
            }
        }

        return $uscite;
    }
}
