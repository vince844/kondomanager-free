<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti;

use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Documenti\VersioniDeiDocumenti;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use App\Traits\ZipDeiDocumenti;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Le azioni in blocco dell'archivio «Documenti» dello studio (decisione 946). Valgono solo per i documenti dell'archivio,
 * quelli senza un proprietario, come le rotte della card (`DocumentoController::soloDellArchivio`); a ogni documento la
 * regola della card:
 *
 * - «Approva» come `DocumentoApprovalController` per uno da approvare: approvato e pubblicato, con l'avviso a chi l'ha
 *   caricato; quelli già approvati non si toccano, perché lì il pulsante della card toglierebbe l'approvazione. Con il
 *   portale spento, come la card (decisione 1438): approvato, non pubblicato, nessun avviso, e la frase del portale;
 * - «Aggiungi una categoria»: un documento ne ha più d'una, quindi si aggiunge e le altre restano, con la «Storia» come
 *   nel modulo (`RegistroModifiche::legame`);
 * - «Sposta in» (dal menu della card, decisione 1356, e dalla barra, decisione 1357): il documento resta solo nella categoria scelta, anche se prima ne
 *   aveva più d'una; per aggiungerne una senza togliere le altre c'è «Aggiungi una categoria»;
 * - «Scarica ZIP»: i file dei documenti che chi guarda può scaricare, con il nome dello scaricamento;
 * - la cancellazione come `destroy`: il documento se ne va con le sue versioni di prima.
 */
class DocumentiInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;
    use ZipDeiDocumenti;

    public function approva(InBloccoRequest $request): RedirectResponse
    {
        $user = $request->user();
        // La regola della card (`ScaricaEApprovaDocumento::alternaLApprovazione`): con il portale spento l'approvazione vale,
        // ma il documento non si pubblica e non avvisa nessuno.
        $portaleSpento = PortaleCondomini::spento();
        $esito = ApplicaInBlocco::aOgnuno($user, Documento::class, $request->ids(), 'approve', function (Documento $d) use ($user, $portaleSpento) {
            if ($d->is_approved) {
                return ApplicaInBlocco::GIA;
            }

            $d->is_approved = true;
            $d->is_published = ! $portaleSpento;
            $d->save();

            if ($portaleSpento) {
                return ApplicaInBlocco::FATTO;
            }

            try {
                NotifyUserOfApprovedDocumento::dispatch($d, $user);
            } catch (\Throwable $e) {
                Log::error('Error sending email for approved documento ID: ' . $d->id . ' - ' . $e->getMessage());
            }

            return ApplicaInBlocco::FATTO;
        }, self::archivio(...));

        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = $portaleSpento
                ? PortaleCondomini::DOCUMENTO_APPROVATO_NON_PUBBLICATO
                : trans_choice('documenti.in_blocco.approvati', $esito['fatti'], ['count' => $esito['fatti']]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.gia_approvati', $esito['gia'], ['count' => $esito['gia']]);
        }

        $risposta = $this->rispostaInBlocco($esito, $frasi, 'documenti.in_blocco');

        // Come la card: approvati ma non pubblicati è un messaggio giallo, anche quando tutti sono andati.
        if ($portaleSpento && $esito['fatti'] > 0) {
            $risposta->with($this->flashWarning((string) ($risposta->getSession()->get('message')['message'] ?? '')));
        }

        return $risposta;
    }

    public function categoria(InBloccoRequest $request): RedirectResponse
    {
        $categoria = CategoriaDocumento::query()->findOrFail((int) $request->validated('categoria_id'));
        $esito = ApplicaInBlocco::aOgnuno($request->user(), Documento::class, $request->ids(), 'update', function (Documento $d) use ($categoria) {
            if ($d->categorie()->whereKey($categoria->id)->exists()) {
                return ApplicaInBlocco::GIA;
            }

            RegistroModifiche::legame($d, 'categorie', 'Categorie', fn () => $d->categorie()->syncWithoutDetaching([$categoria->id]), 'name');

            return ApplicaInBlocco::FATTO;
        }, self::archivio(...));

        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.categoria', $esito['fatti'], ['count' => $esito['fatti'], 'nome' => $categoria->name]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.gia_categoria', $esito['gia'], ['count' => $esito['gia']]);
        }

        return $this->rispostaInBlocco($esito, $frasi, 'documenti.in_blocco');
    }

    public function sposta(InBloccoRequest $request): RedirectResponse
    {
        $categoria = CategoriaDocumento::query()->findOrFail((int) $request->validated('categoria_id'));
        $esito = ApplicaInBlocco::aOgnuno($request->user(), Documento::class, $request->ids(), 'update', function (Documento $d) use ($categoria) {
            $ora = $d->categorie()->pluck('categorie_documento.id')->map(fn ($id) => (int) $id)->all();
            if ($ora === [$categoria->id]) {
                return ApplicaInBlocco::GIA;
            }

            RegistroModifiche::legame($d, 'categorie', 'Categorie', fn () => $d->categorie()->sync([$categoria->id]), 'name');

            return ApplicaInBlocco::FATTO;
        }, self::archivio(...));

        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.spostati', $esito['fatti'], ['count' => $esito['fatti'], 'nome' => $categoria->name]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.gia_solo_li', $esito['gia'], ['count' => $esito['gia']]);
        }

        return $this->rispostaInBlocco($esito, $frasi, 'documenti.in_blocco');
    }

    public function zip(InBloccoRequest $request, ArchivioDocumenti $archivio): BinaryFileResponse|RedirectResponse
    {
        $user = $request->user();
        $documenti = Documento::query()->whereIn('id', $request->ids())->tap(self::archivio(...))->orderBy('id')->get()
            ->filter(fn (Documento $d) => Gate::forUser($user)->allows('view', $d));

        return $this->zipDeiDocumenti($documenti, $archivio);
    }

    public function elimina(InBloccoRequest $request, VersioniDeiDocumenti $versioni): RedirectResponse
    {
        $esito = ApplicaInBlocco::aOgnuno($request->user(), Documento::class, $request->ids(), 'delete', function (Documento $d) use ($versioni) {
            DB::transaction(fn () => $versioni->elimina($d));

            return ApplicaInBlocco::FATTO;
        }, self::archivio(...));

        return $this->rispostaInBlocco($esito, [trans_choice('documenti.in_blocco.eliminati', $esito['fatti'], ['count' => $esito['fatti']])], 'documenti.in_blocco');
    }

    /** I documenti dell'archivio: senza un proprietario (persona, fornitore, unità, fattura), come l'elenco. */
    private static function archivio(Builder $q): void
    {
        $q->whereNull('documentable_type');
    }
}
