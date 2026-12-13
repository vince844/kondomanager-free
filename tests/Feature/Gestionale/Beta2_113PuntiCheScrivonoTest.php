<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 1 — la prova che legge il codice (progetto dell'apertura, sezione 2, parte 4; scettico del progetto, M5 e basso 11).
 *
 * Ogni istruzione di `app/` che scrive `scritture_contabili`, `righe_scritture` o `saldi` sta nell'elenco `tests/Support/Gestionale/punti_che_scrivono.php`,
 * per file e metodo, con quante passano dagli eventi dei modelli (le vede la guardia sui modelli) e quante no (le operazioni in blocco: vogliono la
 * chiamata esplicita alla guardia, tappa 2). Un punto nuovo, o uno sparito, fa rosso: l'elenco non invecchia in silenzio. I tre modelli hanno la guardia.
 *
 * Che cosa non copre: ciò che il lettore non vede (lo dice `LettoreDeiPuntiCheScrivono`: le catene di chiamate, le variabili riempite altrove); la chiamata
 * esplicita nelle operazioni in blocco, fatta nella tappa 2 (A4): ogni voce senza gli eventi chiama la guardia, o dice perché non serve.
 */

use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Saldo;
use App\Traits\SottoLaGuardiaDegliEsercizi;
use Tests\Support\Gestionale\LettoreDeiPuntiCheScrivono;

/** I punti di app/, per file e metodo: [con gli eventi, senza gli eventi, le righe]. @return array<string, array{0: int, 1: int, 2: list<string>}> */
function pcsTrovati(?string $sorgenteFinto = null): array
{
    $lettore = LettoreDeiPuntiCheScrivono::daiModelli();
    $file = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() === 'php') {
            $file[str_replace(base_path() . '/', '', $f->getPathname())] = (string) file_get_contents($f->getPathname());
        }
    }
    if ($sorgenteFinto !== null) {
        $file['app/Services/Gestionale/PuntoFinto.php'] = $sorgenteFinto;
    }

    $trovati = [];
    foreach ($file as $percorso => $sorgente) {
        foreach ($lettore->punti($sorgente, $percorso) as $p) {
            $chiave = $percorso . '::' . ($p['metodo'] ?? '(fuori da un metodo)');
            $trovati[$chiave] ??= [0, 0, []];
            $trovati[$chiave][$p['via'] === LettoreDeiPuntiCheScrivono::CON_EVENTI ? 0 : 1]++;
            $trovati[$chiave][2][] = $percorso . ':' . $p['riga'] . ($p['via'] === LettoreDeiPuntiCheScrivono::SENZA_EVENTI ? ' (senza gli eventi)' : '');
        }
    }
    ksort($trovati);

    return $trovati;
}

/** Le differenze fra ciò che il lettore trova e l'elenco: una riga per file e metodo che non torna. @return list<string> */
function pcsDifferenze(array $trovati, array $elenco): array
{
    $differenze = [];
    foreach ($trovati as $chiave => [$con, $senza, $righe]) {
        [$conElenco, $senzaElenco] = $elenco[$chiave] ?? [0, 0];
        if ([$con, $senza] !== [$conElenco, $senzaElenco]) {
            $differenze[] = "{$chiave}: trovate {$con} con gli eventi e {$senza} senza, nell'elenco {$conElenco} e {$senzaElenco} (" . implode('; ', $righe) . ')';
        }
    }
    foreach (array_diff_key($elenco, $trovati) as $chiave => $voce) {
        $differenze[] = "{$chiave}: nell'elenco, ma il lettore non trova più niente";
    }

    return $differenze;
}

function pcsElenco(): array
{
    return require base_path('tests/Support/Gestionale/punti_che_scrivono.php');
}

it('i tre modelli delle registrazioni hanno la guardia degli esercizi', function () {
    foreach ([ScritturaContabile::class, RigaScrittura::class, Saldo::class] as $modello) {
        expect(class_uses_recursive($modello))->toHaveKey(SottoLaGuardiaDegliEsercizi::class);
    }
});

it('ogni punto che scrive scritture, righe o saldi è nell\'elenco, con quanti passano dagli eventi e quanti no', function () {
    expect(pcsDifferenze(pcsTrovati(), pcsElenco()))->toBe([]);
});

it('ogni voce dell\'elenco che scrive senza gli eventi dice che cosa fa', function () {
    $senzaRagione = array_keys(array_filter(pcsElenco(), fn (array $voce) => $voce[1] > 0 && mb_strlen(trim((string) ($voce[2] ?? ''))) < 15));

    expect($senzaRagione)->toBe([]);
});

