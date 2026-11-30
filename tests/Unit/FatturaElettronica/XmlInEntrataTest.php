<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Exceptions\FatturaElettronica\FatturaPaParseException;
use App\Services\FatturaElettronica\FatturaPaParser;
use App\Support\XmlInEntrata;

/**
 * Le regole sull'XML che arriva da fuori, viste dal lettore delle fatture: i controlli sul testo valgono in ogni codifica
 * che il programma legge, perché il testo si porta in UTF-8 prima dei controlli; le codifiche dichiarate ammesse sono
 * UTF-8, US-ASCII, ISO-8859-1, ISO-8859-15 e windows-1252; una FatturaPA non ha mai un DOCTYPE.
 *
 * Le entità sono piccole: basta che ci siano, non serve che pesino.
 */
function fixtureXmlInEntrata(string $nome): string
{
    return file_get_contents(__DIR__.'/../../Fixtures/fatturapa/'.$nome);
}

/** Il corpo della fattura ufficiale a una riga, senza la dichiarazione XML. */
function corpoFpr01(): string
{
    return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', fixtureXmlInEntrata('IT01234567890_FPR01.xml'));
}

/** Un XML valido con `$n` righe di dettaglio minime, senza dichiarazione: la mette chi lo usa. */
function corpoConRighe(int $n): string
{
    $righe = str_repeat(
        '<DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>x</Descrizione>'
        .'<PrezzoTotale>1.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>',
        $n
    );

    return '<FatturaElettronica versione="FPR12"><FatturaElettronicaHeader>'
        .'<CedentePrestatore><DatiAnagrafici><Anagrafica><Denominazione>Fornitore Prova</Denominazione></Anagrafica>'
        .'</DatiAnagrafici></CedentePrestatore></FatturaElettronicaHeader>'
        .'<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento>'
        .'<TipoDocumento>TD01</TipoDocumento><Data>2026-06-10</Data><Numero>1</Numero>'
        .'</DatiGeneraliDocumento></DatiGenerali>'
        .'<DatiBeniServizi>'.$righe
        .'<DatiRiepilogo><AliquotaIVA>22.00</AliquotaIVA>'
        .'<ImponibileImporto>'.number_format($n, 2, '.', '').'</ImponibileImporto>'
        .'<Imposta>'.number_format($n * 0.22, 2, '.', '').'</Imposta></DatiRiepilogo>'
        .'</DatiBeniServizi></FatturaElettronicaBody></FatturaElettronica>';
}

