<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Assemblee\Sala;

use App\Enums\Assemblee\ArrivoDellaDelega;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Models\Documento;
use App\Models\User;
use App\Services\Assemblee\Convocazione\ConvocatiDellAssemblea;
use App\Services\Assemblee\Convocazione\ElencoDeiConvocati;
use App\Services\Assemblee\Convocazione\EmissioneDelleConvocazioni;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\PDF\GruppoCarta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mpdf\Output\Destination;

/**
 * La delega in PDF, da sola su una pagina (1.13.0-beta.5, tappa 15, decisione 1541). I testi vengono dall'istantanea dell'avviso della persona
 * ({@see EmissioneDelleConvocazioni::avviso()}): le stesse parole della delega staccabile, le stesse sedute e lo stesso ordine del giorno.
 *
 * - **Da firmare** («Scarica da firmare» del portale): chi delega è già scritto; il delegato, i punti, la data e la firma si scrivono a mano.
 * - **Firmata con l'accesso**: la delega data dal portale con l'accesso. Al posto della firma, chi l'ha mandata, il giorno e l'ora; l'account con cui è
 *   entrata resta nel registro della delega, per lo studio (decisione 1554 (1)). Il PDF nasce con la delega, nello stesso gesto, e si conserva fra i
 *   documenti dell'assemblea (fuori dall'archivio e dal portale); è quello che va allegato all'email e che chi delega, il delegato e lo studio scaricano.
 *   Una delega data con l'accesso prima che il PDF ci fosse lo ha fatto al momento.
 *
 * Il valore della firma con l'accesso: è una firma elettronica semplice; se valga come delega scritta lo decide il giudice (art. 20 c. 1-bis del CAD). Il
 * PDF non lo promette: dice solo che cosa è successo. Lo studio che vuole la firma autografa accende «Solo firmate a mano».
 */
final class DelegaInPdf
{
    public function __construct(private readonly ElencoDeiConvocati $elenco) {}

    /** La voce di una persona fra i convocati dell'assemblea (con la lettera spedita, o fra quelli di oggi); `null` se non c'è. @return ?array<string, mixed> */
    public function voceDi(Assemblea $assemblea, int $anagraficaId): ?array
    {
        foreach ($this->elenco->per($assemblea) as $voce) {
            if ((int) ($voce['anagrafica_id'] ?? 0) === $anagraficaId && self::convocato($voce)) {
                return $voce;
            }
        }

        return null;
    }

    /**
     * I convocati di oggi o con la lettera spedita, senza chi ha solo una lettera stampata e non è più fra i convocati: quelli a cui si dà la delega e che la
     * danno. @return list<array<string, mixed>>
     */
    public function convocati(Assemblea $assemblea): array
    {
        return array_values(array_filter($this->elenco->per($assemblea), fn (array $v) => isset($v['anagrafica_id']) && self::convocato($v)));
    }

    /** @param array<string, mixed> $voce */
    private static function convocato(array $voce): bool
    {
        return ! ($voce['non_piu_convocato'] ?? false) && (($voce['oggi'] ?? false) || ($voce['fissato'] ?? null) !== null);
    }

    /** «Scarica da firmare»: il PDF della delega intestata a chi delega. `null` se la persona non è fra i convocati. */
    public function daFirmare(Assemblea $assemblea, int $anagraficaId): ?string
    {
        $voce = $this->voceDi($assemblea, $anagraficaId);
        if ($voce === null) {
            return null;
        }
        $avviso = EmissioneDelleConvocazioni::avviso($assemblea, $voce);

        return $this->rendi($assemblea, $this->testi($avviso, (string) ($voce['nome'] ?? '')) + [
            'come_si_usa' => [
                '1. Scrivi il nome di chi ti rappresenta e, se la delega non vale per tutti i punti, quali; poi la data e la firma.',
                '2. Caricane la foto o il PDF dal portale, in «La tua delega» con «Dai la delega» e «A mano»; oppure consegnala a chi ti rappresenta, che la porta in sala.',
            ],
            'quali_punti' => 'Solo per i punti n. ______________ (se non scrivi niente, vale per tutti i punti).',
            'firmata' => null,
        ]);
    }

