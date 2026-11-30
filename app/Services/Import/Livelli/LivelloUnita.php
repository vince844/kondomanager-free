<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Livelli;

use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\ImportBatchItem;
use App\Models\Palazzina;
use App\Models\TipologiaImmobile;
use App\Services\Import\Canonical\CanonicalImmobile;
use App\Services\Import\EsitoCommit;
use App\Services\Import\ImportContext;
use App\Services\Import\LivelloImport;
use App\Services\Import\PrerequisitoMancante;
use App\Services\Import\Rilievo;

/**
 * Livello 5 — le unità immobiliari.
 *
 * ## Due vocabolari che non coincidono
 *
 * Danea scrive `Appartamento`; il nostro elenco di tipologie ha `Abitazione`, `Box`, `Garage`,
 * `Cantina` e altre ventisei voci, ma **non** «Appartamento». Le corrispondenze ovvie si fanno,
 * le altre no: una tipologia inventata è peggio di una tipologia mancante, perché sparisce
 * dalla vista e resta sbagliata.
 *
 * ## Le palazzine si importano, non si buttano
 *
 * `palazzine` chiede solo `condominio_id` e `name`: costa quasi niente crearle, e conserva
 * un'informazione che altrimenti finirebbe in una nota di testo.
 */
final class LivelloUnita implements LivelloImport
{
    public const CHIAVE = 'unita';

    /** Fra i dati canonici: le chiavi di unità di ogni file caricato, `list<list<string>>`. */
    public const PER_FILE = 'unita_per_file';

    /**
     * Le equivalenze fra il vocabolario di Danea e il nostro. Solo quelle di cui si è certi:
     * il resto resta senza tipologia, con un avviso.
     */
    private const TIPOLOGIE = [
        'appartamento' => 'Abitazione',
        'abitazione' => 'Abitazione',
        'box' => 'Box',
        'garage' => 'Garage',
        'cantina' => 'Cantina',
        'negozio' => 'Negozio',
        'ufficio' => 'Ufficio',
        'magazzino' => 'Magazzino',
        'posto auto' => 'Posto auto',
        'soffitta' => 'Soffitta',
        'sottotetto' => 'Sottotetto',
        'taverna' => 'Taverna',
    ];

    public function chiave(): string
    {
        return self::CHIAVE;
    }

    public function etichetta(): string
    {
        return 'Unità immobiliari';
    }

    public function dipendeDa(): array
    {
        return [LivelloCondominio::CHIAVE];
    }

    public function verificaPrerequisiti(ImportContext $ctx): array
    {
        $mancanti = [];

        $condominio = $ctx->risolto(LivelloCondominio::CHIAVE);

        if (! $condominio instanceof Condominio || ! Condominio::whereKey($condominio->getKey())->exists()) {
            $mancanti[] = new PrerequisitoMancante(
                'unita.condominio_mancante',
                'Le unità non possono entrare: il condominio a cui appartengono non è in archivio.',
                'Importa prima il livello «Condominio».',
            );
        }

        $unita = $ctx->canonico(self::CHIAVE);

        if (! is_array($unita) || $unita === []) {
            $mancanti[] = new PrerequisitoMancante(
                'unita.dati_assenti',
                'Nessuno dei file caricati contiene le unità immobiliari.',
                'Serve l\'export «Elenco unità» di Danea, oppure il modello «Unità immobiliari».',
                // Un file che non c'è non è un'incoerenza: è una scelta di chi importa.
                bloccante: false,
            );
        }

        return $mancanti;
    }