/** Lo stesso testo nella codifica larga, con o senza BOM, con la dichiarazione che la nomina. */
function inCodificaLarga(string $corpo, string $codifica, bool $bom, string $prima = ''): string
{
    $boms = ['UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF", 'UTF-32LE' => "\xFF\xFE\x00\x00", 'UTF-32BE' => "\x00\x00\xFE\xFF"];
    $famiglia = str_starts_with($codifica, 'UTF-16') ? 'UTF-16' : 'UTF-32';
    $testo = '<?xml version="1.0" encoding="'.$famiglia.'"?>'."\n".$prima.$corpo;

    return ($bom ? $boms[$codifica] : '').mb_convert_encoding($testo, $codifica, 'UTF-8');
}

function messaggioDelRifiuto(string $contenuto): string
{
    try {
        (new FatturaPaParser)->parse($contenuto, 'prova.xml');
    } catch (FatturaPaParseException $e) {
        return $e->getMessage();
    }

    return '(letto)';
}

dataset('codifiche larghe', [
    'UTF-16LE senza BOM' => ['UTF-16LE', false],
    'UTF-16LE con BOM' => ['UTF-16LE', true],
    'UTF-16BE senza BOM' => ['UTF-16BE', false],
    'UTF-16BE con BOM' => ['UTF-16BE', true],
    'UTF-32LE con BOM' => ['UTF-32LE', true],
    'UTF-32BE senza BOM' => ['UTF-32BE', false],
]);

// ---------------------------------------------------------------------
// I due controlli sul testo valgono in ogni codifica
// ---------------------------------------------------------------------

it('il DOCTYPE si rifiuta in ogni codifica che il programma legge', function (string $codifica, bool $bom) {
    $file = inCodificaLarga(corpoFpr01(), $codifica, $bom, '<!DOCTYPE foo [<!ENTITY a "AAAA">]>');

    expect(messaggioDelRifiuto($file))->toContain('DOCTYPE');
})->with('codifiche larghe');

it('il tetto delle righe vale in ogni codifica che il programma legge', function (string $codifica, bool $bom) {
    $file = inCodificaLarga(corpoConRighe(1001), $codifica, $bom);

    expect(messaggioDelRifiuto($file))->toContain('righe di dettaglio')->toContain('1.001');
})->with('codifiche larghe');

it('una fattura in UTF-16 o UTF-32 senza DOCTYPE si legge come la stessa in UTF-8', function (string $codifica, bool $bom) {
    $attesa = (new FatturaPaParser)->parse(fixtureXmlInEntrata('IT01234567890_FPR01.xml'));

    $letta = (new FatturaPaParser)->parse(inCodificaLarga(corpoFpr01(), $codifica, $bom));

    expect($letta)->toEqual($attesa);
})->with('codifiche larghe');

it('il DOCTYPE si rifiuta qualunque cosa lo preceda nel prologo', function () {
    $file = '<?xml version="1.0" encoding="UTF-8"?><?nota <x?><!DOCTYPE foo [<!ENTITY a "AAAA">]>'.corpoFpr01();

    expect(messaggioDelRifiuto($file))->toContain('DOCTYPE');
});

// ---------------------------------------------------------------------
// Le codifiche dichiarate
// ---------------------------------------------------------------------

it('una fattura in windows-1252 si legge, con le lettere accentate e il simbolo dell\'euro', function () {
    $utf8 = str_replace('DESCRIZIONE DELLA FORNITURA', 'Caffè e € di prova', corpoFpr01());
    $file = '<?xml version="1.0" encoding="windows-1252"?>'."\n".mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8');

    $fatture = (new FatturaPaParser)->parse($file);

    expect($fatture[0]->righe[0]->descrizione)->toBe('Caffè e € di prova');
});

it('una fattura in ISO-8859-15, ISO-8859-1 o US-ASCII si legge', function (string $dichiarata, string $mb, string $descrizione) {
    $utf8 = str_replace('DESCRIZIONE DELLA FORNITURA', $descrizione, corpoFpr01());
    $file = "<?xml version='1.0' encoding='{$dichiarata}'?>\n".mb_convert_encoding($utf8, $mb, 'UTF-8');

    expect((new FatturaPaParser)->parse($file)[0]->righe[0]->descrizione)->toBe($descrizione);
})->with([
    ['ISO-8859-15', 'ISO-8859-15', 'Però costa 5 €'],
    ['iso-8859-1', 'ISO-8859-1', 'Però'],
    ['US-ASCII', 'ASCII', 'Pulizia scale'],
]);

it('gli altri nomi delle stesse codifiche si leggono', function (string $dichiarata, string $mb) {
    $utf8 = str_replace('DESCRIZIONE DELLA FORNITURA', 'Però', corpoFpr01());
    $file = "<?xml version='1.0' encoding='{$dichiarata}'?>\n".mb_convert_encoding($utf8, $mb, 'UTF-8');

    expect((new FatturaPaParser)->parse($file)[0]->righe[0]->descrizione)->toBe('Però');
})->with([
    ['UTF8', 'UTF-8'],
    ['latin1', 'ISO-8859-1'],
    ['ISO_8859-1', 'ISO-8859-1'],
    ['cp1252', 'Windows-1252'],
]);

it('una codifica dichiarata fuori elenco si rifiuta con un messaggio che dice che cosa fare', function (string $codifica) {
    $file = '<?xml version="1.0" encoding="'.$codifica.'"?>'."\n".corpoFpr01();

    expect(messaggioDelRifiuto($file))
        ->toContain($codifica)
        ->toContain('UTF-8')
        ->toContain('windows-1252')
        ->toContain('Riscarica');
})->with(['UTF-7', 'Shift_JIS', 'EBCDIC-US']);

it('una codifica larga dichiarata su un testo che non lo è si rifiuta', function () {
    $file = '<?xml version="1.0" encoding="UTF-16"?>'."\n".corpoFpr01();

    expect(messaggioDelRifiuto($file))->toContain('UTF-16')->not->toBe('(letto)');
});

// ---------------------------------------------------------------------
// I file di sempre
// ---------------------------------------------------------------------

it('tutti gli XML delle fixture si leggono, anche dalla busta .p7m', function () {
    $files = array_merge(
        glob(__DIR__.'/../../Fixtures/fatturapa/*.xml'),
        glob(__DIR__.'/../../Fixtures/fatturapa/*.p7m'),
        glob(__DIR__.'/../../Fixtures/fatturapa/collaudo_reali/*.xml'),
    );

    expect(count($files))->toBeGreaterThan(20);

    foreach ($files as $f) {
        expect((new FatturaPaParser)->parse(file_get_contents($f), basename($f)))->not->toBeEmpty(basename($f));
    }
});

it('il testo in UTF-8 resta quello che è: la classe lo restituisce identico', function () {
    $originale = "\xEF\xBB\xBF".fixtureXmlInEntrata('IT01234567890_FPR02.xml');

    expect(XmlInEntrata::inUtf8($originale))->toBe($originale);
});

it('un contenuto che non è XML esce identico, per la busta .p7m', function () {
    $busta = fixtureXmlInEntrata('IT01234567890_FPR01.xml.p7m');

    expect(XmlInEntrata::inUtf8($busta))->toBe($busta);
});