it('la prova morde: un punto nuovo finto la fa fallire', function () {
    $finto = "<?php\nclass PuntoFinto {\n    public function scrivi(Saldo \$saldo) {\n        \$saldo->update(['saldo_iniziale' => 1]);\n"
        . "        Saldo::where('esercizio_id', 1)->delete();\n    }\n}\n";

    expect(pcsDifferenze(pcsTrovati($finto), pcsElenco()))
        ->toBe(["app/Services/Gestionale/PuntoFinto.php::scrivi: trovate 1 con gli eventi e 1 senza, nell'elenco 0 e 0 (app/Services/Gestionale/PuntoFinto.php:4; app/Services/Gestionale/PuntoFinto.php:5 (senza gli eventi))"]);
});

it('il lettore riconosce le forme che scrivono, con gli eventi e senza, e lascia stare le letture e gli altri modelli', function () {
    // Le righe che scrivono hanno in fondo «// C» (con gli eventi) o «// S» (senza): il lettore non legge i commenti, la prova sì.
    $righe = [
        '<?php',
        'class Finta {',
        '    public function crea(Condominio $c) {',
        "        \$s = ScritturaContabile::create(['a' => 1]); // C",
        "        \$s->righe()->create(['b' => 2]); // C",
        "        RigaScrittura::insert([['c' => 3]]); // S",
        "        \$saldo = new Saldo(['d' => 4]);",
        '        $saldo->esercizio_id = 5;',
        '        $saldo->save(); // C',
        "        \$fatto = (new Saldo(['e' => 5]))->save(); // C",
        '    }',
        '    public function cambia(Saldo $saldo, ?ScritturaContabile $scrittura) {',
        "        \$saldo->increment('saldo_finale', 100); // C",
        "        \$saldo->decrement('saldo_finale', 100); // C",
        "        \$scrittura->update(['causale' => 'x']); // C",
        "        \$scrittura->updateQuietly(['causale' => 'y']); // S",
        '        $scrittura->righe()->delete(); // S',
        '        $scrittura->righe->each->delete(); // C',
        '        $scrittura->forceDelete(); // C',
        '        $scrittura->restore(); // C',
        '    }',
        '    public function inBlocco(array $ids, Rata $rata) {',
        "        Saldo::whereIn('id', \$ids)->update(['is_applicato' => false]); // S",
        "        Saldo::whereIn('id', \$rata->quote->pluck('id')->all())->delete(); // S",
        "        DB::table('saldi')->where('id', 1)->delete(); // S",
        "        DB::statement('delete from righe_scritture where id = 1'); // S",
        "        \$q = ScritturaContabile::where('stato', 'bozza');",
        '        $q->forceDelete(); // S',
        "        Saldo::where('id', 1)->first()->delete(); // C",
        "        Saldo::where('id', 1)->get()->each->delete(); // C",
        "        collect(\$ids)->map(fn (\$id) => Saldo::create(['id' => \$id])); // C",
        "        foreach (ScritturaContabile::whereIn('id', \$ids)->get() as \$sc) { \$sc->delete(); } // C",
        "        Saldo::withoutEvents(fn () => Saldo::create(['x' => 1])); // S",
        "        \$rata->incassi()->delete(); // S",
        "        \$rata->scritture()->update(['stato' => 'annullata']); // S",
        '    }',
        '    public function letture(FatturaPassiva $fattura, int $id) {',
        "        Saldo::where('id', \$id)->sum('saldo_finale');",
        "        DB::table('saldi')->where('id', \$id)->first();",
        '        $fattura->righe()->delete();',
        "        \$fattura->update(['a' => 1]);",
        '        $riga = RigaFattura::find($id);',
        '        $riga->delete();',
        "        ScritturaContabile::whereKey(\$id)->lockForUpdate()->value('stato');",
        "        \$s = Saldo::where('id', \$id)->first();",
        "        \$s->fornitore->update(['a' => 1]);",
        '    }',
        '}',
    ];
    $lettore = new LettoreDeiPuntiCheScrivono(['righe' => 'righe_scritture', 'incassi' => 'righe_scritture', 'scritture' => 'scritture_contabili'], ['righe']);

    $attesi = [];
    foreach ($righe as $i => $riga) {
        if (preg_match('#// ([CS])$#', $riga, $m)) {
            $attesi[] = [$i + 1, $m[1] === 'C' ? LettoreDeiPuntiCheScrivono::CON_EVENTI : LettoreDeiPuntiCheScrivono::SENZA_EVENTI];
        }
    }
    $trovati = array_map(fn ($p) => [$p['riga'], $p['via']], $lettore->punti(implode("\n", $righe)));

    expect($trovati)->toBe($attesi);
});

