<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Models\Documento;
use App\Services\Documenti\ArchivioDocumenti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * «Scarica ZIP» delle azioni in blocco dei documenti: l'archivio (decisione 946), la scheda della persona e quella del
 * fornitore (decisione 1006). Chi chiama sceglie i documenti, con il suo perimetro e il suo permesso; qui si mettono nello
 * ZIP quelli che hanno il file, ognuno con il nome dello scaricamento.
 *
 * La memoria tiene un documento alla volta, non la somma: ogni file passa dal disco a un file temporaneo a pezzi
 * (`readStream`), e lo ZIP lo legge da lì quando si chiude (`ZipArchive::addFile`). È la regola di `ArchivioAPezzi` e dello
 * ZIP degli allegati (`AllegatoService`): fino a 100 documenti da 20 MB non stanno insieme in un PHP da 128 MB. I file
 * temporanei si tolgono dopo la chiusura, anche quando qualcosa va storto; lo ZIP, dopo un errore, si toglie con loro.
 *
 * Richiede `HandleFlashMessages`.
 */
trait ZipDeiDocumenti
{
    /**
     * @param  Collection<int, Documento>  $documenti
     */
    protected function zipDeiDocumenti(Collection $documenti, ArchivioDocumenti $archivio): BinaryFileResponse|RedirectResponse
    {
        $documenti = $documenti->filter(fn (Documento $d) => $archivio->esiste($d->path));

        if ($documenti->isEmpty()) {
            return back()->with($this->flashError(__('documenti.in_blocco.zip_vuoto')));
        }

        $tmp = tempnam(sys_get_temp_dir(), 'documenti_zip_');
        $zip = new ZipArchive;
        if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return back()->with($this->flashError(__('documenti.error_downloading_document')));
        }

        $usati = [];
        $pezzi = [];
        try {
            foreach ($documenti as $d) {
                $pezzo = $this->copiaNelTemporaneo($archivio, (string) $d->path);
                if ($pezzo === null) {
                    continue;
                }
                $pezzi[] = $pezzo;
                $zip->addFile($pezzo, $this->nomeUnicoNelloZip((string) $d->nomeDiScaricamento(), $usati));
            }
            $chiuso = $zip->close();
        } catch (\Throwable $e) {
            // Lo ZIP a metà non si scrive: senza le modifiche, la chiusura non legge i file temporanei che qui sotto si tolgono.
            $zip->unchangeAll();
            @$zip->close();
            @unlink($tmp);

            throw $e;
        } finally {
            foreach ($pezzi as $pezzo) {
                @unlink($pezzo);
            }
        }

        if ($chiuso !== true) {
            @unlink($tmp);

            return back()->with($this->flashError(__('documenti.error_downloading_document')));
        }

        return response()->download($tmp, __('documenti.in_blocco.zip_nome'), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * Il file del documento copiato a pezzi dal disco in un file temporaneo locale, o `null` se il disco non lo dà. Su S3 il file
     * scorre come sul disco locale: in memoria ne sta un pezzo alla volta.
     */
    private function copiaNelTemporaneo(ArchivioDocumenti $archivio, string $path): ?string
    {
        $sorgente = $archivio->disco()->readStream($path);
        if (! is_resource($sorgente)) {
            return null;
        }

        $pezzo = tempnam(sys_get_temp_dir(), 'documenti_pezzo_');
        $destinazione = $pezzo === false ? false : fopen($pezzo, 'wb');
        if ($destinazione === false) {
            fclose($sorgente);
            if ($pezzo !== false) {
                @unlink($pezzo);
            }

            return null;
        }

        $copiati = stream_copy_to_stream($sorgente, $destinazione);
        fclose($destinazione);
        fclose($sorgente);

        if ($copiati === false) {
            @unlink($pezzo);

            return null;
        }

        return $pezzo;
    }

    /**
     * Due documenti con lo stesso nome nello ZIP: il secondo diventa «nome (2).pdf».
     *
     * @param  array<string, true>  $usati
     */
    private function nomeUnicoNelloZip(string $nome, array &$usati): string
    {
        $nome = trim(str_replace(['/', '\\'], '-', $nome)) ?: 'documento';
        $base = pathinfo($nome, PATHINFO_FILENAME);
        $estensione = pathinfo($nome, PATHINFO_EXTENSION);
        $prova = $nome;
        for ($n = 2; isset($usati[mb_strtolower($prova)]); $n++) {
            $prova = $estensione !== '' ? "{$base} ({$n}).{$estensione}" : "{$base} ({$n})";
        }
        $usati[mb_strtolower($prova)] = true;

        return $prova;
    }
}