    /**
     * Il PDF della delega firmata con l'accesso: chi l'ha mandata, il giorno e l'ora, e il numero della delega. L'email dell'account con cui è entrata nel
     * portale no (decisione 1554 (1), che cambia la riga della 1541 (1)): il PDF è uno solo, va al delegato e, con un indirizzo scritto a mano, a una persona
     * che non è del condominio, e a nessuno di loro serve l'indirizzo con cui Rita entra nel portale. L'account resta in `dati.accesso`, nel registro della
     * delega, che vede solo lo studio. Vale anche per il PDF fatto all'apertura di una delega nata prima del PDF ({@see fileDi()}).
     */
    public function conLAccesso(DelegaDellAssemblea $delega): string
    {
        $assemblea = $delega->assemblea()->firstOrFail();
        $voce = $this->voceDi($assemblea, (int) $delega->delegante_anagrafica_id);
        $avviso = $voce !== null ? EmissioneDelleConvocazioni::avviso($assemblea, $voce) : null;
        $testi = $avviso !== null ? $this->testi($avviso, (string) $delega->delegante_nome)
            : $this->testiSenzaAvviso($assemblea, (string) $delega->delegante_nome);

        $numeri = $assemblea->punti()->whereIn('id', (array) ($delega->punti ?? []))->orderBy('numero')->pluck('numero')->map(fn ($n) => (string) $n)->all();
        $testi['poteri'] = self::base($testi['poteri']) . ($numeri === [] ? ', con ogni potere di intervento e di voto.'
            : ', per ' . (count($numeri) === 1 ? 'il punto ' : 'i punti ') . ConvocatiDellAssemblea::elenco($numeri) . '.');
        $testi['delegato'] = (string) $delega->delegato_nome;

        $quando = CarbonImmutable::instance($delega->created_at)->setTimezone((string) config('app.user_timezone', 'Europe/Rome'));

        return $this->rendi($assemblea, $testi + [
            'come_si_usa' => [],
            'quali_punti' => null,
            'firmata' => [
                'Firmata con l\'accesso al portale dei condòmini da ' . $delega->delegante_nome . ', il ' . $quando->format('d/m/Y') . ' alle '
                    . $quando->format('H:i') . '.',
                'È la delega n. ' . $delega->id . ' dell\'assemblea, registrata dallo studio con il giorno e l\'ora in cui è arrivata.',
            ],
        ]);
    }

    /**
     * Il PDF di una delega data con l'accesso fra i documenti dell'assemblea, nello stesso gesto che la scrive: se il gesto non va a buon fine il file si
     * toglie. Ritorna l'id del documento.
     */
    public function conserva(Assemblea $assemblea, DelegaDellAssemblea $delega, User $utente): int
    {
        $pdf = $this->conLAccesso($delega);
        $archivio = app(ArchivioDocumenti::class);
        $percorso = $archivio->salvaContenuto($pdf, 'pdf');
        DB::afterRollBack(fn () => $archivio->elimina($percorso));
        $documento = $assemblea->documenti()->create([
            'name' => 'Delega di ' . $delega->delegante_nome . ' a ' . $delega->delegato_nome, 'description' => 'La delega data dal portale con l\'accesso',
            'path' => $percorso, 'mime_type' => 'application/pdf', 'file_size' => strlen($pdf), 'created_by' => $utente->id,
            'is_published' => false, 'is_approved' => true,
        ]);

        return (int) $documento->id;
    }

    /**
     * Il file di una delega, da scaricare o da allegare: quello conservato (la scansione, o il PDF dell'accesso); per una delega data con l'accesso senza il
     * suo PDF, il PDF fatto adesso. `null` se non c'è. @return ?array{contenuto: string, nome: string, mime: string}
     */
    public function fileDi(DelegaDellAssemblea $delega): ?array
    {
        $nome = self::nomeDelFile($delega);
        if ($delega->documento_id !== null) {
            $documento = Documento::query()->find($delega->documento_id);
            $contenuto = $documento === null ? null : app(ArchivioDocumenti::class)->leggi($documento->path);
            if ($contenuto === null) {
                return null;
            }
            $estensione = mb_strtolower(pathinfo((string) $documento->path, PATHINFO_EXTENSION)) ?: 'pdf';

            return ['contenuto' => $contenuto, 'nome' => Str::beforeLast($nome, '.') . '.' . $estensione, 'mime' => (string) ($documento->mime_type ?: 'application/pdf')];
        }
        if (self::conAccesso($delega)) {
            return ['contenuto' => $this->conLAccesso($delega), 'nome' => $nome, 'mime' => 'application/pdf'];
        }

        return null;
    }

    /** Data dal portale con l'accesso. */
    public static function conAccesso(DelegaDellAssemblea $delega): bool
    {
        return $delega->arrivata_come === ArrivoDellaDelega::PORTALE && ($delega->dati['firma'] ?? null) === 'accesso';
    }