it('il lettore trova le relazioni dei modelli verso i tre, e sa quali nomi altri modelli usano per altro', function () {
    $lettore = LettoreDeiPuntiCheScrivono::daiModelli();

    expect($lettore->relazioni())->toMatchArray(['righe' => 'righe_scritture', 'saldi' => 'saldi', 'scrittura' => 'scritture_contabili', 'figlie' => 'scritture_contabili'])
        ->and($lettore->ambigue())->toContain('righe');
});

/** Il corpo di un metodo di un file di app/, dalla sua firma alla firma che viene dopo. */
function pcsCorpoDelMetodo(string $percorso, string $metodo): string
{
    $sorgente = (string) file_get_contents(base_path($percorso));
    $inizio = strpos($sorgente, 'function ' . $metodo . '(');
    if ($inizio === false) {
        return '';
    }
    preg_match('/\n    (?:public |private |protected )?(?:static )?function /', $sorgente, $m, PREG_OFFSET_CAPTURE, $inizio + 10);

    return substr($sorgente, $inizio, isset($m[0]) ? $m[0][1] - $inizio : null);
}

it('le operazioni senza gli eventi chiamano la guardia con gli esercizi che toccano, o dicono perché non serve (tappa 2, A4)', function () {
    $mancano = [];
    foreach (pcsElenco() as $chiave => $voce) {
        if (($voce[1] ?? 0) === 0) {
            continue;
        }
        [$percorso, $metodo] = explode('::', $chiave);
        $guardia = (string) ($voce[3] ?? '');
        $chiama = str_contains(pcsCorpoDelMetodo($percorso, $metodo), 'GuardiaDegliEsercizi::controlla');
        if ($guardia === 'controlla' ? ! $chiama : (! str_starts_with($guardia, 'non serve: ') || mb_strlen($guardia) < 40)) {
            $mancano[] = $chiave;
        }
    }

    expect($mancano)->toBe([]);
});

it('B2: le forme che il lettore non vede (alias, from, tabella in una variabile, newQuery, il modello da app()) non scrivono sulle tre tabelle', function () {
    $nascoste = '/DB::table\(\'(saldi|scritture_contabili|righe_scritture) as|->from\(\'(saldi|scritture_contabili|righe_scritture)\'|DB::table\(\$|'
        . '\(new (Saldo|ScritturaContabile|RigaScrittura)\)->newQuery|app\((Saldo|ScritturaContabile|RigaScrittura)::class\)|= (Saldo|ScritturaContabile|RigaScrittura)::class\b/';
    $scrive = '/->(update|delete|forceDelete|insert|insertOrIgnore|upsert|increment|decrement|truncate|updateOrInsert)\(/';
    // La tabella in una variabile che non è una delle tre, con il perché.
    $note = [
        'app/Http/Controllers/Gestionale/Immobili/Anagrafiche/PassaggioController.php' => 'il registro del passaggio (`subentri`)',
        'app/Rules/UniqueEmailAcrossTables.php' => 'legge soltanto',
        'app/Services/Restore/RestoreManager.php' => 'il ripristino da un backup svuota e riscrive tutto il database, ogni esercizio compreso',
    ];
    $trovate = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $percorso = str_replace(base_path() . '/', '', $f->getPathname());
        if ($f->getExtension() !== 'php' || isset($note[$percorso])) {
            continue;
        }
        foreach (explode(';', (string) file_get_contents($f->getPathname())) as $istruzione) {
            if (preg_match($nascoste, $istruzione) && preg_match($scrive, $istruzione)) {
                $trovate[] = $percorso . ': ' . trim(mb_substr($istruzione, 0, 120));
            }
        }
    }

    expect($trovate)->toBe([]);
});

it('B10: l\'uscita delle scritture di chiusura la usa solo chi le scrive', function () {
    $chi = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $percorso = str_replace(base_path() . '/', '', $f->getPathname());
        if ($f->getExtension() === 'php' && $percorso !== 'app/Services/Gestionale/Esercizi/GuardiaDegliEsercizi.php'
            && str_contains((string) file_get_contents($f->getPathname()), 'perLeScrittureDiChiusura(')) {
            $chi[] = $percorso;
        }
    }

    expect($chi)->toBe(['app/Services/Gestionale/Esercizi/ScrittureDiChiusura.php']);
});