    public function commit(ImportContext $ctx): EsitoCommit
    {
        /** @var array<string, CanonicalImmobile> $unita */
        $unita = $ctx->canonico(self::CHIAVE);
        /** @var Condominio $condominio */
        $condominio = $ctx->risolto(LivelloCondominio::CHIAVE);

        $creati = 0;
        $saltati = 0;
        $avvisi = [];
        $risolti = [];
        $tipiNonMappati = [];

        // Due chiavi elencate dallo **stesso** file sono due unità, anche con lo stesso interno nella stessa palazzina: Danea ripete il
        // progressivo per «gruppo», il modello l'interno per scala. Chiavi di file **diversi** possono essere la stessa unità scritta in due
        // modi, e lì il riconoscimento per palazzina e interno resta. Senza l'elenco per file, ogni chiave è un'unità.
        $perFile = $ctx->canonico(self::PER_FILE) ?? [array_keys($unita)];

        // Primo giro, solo lettura: a quale unità va ogni chiave. Se una resta ambigua il livello si ferma prima di scrivere.
        [$scelte, $ambigue] = $this->riconosci($condominio, $unita, $perFile);

        if ($ambigue !== []) {
            return EsitoCommit::bloccato(...array_map(fn (array $a) => self::rilievoDellAmbigua($a), $ambigue));
        }

        foreach ($unita as $chiave => $dati) {
            $palazzina = $this->palazzina($condominio, $dati->palazzina);
            $scelta = $scelte[$chiave];

            // Un'unità già in archivio, oppure una creata poco fa da un altro file dello stesso lotto.
            $esistente = is_int($scelta) ? Immobile::find($scelta) : ($scelta !== $chiave ? ($risolti[$scelta] ?? null) : null);

            if ($esistente !== null) {
                $risolti[$chiave] = $esistente;
                $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_SALTATO, $esistente);
                $saltati++;

                continue;
            }

            $tipologia = $this->tipologia($dati->tipo);

            if ($dati->tipo !== null && $tipologia === null) {
                $tipiNonMappati[mb_strtolower($dati->tipo)] = $dati->tipo;
            }

            $immobile = Immobile::create([
                'condominio_id' => $condominio->id,
                'palazzina_id' => $palazzina?->id,
                'tipologia_id' => $tipologia?->id,
                'nome' => $dati->denominazione(),
                // `nome` e `descrizione` sono **NOT NULL** nella migrazione, e la schermata di
                // creazione li valida entrambi come `required`. Il database di sviluppo di
                // questa macchina li ha nullable — è stato alterato fuori dalle migrazioni — e
                // per questo un import che li ometteva passava qui e sarebbe fallito su ogni
                // installazione nuova. L'ha trovato lo schema dei test, che è costruito dalle
                // migrazioni e quindi dice la verità.
                'descrizione' => $dati->descrizione(),
                // La schermata di creazione fa `strtoupper` sull'interno. Se l'import non lo
                // facesse, la stessa unità creata a mano e importata risulterebbe diversa, e
                // il riconoscimento dei duplicati fallirebbe proprio fra le due strade che
                // devono incontrarsi.
                'interno' => mb_strtoupper($dati->interno ?? ''),
                'piano' => $dati->piano,
                'subalterno_catasto' => $dati->datiCatastali,
                'note' => $dati->note,
                'attivo' => true,
            ]);

            $risolti[$chiave] = $immobile;
            $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_CREATO, $immobile);
            $creati++;
        }

        // Un avviso per tipologia sconosciuta, non uno per unità: sedici righe identiche
        // sarebbero rumore, e il rumore fa saltare anche gli avvisi che contano.
        foreach ($tipiNonMappati as $tipo) {
            $avvisi[] = Rilievo::avviso(
                'unita.tipologia_non_mappata',
                sprintf('La tipologia «%s» non esiste nell\'elenco di Kondomanager.', $tipo),
                'Le unità entrano senza tipologia: puoi assegnarla dopo, oppure aggiungere la voce '
                .'all\'elenco delle tipologie. Inventarne una equivalente sarebbe peggio, perché '
                .'sparirebbe dalla vista restando sbagliata.',
            );
        }

        // Solo i gruppi con un'unità creata da questo lotto: a una seconda importazione l'avviso è già stato dato.
        $ripetuti = collect($risolti)->unique(fn ($i) => $i->getKey())
            ->groupBy(fn ($i) => $i->palazzina_id.'|'.$i->interno)
            ->filter(fn ($gruppo) => $gruppo->count() > 1 && $gruppo->contains(fn ($i) => $i->wasRecentlyCreated));

        if ($ripetuti->isNotEmpty()) {
            $avvisi[] = Rilievo::avviso(
                'unita.interno_ripetuto',
                sprintf(
                    'Nella stessa palazzina ci sono unità con lo stesso interno: %s.',
                    $ripetuti->map(fn ($g) => $g->map(fn ($i) => '«'.$i->descrizione.'»')->implode(' e '))->implode('; '),
                ),
                'Le ho tenute distinte, perché nel file sono righe diverse. Per riconoscerle negli elenchi e nelle stampe, cambia il nome '
                .'dalla scheda di ognuna; l\'interno e la descrizione lasciali come sono, perché alla prossima importazione le riconosco da quelli.',
            );
        }

        $ctx->risolviMolti(self::CHIAVE, $risolti);

        return new EsitoCommit(creati: $creati, saltati: $saltati, avvisi: $avvisi);
    }

    /**
     * Le righe del file che non si sa a quale unità vadano, dette senza scrivere niente: la stessa regola di `commit()` (`riconosci()`),
     * chiamata dalla verifica sul condominio che c'è già in archivio (`null` se è nuovo: allora contano solo le unità dei file).
     *
     * @param  array<string, CanonicalImmobile>  $unita
     * @param  list<list<string>>|null  $perFile
     * @return list<Rilievo>
     */
    public function rilieviDelleAmbigue(?Condominio $condominio, array $unita, ?array $perFile = null): array
    {
        [, $ambigue] = $this->riconosci($condominio, $unita, $perFile ?? [array_keys($unita)]);

        return array_map(fn (array $a) => self::rilievoDellAmbigua($a), $ambigue);
    }

    /** @param  array{chiave: string, descrizioni: list<string>, cercata: string}  $ambigua */
    private static function rilievoDellAmbigua(array $ambigua): Rilievo
    {
        return Rilievo::errore(
            'unita.ambigua',
            sprintf(
                'Non so a quale unità va la riga «%s» del file: %s hanno la stessa palazzina e lo stesso interno.',
                $ambigua['chiave'],
                implode(' e ', array_map(fn (string $d) => '«'.$d.'»', $ambigua['descrizioni'])),
            ),
            // Non «cambia l'interno»: con l'interno cambiato la riga del file non trova più la sua unità e ne crea una nuova.
            sprintf('Le riconosco dalla descrizione, e nel file questa riga è «%s». Se hai cambiato la descrizione di una delle due dalla '
                .'scheda, rimettila così; se è il file a scrivere il gruppo in un altro modo, correggilo come nell\'Elenco unità già importato. '
                .'Poi ricarica il file.', $ambigua['cercata']),
        );
    }

    /**
     * Le unità (id in archivio o chiave di una nuova) già assegnate a una chiave che sta in un file insieme a questa.
     *
     * @param  list<list<string>>  $perFile
     * @param  array<string, int|string>  $scelte
     * @return list<int|string>
     */
    private function preseDalloStessoFile(string $chiave, array $perFile, array $scelte): array
    {
        $compagne = [];

        foreach ($perFile as $chiavi) {
            if (in_array($chiave, $chiavi, true)) {
                $compagne += array_flip(array_map('strval', $chiavi));
            }
        }

        return array_values(array_intersect_key($scelte, $compagne));
    }

    /**
     * Per ogni chiave del file, l'unità che le corrisponde: l'id di una già in archivio, la chiave di un'altra riga del lotto che la crea
     * (il file dei millesimi accanto all'Elenco unità), o la chiave stessa quando è nuova. Le candidate hanno lo stesso interno e, se il file
     * la dice, la stessa palazzina; quelle già prese da un'altra riga dello stesso file non contano. Con una candidata sola si prende quella;
     * con più d'una decide la descrizione senza il piano (il file dei millesimi il piano non lo porta); se non decide, la chiave è ambigua.
     *
     * @param  array<string, CanonicalImmobile>  $unita
     * @param  list<list<string>>  $perFile
     * @return array{0: array<string, int|string>, 1: list<array{chiave: string, descrizioni: list<string>}>}
     */
    private function riconosci(?Condominio $condominio, array $unita, array $perFile): array
    {
        $scelte = [];
        $ambigue = [];
        /** @var list<array{id: int|string, palazzina: string, interno: string, descrizione: string}> $nuove */
        $nuove = [];

        foreach ($unita as $chiave => $dati) {
            $chiave = (string) $chiave;
            $interno = mb_strtoupper($dati->interno ?? '');
            $nomePalazzina = trim($dati->palazzina);
            $palazzina = $nomePalazzina === '' || $condominio === null ? null
                : Palazzina::where('condominio_id', $condominio->id)->where('name', $dati->palazzina)->first();

            $candidate = [];

            if ($condominio !== null && ($nomePalazzina === '' || $palazzina !== null)) {
                foreach (Immobile::where('condominio_id', $condominio->id)
                    ->where('interno', $interno)
                    ->when($palazzina !== null, fn ($q) => $q->where('palazzina_id', $palazzina->id))
                    ->orderBy('id')
                    ->get(['id', 'descrizione']) as $i) {
                    $candidate[] = ['id' => (int) $i->id, 'descrizione' => (string) $i->descrizione];
                }
            }

            foreach ($nuove as $n) {
                if ($n['interno'] === $interno && ($nomePalazzina === '' || mb_strtolower($n['palazzina']) === mb_strtolower($nomePalazzina))) {
                    $candidate[] = ['id' => $n['id'], 'descrizione' => $n['descrizione']];
                }
            }

            $prese = $this->preseDalloStessoFile($chiave, $perFile, $scelte);
            $candidate = array_values(array_filter($candidate, fn (array $c) => ! in_array($c['id'], $prese, true)));

            if (count($candidate) > 1) {
                $cercata = self::senzaIlPiano($dati->descrizione());
                $uguali = array_values(array_filter($candidate, fn (array $c) => self::senzaIlPiano($c['descrizione']) === $cercata));

                if (count($uguali) !== 1) {
                    $ambigue[] = ['chiave' => $chiave, 'descrizioni' => array_map(fn (array $c) => $c['descrizione'], $candidate), 'cercata' => $dati->descrizione()];

                    continue;
                }

                $candidate = $uguali;
            }

            if ($candidate !== []) {
                $scelte[$chiave] = $candidate[0]['id'];

                continue;
            }

            $scelte[$chiave] = $chiave;
            $nuove[] = ['id' => $chiave, 'palazzina' => $nomePalazzina, 'interno' => $interno, 'descrizione' => $dati->descrizione()];
        }

        return [$scelte, $ambigue];
    }

    /** «Palazzina 1 · gruppo B · piano 2 · n. 1» → «Palazzina 1 · gruppo B · n. 1»: il piano c'è in un file e non nell'altro. */
    private static function senzaIlPiano(string $descrizione): string
    {
        return trim((string) preg_replace('/ · piano [^·]*?(?= · |$)/u', '', $descrizione));
    }

    private function palazzina(Condominio $condominio, string $nome): ?Palazzina
    {
        if (trim($nome) === '') {
            return null;
        }

        return Palazzina::firstOrCreate(
            ['condominio_id' => $condominio->id, 'name' => $nome],
        );
    }

    private function tipologia(?string $tipo): ?TipologiaImmobile
    {
        if ($tipo === null || trim($tipo) === '') {
            return null;
        }

        $nome = self::TIPOLOGIE[mb_strtolower(trim($tipo))] ?? null;

        if ($nome === null) {
            return null;
        }

        return TipologiaImmobile::whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)])->first();
    }
}