    /** «delega-2027-01-13-cecilia-angeli.pdf». */
    public static function nomeDelFile(DelegaDellAssemblea $delega): string
    {
        $giorno = $delega->assemblea?->data?->format('Y-m-d') ?? 'assemblea';

        return 'delega-' . $giorno . '-' . (Str::slug((string) $delega->delegante_nome) ?: 'persona') . '.pdf';
    }

    /** «delega-da-firmare-2027-01-13.pdf». */
    public static function nomeDaFirmare(Assemblea $assemblea): string
    {
        return 'delega-da-firmare-' . ($assemblea->data?->format('Y-m-d') ?? 'assemblea') . '.pdf';
    }

    /**
     * I testi comuni alle due forme, dall'avviso della persona.
     *
     * @param  array<string, mixed>  $avviso
     * @return array<string, mixed>
     */
    private function testi(array $avviso, string $delegante): array
    {
        $delega = (array) $avviso['delega'];

        return [
            'titolo_del_file' => 'Delega — ' . $delegante,
            'titolo' => 'Delega per l\'' . mb_strtolower(Str::after((string) $avviso['titolo'], 'Convocazione dell\'')),
            'sottotitolo' => (string) $avviso['sottotitolo'],
            'delegante' => $delegante,
            'unita' => (string) ($avviso['persona']['unita'] ?? ''),
            'sedute' => array_values(array_filter((array) $avviso['sedute'], fn ($s) => ($s['nome'] ?? '') !== 'Prosecuzione')),
            'titolo_ordine' => (string) $avviso['titolo_ordine'],
            'punti' => array_map(fn ($p) => ['numero' => (int) $p['numero'], 'testo' => (string) $p['testo']], (array) $avviso['punti']),
            'testo' => (string) $delega['testo'],
            'delegato' => (string) $delega['delegato'],
            'poteri' => (string) $delega['poteri'],
            'avvertenza' => (string) $delega['avvertenza'],
        ];
    }

    /**
     * Chi ha dato la delega e non è più fra i convocati (le sue unità sono passate ad altri dopo): i testi con l'assemblea e il suo nome soltanto.
     *
     * @return array<string, mixed>
     */
    private function testiSenzaAvviso(Assemblea $assemblea, string $delegante): array
    {
        $assemblea->loadMissing(['condominio', 'punti']);
        $tipo = mb_strtolower($assemblea->tipo?->parola() ?? 'ordinaria');
        $nome = (string) $assemblea->condominio?->nome;

        return [
            'titolo_del_file' => 'Delega — ' . $delegante,
            'titolo' => 'Delega per l\'assemblea ' . $tipo,
            'sottotitolo' => $nome,
            'delegante' => $delegante,
            'unita' => '',
            'sedute' => [],
            'titolo_ordine' => 'Ordine del giorno',
            'punti' => $assemblea->punti->sortBy('numero')->map(fn ($p) => ['numero' => (int) $p->numero, 'testo' => (string) $p->testo])->values()->all(),
            'testo' => 'Chi firma, ' . $delegante . ', delega',
            'delegato' => '',
            'poteri' => 'a rappresentare chi firma nell\'assemblea ' . $tipo . ' del ' . $nome
                . ($assemblea->data !== null ? ' del ' . $assemblea->data->format('d/m/Y') : '') . ', con ogni potere di intervento e di voto.',
            'avvertenza' => 'Non si può delegare l\'amministratore (art. 67 c. 5 disp. att. c.c.). Se i condòmini sono più di venti, il delegato non può rappresentare più di un quinto dei condòmini e del valore.',
        ];
    }

    /** I poteri senza la coda dei punti: «…, con ogni potere di intervento e di voto.» o «…, per i punti 1 e 3.». */
    private static function base(string $poteri): string
    {
        $coda = ', con ogni potere di intervento e di voto.';
        if (str_ends_with($poteri, $coda)) {
            return mb_substr($poteri, 0, mb_strlen($poteri) - mb_strlen($coda));
        }
        foreach ([', per il punto ', ', per i punti '] as $inizio) {
            $dove = mb_strrpos($poteri, $inizio);
            if ($dove !== false) {
                return mb_substr($poteri, 0, $dove);
            }
        }

        return rtrim($poteri, '.');
    }

    /** @param array<string, mixed> $d */
    private function rendi(Assemblea $assemblea, array $d): string
    {
        $assemblea->loadMissing('condominio');

        return app(\App\Services\PDF\PdfService::class)->generate('pdf.gestionale.assemblea_delega', [
            'gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA,
            'condominio' => $assemblea->condominio,
            'd' => $d,
        ])->Output('', Destination::STRING_RETURN);
    }
}
