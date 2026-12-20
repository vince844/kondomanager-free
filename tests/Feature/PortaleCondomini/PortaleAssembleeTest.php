<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Assemblee\ArrivoDellaDelega;
use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Assemblee\StatoDelega;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\ConvocatoDellAssemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Models\Assemblee\Delibera;
use App\Models\Assemblee\PresenzaInSala;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Gestionale\RegistroInvio;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Notifications\Assemblee\DelegaDalPortaleNotification;
use App\Services\Assemblee\Sala\DelegheDellAssemblea;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Documenti\VersioniDeiDocumenti;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Settings\AssembleeSettings;
use App\Settings\GeneralSettings;
use App\Support\Portale\AssembleeDelPortale;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__ . '/../Assemblee/Sala/SalaDiViaRoma12.php';
require_once __DIR__ . '/../Assemblee/Verbale/VerbaleDiViaRoma12.php';

/**
 * # Le assemblee nel portale (1.13.0-beta.5, tappa 15; decisioni 492, 640, 681, 684)
 *
 * Il Condominio Via Roma 12 della sala, visto da chi è convocato: Colombo Rita, Gallo Enzo, i condòmini 30–36. L'ordinaria del 15/12/2026 convocata il 05/12;
 * oggi è il 26/11/2026.
 *
 * - chi vede: il palazzo è suo, lo studio l'ha mostrata (`nel_portale_dal`), non è in preparazione, ed è fra i convocati; altrimenti 404 e fuori dai numeri;
 * - lo stato nel portale, i passi, le caselle, la ricerca nelle sole frasi pubbliche dei punti, l'avviso suo e di nessun altro;
 * - la delega data (a un condòmino, a un'altra persona, per alcuni punti, firmata a mano con il file), oltre il quinto, revocata, e quando non si può più;
 * - il verbale, le delibere e «Come c'eri» solo con la copia pubblicata nel portale; il numero del menu e la Casa.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi('2026-11-26 10:00');
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
});
afterEach(fn () => Carbon::setTestNow());

/** La sala di Via Roma 12 con l'ordinaria convocata; di serie lo studio l'ha mostrata ai convocati. @param list<string> $saltati i convocati senza avviso */
function pasScena(TestCase $t, array $saltati = [], bool $mostra = true): array
{
    $s = SalaDiViaRoma12::nuovo($t);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s, $saltati);
    if ($mostra) {
        $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    }

    return [$s, $a->refresh()];
}

/** Il condòmino della persona di Via Roma 12: un utente con il ruolo `utente`, collegato alla sua anagrafica e al palazzo. */
function pasCondomino(Beta51Scenario $s, string $chi): User
{
    $user = User::factory()->create(['name' => $s->persone[$chi]->nome, 'email' => $chi . '@example.com', 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $s->persone[$chi]->forceFill(['user_id' => $user->id])->saveQuietly();
    $s->persone[$chi]->condomini()->syncWithoutDetaching([$s->c->id]);

    return $user->fresh();
}

function pasProps(TestCase $t, User $u, string $indirizzo): array
{
    return $t->actingAs($u)->get($indirizzo)->assertOk()->viewData('page')['props'];
}

function pasElenco(TestCase $t, User $u, array $query = []): array
{
    return pasProps($t, $u, route('user.assemblee.index', $query));
}

function pasPagina(TestCase $t, User $u, Assemblea $a): array
{
    return pasProps($t, $u, route('user.assemblee.show', $a->id))['assemblea'];
}

/** Il mio avviso: un PDF attaccato all'invio della persona, come lo conserva la convocazione. */
function pasAvviso(Beta51Scenario $s, Assemblea $a, string $chi, string $contenuto): Documento
{
    $invio = ConvocazioneDiViaRoma12::invio($a, $s, $chi);
    $percorso = app(ArchivioDocumenti::class)->salvaContenuto($contenuto, 'pdf');
    $doc = $invio->documenti()->create(['name' => 'Avviso di ' . $chi, 'path' => $percorso, 'mime_type' => 'application/pdf', 'file_size' => strlen($contenuto),
        'created_by' => $s->admin->id, 'is_published' => false, 'is_approved' => true]);
    $invio->update(['dati' => array_merge((array) $invio->dati, ['documento_id' => $doc->id])]);

    return $doc;
}

/** «Dai la delega» dalla finestra. @param array<string, mixed> $dati */
function pasDelega(TestCase $t, User $u, Assemblea $a, array $dati)
{
    return $t->actingAs($u)->from(route('user.assemblee.show', $a->id))->post(route('user.assemblee.delega.store', $a->id), $dati + ['tutti_i_punti' => true, 'firma' => 'accesso']);
}

function pasRegistro(int $prima): array
{
    return ViaRoma12::righe($prima)->pluck('riepilogo')->all();
}

it('chi vede: il palazzo suo, la mostra dello studio, non in preparazione, i convocati; il resto è un 404 e fuori dai numeri', function () {
    [$s, $a] = pasScena($this, ['gallo']);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');

    // Rita è convocata: la vede, nell'elenco, nei numeri e nella pagina.
    $props = pasElenco($this, $rita);
    expect($props['in_arrivo'])->toHaveCount(1)->and($props['numeri'])->toBe(['in_arrivo' => 1, 'chiuse' => 0, 'tutte' => 1])
        ->and($props['conteggi']['assemblee'])->toBe(1)->and($props['palazzo'])->toBe('Via Roma 12');
    $this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->assertOk();

    // Gallo è condomino del palazzo ma non è fra i convocati (nessun avviso): niente nell'elenco, nei numeri, nella pagina.
    $props = pasElenco($this, $gallo);
    expect($props['in_arrivo'])->toBe([])->and($props['numeri'])->toBe(['in_arrivo' => 0, 'chiuse' => 0, 'tutte' => 0])->and($props['conteggi']['assemblee'])->toBe(0);
    $this->actingAs($gallo)->get(route('user.assemblee.show', $a->id))->assertNotFound();

    // Lo studio non l'ha ancora mostrata: spenta, di serie.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    expect(pasElenco($this, $rita)['numeri']['tutte'])->toBe(0)->and(pasProps($this, $rita, route('user.dashboard'))['conteggi']['assemblee'])->toBe(0);
    $this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->assertNotFound();

    // Mostrata ma ancora in preparazione: non si vede.
    $a->forceFill(['nel_portale_dal' => now(), 'stato' => StatoAssemblea::IN_PREPARAZIONE->value])->saveQuietly();
    expect(pasElenco($this, $rita)['numeri']['tutte'])->toBe(0);
    $this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->assertNotFound();

    // Il palazzo non è (più) suo, anche se è fra i convocati.
    $a->forceFill(['stato' => StatoAssemblea::CONVOCATA->value])->saveQuietly();
    expect(pasElenco($this, $rita)['numeri']['tutte'])->toBe(1);
    $s->persone['rita']->condomini()->detach($s->c->id);
    $altro = Condominio::factory()->create(['nome' => 'Condominio Altrove']);
    $s->persone['rita']->condomini()->attach($altro->id);
    expect(pasElenco($this, $rita->fresh())['numeri']['tutte'])->toBe(0);
    $this->actingAs($rita->fresh())->get(route('user.assemblee.show', $a->id))->assertNotFound();
    // E il palazzo di un altro nell'indirizzo è un 404 del telaio.
    $this->actingAs($rita->fresh())->get(route('user.assemblee.index', ['condominio' => $s->c->id]))->assertNotFound();
});

it('anche l\'annullata segue la stessa regola; la deserta e la tenuta stanno fra le altre, con i loro passi', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');

    $a->forceFill(['stato' => StatoAssemblea::ANNULLATA->value, 'annullata_il' => '2026-11-30 09:00:00'])->saveQuietly();
    $riga = pasElenco($this, $rita)['anni'][0]['assemblee'][0];
    expect($riga['stato'])->toBe('annullata')->and(array_column($riga['passi'], 'chiave'))->toBe(['convocata', 'annullata'])
        ->and($riga['tu'])->toBeNull();
    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['stato'])->toBe('annullata')->and($pagina['annullata_il'])->toBe('2026-11-30');

    $a->forceFill(['stato' => StatoAssemblea::DESERTA->value, 'annullata_il' => null])->saveQuietly();
    $riga = pasElenco($this, $rita)['anni'][0]['assemblee'][0];
    expect($riga['stato'])->toBe('deserta')->and(array_column($riga['passi'], 'chiave'))->toBe(['convocata', 'deserta'])
        ->and($riga['passi'][1])->toBe(['chiave' => 'deserta', 'giorno' => '2026-12-15', 'fatto' => true]);

    // Tenuta: la sala è chiusa e il verbale non è nel portale.
    $a->forceFill(['stato' => StatoAssemblea::CHIUSA->value])->saveQuietly();
    $riga = pasElenco($this, $rita)['anni'][0]['assemblee'][0];
    expect($riga['stato'])->toBe('tenuta')->and($riga['passi'])->toBe([
        ['chiave' => 'convocata', 'giorno' => '2026-12-05', 'fatto' => true],
        ['chiave' => 'svolta', 'giorno' => '2026-12-15', 'fatto' => true],
        ['chiave' => 'verbale', 'giorno' => null, 'fatto' => false],
    ])->and($riga['tu'])->toBeNull();
    expect(pasElenco($this, $rita)['conteggi']['assemblee'])->toBe(0);
});

it('in arrivo: le date con la settimana, il luogo, la sua convocazione, i punti con la frase pubblica (mai il testo), i passi e la delega non data', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    pasAvviso($s, $a, 'rita', 'PDF dell\'avviso di Rita');
    // Il quarto punto ha la sua frase pubblica; gli altri la riga neutra della materia.
    $a->punti()->where('numero', 4)->update(['testo_pubblico' => 'Il rifacimento del portone']);

    $riga = pasElenco($this, $rita)['in_arrivo'][0];

    expect($riga)->toMatchArray(['id' => $a->id, 'tipo' => 'ordinaria', 'stato' => 'convocata', 'giorno' => '2026-12-15', 'luogo' => 'Sala condominiale, Via Roma 12',
        'puo_delegare' => true, 'href' => route('user.assemblee.show', $a->id), 'delega_href' => route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1])])
        ->and($riga['prima'])->toBe(['giorno' => '2026-12-14', 'ora' => '08:00', 'settimana' => 'lunedì'])
        ->and($riga['seconda'])->toBe(['giorno' => '2026-12-15', 'ora' => '18:30', 'settimana' => 'martedì'])
        ->and($riga['convocazione'])->toBe(['mezzo' => 'raccomandata', 'spedita' => '2026-12-05', 'consegnata_il' => '2026-12-05', 'consegnata_alle' => null,
            'avviso_url' => route('user.assemblee.avviso', $a->id)])
        ->and($riga['tu'])->toBe(['come' => 'non_data', 'delegato' => null])
        ->and($riga['passi'])->toBe([
            ['chiave' => 'convocata', 'giorno' => '2026-12-05', 'fatto' => true],
            ['chiave' => 'svolta', 'giorno' => null, 'fatto' => false],
            ['chiave' => 'verbale', 'giorno' => null, 'fatto' => false],
        ])
        ->and(array_column($riga['punti'], 'numero'))->toBe([1, 2, 3, 4, 5, 6])
        ->and($riga['punti'][3])->toMatchArray(['titolo' => 'Il rifacimento del portone', 'breve' => 'Il rifacimento del portone', 'riservato' => true, 'documenti' => [],
            'segnalazione' => null])
        ->and($riga['punti'][0]['titolo'])->toBe('Il rendiconto');
    // Il testo interno dei punti (con gli importi e i nomi) non arriva mai.
    expect(json_encode(pasProps($this, $rita, route('user.assemblee.show', $a->id))))->not->toContain('14.500')->not->toContain('colonna dell\'acqua');
});

it('la ricerca guarda solo le frasi pubbliche dei punti: non trova il testo interno; le caselle contano con la ricerca', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $a->punti()->where('numero', 4)->update(['testo_pubblico' => 'Il rifacimento del portone d\'ingresso']);

    expect(pasElenco($this, $rita, ['cerca' => 'rifacimento'])['numeri'])->toBe(['in_arrivo' => 1, 'chiuse' => 0, 'tutte' => 1])
        // «Ratifica di una spesa» è la riga neutra del punto 3, che la persona legge: si trova.
        ->and(pasElenco($this, $rita, ['cerca' => 'ratifica'])['numeri']['tutte'])->toBe(1)
        // Il testo interno («14.500», «colonna dell'acqua», «Sostituzione del portone») non si cerca.
        ->and(pasElenco($this, $rita, ['cerca' => '14.500'])['numeri']['tutte'])->toBe(0)
        ->and(pasElenco($this, $rita, ['cerca' => 'colonna dell\'acqua'])['numeri']['tutte'])->toBe(0)
        ->and(pasElenco($this, $rita, ['cerca' => 'Sostituzione del portone'])['numeri']['tutte'])->toBe(0);
});

it('le caselle, il filtro, l\'ordine e gli anni: in arrivo in testa, le altre per anno; una convocata col giorno passato va fra le altre', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $nuova = function (string $giorno, string $stato) use ($s) {
        $b = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
        DB::table('assemblee')->where('id', $b->id)->update(['data' => $giorno, 'stato' => $stato, 'nel_portale_dal' => now()]);

        return $b->refresh();
    };
    $tenuta = $nuova('2026-10-20', StatoAssemblea::CHIUSA->value);
    $annullata = $nuova('2025-03-10', StatoAssemblea::ANNULLATA->value);
    $passata = $nuova('2026-11-20', StatoAssemblea::CONVOCATA->value);
    $inCorso = $nuova('2026-11-25', StatoAssemblea::IN_CORSO->value);

    $tutte = pasElenco($this, $rita);
    expect($tutte['numeri'])->toBe(['in_arrivo' => 2, 'chiuse' => 3, 'tutte' => 5])
        ->and($tutte['conteggi']['assemblee'])->toBe(2)
        // «In arrivo» dalla più vicina: la sala aperta del 25/11 prima della convocata del 15/12.
        ->and(array_column($tutte['in_arrivo'], 'id'))->toBe([$inCorso->id, $a->id])
        ->and(array_column($tutte['anni'], 'anno'))->toBe(['2026', '2025'])
        ->and(array_column($tutte['anni'][0]['assemblee'], 'id'))->toBe([$passata->id, $tenuta->id])
        ->and($tutte['anni'][0]['assemblee'][0]['stato'])->toBe('convocata');

    $vecchie = pasElenco($this, $rita, ['ordine' => 'vecchie']);
    expect(array_column($vecchie['anni'], 'anno'))->toBe(['2025', '2026'])->and(array_column($vecchie['anni'][1]['assemblee'], 'id'))->toBe([$tenuta->id, $passata->id]);

    $soloArrivo = pasElenco($this, $rita, ['filtro' => 'in_arrivo']);
    expect($soloArrivo['anni'])->toBe([])->and($soloArrivo['in_arrivo'])->toHaveCount(2)->and($soloArrivo['numeri']['tutte'])->toBe(5);
    $chiuse = pasElenco($this, $rita, ['filtro' => 'chiuse']);
    expect($chiuse['in_arrivo'])->toBe([])->and($chiuse['anni'])->toHaveCount(2)->and($chiuse['filtri'])->toBe(['filtro' => 'chiuse', 'cerca' => '', 'ordine' => 'recenti']);
    // Un filtro che non esiste vale «tutte».
    expect(pasElenco($this, $rita, ['filtro' => 'boh'])['filtri']['filtro'])->toBe('tutte');
    // Nel menu solo le assemblee del palazzo scelto, senza la ricerca.
    expect(pasElenco($this, $rita, ['cerca' => 'zzzz'])['conteggi']['assemblee'])->toBe(2);
});

it('la delega data a un condòmino: la riga del registro «data dal portale», la firma e la richiesta in dati, la pagina la dice ricevuta', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $riga = ViaRoma12::ultimaRiga();

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors()->assertRedirect(route('user.assemblee.show', $a->id));

    $d = DelegaDellAssemblea::query()->firstOrFail();
    expect($d->arrivata_come->value)->toBe('portale')->and($d->stato)->toBe(StatoDelega::VALIDA)
        ->and($d->delegante_anagrafica_id)->toBe($s->persone['rita']->id)->and($d->delegato_anagrafica_id)->toBe($s->persone['gallo']->id)
        ->and($d->delegato_nome)->toBe('Gallo Enzo')->and($d->punti)->toBeNull()->and($d->created_by)->toBe($rita->id)
        ->and($d->dati['firma'])->toBe('accesso')->and($d->dati['richiesta'])->toBe(['a_chi' => 'condomino', 'tutti_i_punti' => true, 'punti' => null])
        // Firmata con l'accesso: il PDF della delega è un documento dell'assemblea, nello stesso gesto (decisione 1541).
        ->and($d->documento_id)->not->toBeNull()->and($d->dati['accesso']['user_id'])->toBe($rita->id)
        // Gallo ha l'email presso lo studio: la delega gli parte per email, e il registro lo dice.
        ->and($d->dati['email_al_delegato'])->toBe($s->persone['gallo']->email)
        ->and(pasRegistro($riga))->toBe(['Assemblea ordinaria del 15/12/2026: delega di Colombo Rita a Gallo Enzo, data dal portale il 26/11/2026, firmata con l\'accesso, email al delegato']);

    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['delega'])->toMatchArray(['stato' => 'ricevuta', 'modificabile' => true, 'delegato' => 'Gallo Enzo', 'punti' => null, 'firma' => 'accesso', 'motivo' => null,
        'firme' => ['accesso', 'mano'], 'delega_url' => route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]),
        'modulo_url' => route('user.assemblee.delega.modulo', $a->id), 'email_al_delegato' => true, 'manda_url' => route('user.assemblee.delega.store', $a->id),
        'revoca_url' => route('user.assemblee.delega.destroy', $a->id), 'cerca_url' => route('user.assemblee.delegabili', $a->id)])
        ->and($pagina['delega']['mandata_il'])->toBe('2026-11-26 10:00')
        ->and($pagina['tu'])->toBe(['come' => 'delega', 'delegato' => 'Gallo Enzo']);
    expect(pasElenco($this, $rita)['in_arrivo'][0]['tu'])->toBe(['come' => 'delega', 'delegato' => 'Gallo Enzo']);

    // Gallo, che non è convocato nemmeno al portale... lo è: vede «Rappresenti anche» senza dati dei terzi oltre il nome e la scala.
    $gallo = pasCondomino($s, 'gallo');
    $ricevute = pasPagina($this, $gallo, $a)['deleghe_ricevute'];
    expect($ricevute)->toHaveCount(1)->and($ricevute[0])->toMatchArray(['id' => $d->id, 'delegante' => 'Colombo Rita', 'scala' => null, 'punti' => null, 'dal' => '2026-11-26',
        'firma' => 'accesso', 'delega_url' => route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id])]);
    // Il delegato scarica la delega da portare in sala: il PDF della firma con l'accesso (decisione 1541); anche Rita, che l'ha data.
    foreach ([$gallo, $rita] as $chi) {
        $file = $this->actingAs($chi)->get($ricevute[0]['delega_url'])->assertOk();
        expect(substr((string) ($file->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $file->streamedContent() : $file->getContent()), 0, 5))->toBe('%PDF-');
    }
});

it('la delega a un\'altra persona, per alcuni punti, firmata a mano con il file; il file è suo e di nessun altro', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');
    pasAvviso($s, $a, 'rita', 'PDF dell\'avviso di Rita');

    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara', 'tutti_i_punti' => false, 'punti' => [1, 3], 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.pdf', 120, 'application/pdf')])->assertSessionHasNoErrors();

    $d = DelegaDellAssemblea::query()->firstOrFail();
    $ids = $a->punti()->whereIn('numero', [1, 3])->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($d->delegato_anagrafica_id)->toBeNull()->and($d->delegato_nome)->toBe('Giulia Ferrara')->and($d->punti)->toBe($ids)
        ->and($d->documento_id)->not->toBeNull()->and($d->dati['firma'])->toBe('mano')
        ->and($d->dati['richiesta'])->toBe(['a_chi' => 'altra', 'tutti_i_punti' => false, 'punti' => [1, 3], 'nome' => 'Giulia Ferrara']);
    $doc = Documento::find($d->documento_id);
    expect((bool) $doc->is_published)->toBeFalse();

    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['delega'])->toMatchArray(['stato' => 'ricevuta', 'punti' => [1, 3], 'firma' => 'mano', 'delegato' => 'Giulia Ferrara', 'firme' => ['accesso', 'mano'],
        'delega_url' => route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]), 'modulo_url' => route('user.assemblee.delega.modulo', $a->id),
        'email_al_delegato' => false]);
    // «Scarica da firmare»: la delega intestata a Rita, una pagina, fatta adesso (decisione 1541).
    $modulo = $this->actingAs($rita)->get($pagina['delega']['modulo_url'])->assertOk();
    expect(substr((string) $modulo->getContent(), 0, 5))->toBe('%PDF-')->and((string) $modulo->headers->get('Content-Disposition'))->toContain('delega-da-firmare-');

    $this->actingAs($rita)->get($pagina['delega']['delega_url'])->assertOk();
    // Il file della delega non è di Gallo, che non c'entra: 404.
    $this->actingAs($gallo)->get(route('user.assemblee.delega.file', $a->id))->assertNotFound();
    $this->actingAs($gallo)->get(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]))->assertNotFound();
});

it('la delega ricevuta come delegato: «Rappresenti anche» con il suo file; di nessun altro', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');
    $c30 = pasCondomino($s, 'c30');

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.pdf', 80, 'application/pdf')])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();

    $ricevute = pasPagina($this, $gallo, $a)['deleghe_ricevute'];
    expect($ricevute)->toHaveCount(1)->and($ricevute[0]['firma'])->toBe('mano')
        ->and($ricevute[0]['delega_url'])->toBe(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]));
    $this->actingAs($gallo)->get($ricevute[0]['delega_url'])->assertOk();
    // Un'altra persona convocata non la apre; Gallo non ha una delega sua, e senza l'identificativo non c'è niente.
    $this->actingAs($c30)->get($ricevute[0]['delega_url'])->assertNotFound();
    $this->actingAs($gallo)->get(route('user.assemblee.delega.file', $a->id))->assertNotFound();
});

it('i controlli: non a se stesso, mai all\'amministratore, solo i punti che vede, la firma a mano vuole il file; gli errori stanno sui campi della finestra', function () {
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $s->admin->forceFill(['name' => 'Andrea Costa'])->saveQuietly();
    $s->admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => Role::AMMINISTRATORE->value, 'guard_name' => 'web']));
    // Rita è convocata solo per i punti 1 e 2 (come il conduttore che vota solo il suo).
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->where('anagrafica_id', $s->persone['rita']->id)->update(['punti' => [1, 2]]);
    $errore = fn (string $chiave) => __('portale.delega.errori.' . $chiave);

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['rita']->id])->assertSessionHasErrors(['condomino_id' => $errore('te_stesso')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Colombo', 'cognome' => 'Rita'])->assertSessionHasErrors(['nome' => $errore('te_stesso')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Andrea', 'cognome' => 'Costa'])->assertSessionHasErrors(['nome' => $errore('amministratore')]);
    // Anche scritto al contrario, con le maiuscole e gli accenti a caso.
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'COSTA', 'cognome' => 'Andréa'])->assertSessionHasErrors(['nome' => $errore('amministratore')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Andrea'])->assertSessionHasErrors(['cognome' => $errore('nome')]);
    // Una persona che non è fra i convocati dell'assemblea, o che non esiste.
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => 99999999])->assertSessionHasErrors(['condomino_id' => $errore('condomino')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino'])->assertSessionHasErrors(['condomino_id' => $errore('condomino')]);
    // Un punto che non vede (il 4), o nessun punto.
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'tutti_i_punti' => false, 'punti' => [4]])
        ->assertSessionHasErrors(['punti' => $errore('punti')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'tutti_i_punti' => false, 'punti' => []])
        ->assertSessionHasErrors(['punti' => $errore('punti')]);
    // La firma a mano senza il file, o con un file che non va; una firma che non c'è.
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'mano'])->assertSessionHasErrors(['file' => $errore('file')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.exe', 10, 'application/octet-stream')])->assertSessionHasErrors(['file' => $errore('file')]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'a_voce'])->assertSessionHasErrors(['firma' => $errore('firma')]);
    expect(DelegaDellAssemblea::query()->count())->toBe(0);

    // «Tutti i punti» per chi ne vede due vale quei due, non i sei.
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->firstOrFail()->punti)->toBe($a->punti()->whereIn('numero', [1, 2])->pluck('id')->map(fn ($id) => (int) $id)->all());
    expect(pasPagina($this, $rita, $a)['delega']['punti'])->toBe([1, 2])->and(array_column(pasPagina($this, $rita, $a)['punti'], 'numero'))->toBe([1, 2]);
});

it('oltre il quinto: la delega nasce rifiutata («non accettata», motivo quinto), la Casa chiede un\'altra persona; con «Decide il presidente» resta da decidere', function () {
    [$s, $a] = pasScena($this);
    $utenti = [];
    foreach (['c31', 'c32', 'c33', 'c34', 'c35', 'c36'] as $chi) {
        $utenti[$chi] = pasCondomino($s, $chi);
        pasDelega($this, $utenti[$chi], $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasNoErrors();
    }
    expect(DelegaDellAssemblea::query()->orderBy('id')->pluck('stato')->map(fn ($x) => $x->value)->all())
        ->toBe(['valida', 'valida', 'valida', 'valida', 'valida', 'rifiutata']);

    $sesta = pasPagina($this, $utenti['c36'], $a);
    expect($sesta['delega'])->toMatchArray(['stato' => 'non_accettata', 'motivo' => 'quinto', 'modificabile' => true, 'revoca_url' => null])
        ->and($sesta['tu'])->toBe(['come' => 'non_accettata', 'delegato' => 'Condomino 30'])
        // Mai chi rappresenta il delegato né quante deleghe ha.
        ->and(json_encode($sesta))->not->toContain('rappresenterebbe')->not->toContain('quinto_all_apertura');
    // La Casa: per la sesta una voce «delega»; per la prima no (la sua è ricevuta).
    $casa = pasProps($this, $utenti['c36'], route('user.dashboard'));
    $voce = collect($casa['da_fare'])->firstWhere('tipo', 'delega');
    expect($voce)->toMatchArray(['id' => 'delega-' . $a->id, 'stato' => 'entro', 'giorno' => '2026-12-15', 'titolo' => 'Assemblea del 15/12'])
        ->and(array_column($voce['azioni'], 'href'))->toBe([route('user.assemblee.show', $a->id), route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1])])
        ->and($casa['prossima_assemblea']['delega'])->toBe('non_accettata');
    expect(collect(pasProps($this, $utenti['c31'], route('user.dashboard'))['da_fare'])->firstWhere('tipo', 'delega'))->toBeNull();

    // La sesta sceglie un'altra persona: la nuova sostituisce la rifiutata (che non conta) e la voce sparisce.
    pasDelega($this, $utenti['c36'], $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    expect(pasPagina($this, $utenti['c36'], $a)['delega'])->toMatchArray(['stato' => 'ricevuta', 'delegato' => 'Gallo Enzo'])
        ->and(collect(pasProps($this, $utenti['c36'], route('user.dashboard'))['da_fare'])->firstWhere('tipo', 'delega'))->toBeNull();

    // Con «Decide il presidente» la settima resta da decidere: per la persona è ricevuta.
    $impostazioni = app(AssembleeSettings::class);
    $impostazioni->delega_oltre_il_quinto = AssembleeSettings::DECIDE_IL_PRESIDENTE;
    $impostazioni->save();
    $c37 = pasCondomino($s, 'c37');
    pasDelega($this, $c37, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->latest('id')->first();
    expect($d->stato)->toBe(StatoDelega::VALIDA)->and($d->dati['da_decidere'])->toBeTrue()
        ->and(pasPagina($this, $c37, $a)['delega']['stato'])->toBe('ricevuta');
    // E chi riceve non la conta fra quelle che rappresenta finché il presidente non decide.
    $c30 = pasCondomino($s, 'c30');
    expect(array_column(pasPagina($this, $c30, $a)['deleghe_ricevute'], 'delegante'))->not->toContain('Condomino 37')->toHaveCount(5);
});

it('la delega si revoca dal portale, anche quella di carta, con il motivo; non c\'è niente da revocare e si può solo finché è aperta', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');
    $revoca = fn (User $u) => $this->actingAs($u)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id));

    $revoca($rita)->assertSessionHasErrors(['delega' => __('portale.delega.errori.niente')]);

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $riga = ViaRoma12::ultimaRiga();
    $revoca($rita)->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    expect($d->stato)->toBe(StatoDelega::REVOCATA)->and($d->motivo)->toBe('Revocata dal condòmino nel portale.')
        ->and(pasRegistro($riga))->toBe(['Assemblea ordinaria del 15/12/2026: delega di Colombo Rita a Gallo Enzo revocata'])
        ->and(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['stato' => 'non_data', 'revoca_url' => null])
        ->and(pasPagina($this, $rita, $a)['tu'])->toBe(['come' => 'non_data', 'delegato' => null]);

    // Una delega di carta, ricevuta dallo studio, la persona la revoca lo stesso: è sua.
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.deleghe.store', [$s->c, $a]), ['delegante_anagrafica_id' => $s->persone['gallo']->id,
        'delegato' => ['anagrafica_id' => $s->persone['c30']->id], 'ricevuta_il' => '2026-11-25'])->assertSessionHasNoErrors();
    expect(pasPagina($this, $gallo, $a)['delega'])->toMatchArray(['stato' => 'ricevuta', 'firma' => 'mano', 'mandata_il' => '2026-11-25 00:00']);
    $revoca($gallo)->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->latest('id')->first()->stato)->toBe(StatoDelega::REVOCATA);

    // Un'altra persona non revoca la delega di Rita, e la ricerca e le pagine degli altri non le tocca.
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $revoca($gallo)->assertSessionHasErrors(['delega' => __('portale.delega.errori.niente')]);
    expect(DelegaDellAssemblea::query()->where('delegante_anagrafica_id', $s->persone['rita']->id)->where('stato', 'valida')->count())->toBe(1);
});

it('la delega è chiusa dopo l\'apertura della sala, dopo il giorno della riunione e se lo studio l\'ha spenta: il server la rifiuta e la pagina non ha i pulsanti', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $revoca = fn () => $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id));

    // Spenta: la delega già data si vede, ma non si cambia; senza una sua, la delega non c'è.
    expect(pasPagina($this, $rita, $a)['delega']['chiusa'])->toBeNull();
    $a->forceFill(['deleghe_dal_portale' => false])->saveQuietly();
    expect(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['stato' => 'ricevuta', 'modificabile' => false, 'chiusa' => 'spenta', 'revoca_url' => null])
        ->and(pasElenco($this, $rita)['in_arrivo'][0])->toMatchArray(['puo_delegare' => false, 'delega_href' => null]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasErrors(['delega' => __('portale.delega.errori.spenta')]);
    $revoca()->assertSessionHasErrors(['delega' => __('portale.delega.errori.spenta')]);
    $gallo = pasCondomino($s, 'gallo');
    expect(pasPagina($this, $gallo, $a)['delega'])->toBeNull()->and(pasPagina($this, $gallo, $a)['tu'])->toBeNull()
        ->and(pasElenco($this, $gallo)['in_arrivo'][0]['tu'])->toBeNull();
    $a->forceFill(['deleghe_dal_portale' => true])->saveQuietly();

    // Dopo il giorno della riunione.
    ConvocazioneDiViaRoma12::oggi('2026-12-16 09:00');
    pasDelega($this, $gallo, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    $revoca()->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    expect(pasPagina($this, $rita, $a)['delega']['chiusa'])->toBe('passata');
    ConvocazioneDiViaRoma12::oggi('2026-12-15 12:00');
    // Il giorno stesso, prima della sala, si può ancora.
    expect(pasPagina($this, $rita, $a)['delega']['modificabile'])->toBeTrue();

    // Dopo l'apertura della sala.
    $seduta = SalaDiViaRoma12::seduta($a);
    $seduta->forceFill(['aperta_il' => now()])->saveQuietly();
    $a->forceFill(['stato' => StatoAssemblea::IN_CORSO->value])->saveQuietly();
    pasDelega($this, $gallo, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    $revoca()->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['delega'])->toMatchArray(['stato' => 'ricevuta', 'modificabile' => false, 'chiusa' => 'cominciata', 'revoca_url' => null])
        // La sala aperta è ancora «in arrivo», e la Casa non propone più la delega.
        ->and(pasElenco($this, $rita)['in_arrivo'][0]['puo_delegare'])->toBeFalse()
        ->and(pasProps($this, $rita, route('user.dashboard'))['prossima_assemblea']['delega_href'])->toBeNull();
    expect(DelegaDellAssemblea::query()->where('stato', 'valida')->count())->toBe(1);
    // La ricerca dei condòmini a cui darla non serve più: 404, come la finestra che non c'è.
    $this->actingAs($gallo)->getJson(route('user.assemblee.delegabili', ['assemblea' => $a->id, 'cerca' => 'Condomino']))->assertNotFound();

    // Le altre ragioni, ognuna con la sua parola per la frase della pagina.
    foreach (['annullata' => StatoAssemblea::ANNULLATA, 'deserta' => StatoAssemblea::DESERTA, 'tenuta' => StatoAssemblea::CHIUSA,
        'tenuta ' => StatoAssemblea::REGISTRATA_A_MANO] as $perche => $stato) {
        $a->forceFill(['stato' => $stato->value])->saveQuietly();
        expect(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['modificabile' => false, 'chiusa' => trim($perche)]);
        $this->actingAs($gallo)->getJson(route('user.assemblee.delegabili', ['assemblea' => $a->id, 'cerca' => 'Condomino']))->assertNotFound();
    }
});

it('«apri la delega» c\'è solo se la delega si può dare', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');

    expect(pasProps($this, $rita, route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]))['apri_la_delega'])->toBeTrue()
        ->and(pasProps($this, $rita, route('user.assemblee.show', $a->id))['apri_la_delega'])->toBeFalse();
    $a->forceFill(['deleghe_dal_portale' => false])->saveQuietly();
    expect(pasProps($this, $rita, route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]))['apri_la_delega'])->toBeFalse();
});

it('chi può avere la delega: i convocati dell\'assemblea, da tre lettere, senza chi cerca, al più dieci, in ordine di cognome; mai fuori dall\'assemblea', function () {
    [$s, $a] = pasScena($this, ['c49']);
    $rita = pasCondomino($s, 'rita');
    $cerca = fn (string $testo, ?Assemblea $su = null) => $this->actingAs($rita)->getJson(route('user.assemblee.delegabili', ['assemblea' => ($su ?? $a)->id, 'cerca' => $testo]));

    // `email` dice solo se gli si può scrivere, senza l'indirizzo.
    expect($cerca('Gal')->assertOk()->json())->toBe([['id' => $s->persone['gallo']->id, 'nome' => 'Gallo Enzo', 'scala' => null, 'email' => true]])
        // Una parola qualsiasi del nome, senza badare alle maiuscole; meno di tre lettere non cerca.
        ->and(array_column($cerca('enz')->json(), 'nome'))->toBe(['Gallo Enzo'])
        ->and($cerca('Ga')->json())->toBe([])
        // Senza chi cerca: «Colombo Rita» non trova se stessa.
        ->and($cerca('Col')->json())->toBe([])
        // Al più dieci, in ordine.
        ->and(array_column($cerca('Con')->json(), 'nome'))->toBe(['Condomino 30', 'Condomino 31', 'Condomino 32', 'Condomino 33', 'Condomino 34', 'Condomino 35', 'Condomino 36',
            'Condomino 37', 'Condomino 38', 'Condomino 39'])
        // Nome e cognome insieme, nei due ordini: ogni parola scritta è l'inizio di una parola del nome.
        ->and(array_column($cerca('Gallo Enzo')->json(), 'nome'))->toBe(['Gallo Enzo'])
        ->and(array_column($cerca('enzo gal')->json(), 'nome'))->toBe(['Gallo Enzo'])
        ->and($cerca('Gallo Mario')->json())->toBe([])
        // Condomino 49 è convocato ma la sua lettera non è ancora partita: si trova lo stesso (decisione 1541), con le parole nei due ordini.
        ->and(array_column($cerca('Condomino 48')->json(), 'nome'))->toBe(['Condomino 48'])
        ->and(array_column($cerca('Condomino 4')->json(), 'nome'))->toBe(['Condomino 40', 'Condomino 41', 'Condomino 42', 'Condomino 43', 'Condomino 44', 'Condomino 45',
            'Condomino 46', 'Condomino 47', 'Condomino 48', 'Condomino 49'])
        ->and(array_column($cerca('Condomino 49')->json(), 'nome'))->toBe(['Condomino 49'])
        ->and(array_column($cerca('49 Condomino')->json(), 'nome'))->toBe(['Condomino 49']);
    // I dati del convocato sono solo id, nome, scala e se ha l'email: niente indirizzo, PEC, unità.
    expect(array_keys($cerca('Gal')->json()[0]))->toBe(['id', 'nome', 'scala', 'email']);

    // Un cognome di due parole, con l'apostrofo o l'accento: si trova con le parole come si scrivono.
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->where('anagrafica_id', $s->persone['c31']->id)->update(['nome' => 'De Luca Marco']);
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->where('anagrafica_id', $s->persone['c32']->id)->update(['nome' => 'D\'Amico Nicolò']);
    expect(array_column($cerca('De Luca')->json(), 'nome'))->toBe(['De Luca Marco'])
        ->and(array_column($cerca('marco de luca')->json(), 'nome'))->toBe(['De Luca Marco'])
        ->and(array_column($cerca('Luca')->json(), 'nome'))->toBe(['De Luca Marco', 'Ferri Luca'])
        ->and(array_column($cerca('d\'amico')->json(), 'nome'))->toBe(['D\'Amico Nicolò'])
        ->and(array_column($cerca('nicolo')->json(), 'nome'))->toBe(['D\'Amico Nicolò']);

    // Un'assemblea che non vede: 404, anche per la ricerca.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    $cerca('Gal')->assertNotFound();
});

it('il mio avviso è il mio: il PDF del mio invio, mai quello degli altri', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');
    $senza = pasCondomino($s, 'bianchi');
    pasAvviso($s, $a, 'rita', 'AVVISO-DI-RITA');
    pasAvviso($s, $a, 'gallo', 'AVVISO-DI-GALLO');

    $mio = $this->actingAs($rita)->get(route('user.assemblee.avviso', $a->id))->assertOk();
    expect($mio->streamedContent())->toBe('AVVISO-DI-RITA')
        ->and($this->actingAs($gallo)->get(route('user.assemblee.avviso', $a->id))->streamedContent())->toBe('AVVISO-DI-GALLO');
    // Chi non ha il suo avviso (il file non c'è) non ne riceve un altro: 404; e la pagina non ha il collegamento.
    $this->actingAs($senza)->get(route('user.assemblee.avviso', $a->id))->assertNotFound();
    // La delega da firmare non dipende dall'avviso: si fa dalla convocazione (decisione 1541), quindi anche chi non ha il file può firmarla a mano.
    expect(pasPagina($this, $senza, $a)['convocazione']['avviso_url'])->toBeNull()->and(pasPagina($this, $senza, $a)['delega']['firme'])->toBe(['accesso', 'mano']);
    // Un'assemblea che non vede: 404 su tutti i file.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    foreach (['assemblee.avviso', 'assemblee.delega.file', 'assemblee.verbale'] as $rotta) {
        $this->actingAs($rita)->get(route('user.' . $rotta, $a->id))->assertNotFound();
    }
});

/** La sala del 15/12 chiusa e il verbale n. 42 registrato (di serie non pubblicato nel portale). @return array{0: Beta51Scenario, 1: Assemblea, 2: VerbaleDellAssemblea} */
function pasVerbale(TestCase $t, bool $pubblica): array
{
    [$s, $a] = VerbaleDiViaRoma12::salaChiusa($t);
    $verbale = VerbaleDiViaRoma12::genera($t, $s, $a);
    VerbaleDiViaRoma12::registra($t, $s, $verbale)->assertSessionHasNoErrors();
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    if ($pubblica) {
        $verbale->refresh()->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    }
    ConvocazioneDiViaRoma12::oggi('2026-12-16 10:00');

    return [$s, $a->refresh(), $verbale->refresh()];
}

it('il verbale, le delibere e «Come c\'eri» ci sono solo con la copia pubblicata nel portale', function () {
    [$s, $a, $verbale] = pasVerbale($this, false);
    $rita = pasCondomino($s, 'rita');

    // Registrato ma non pubblicato: tenuta, senza verbale, senza delibere, senza «Tu»; il file è un 404.
    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['stato'])->toBe('tenuta')->and($pagina['verbale'])->toBeNull()->and($pagina['delibere'])->toBeNull()->and($pagina['come_c_eri'])->toBeNull()
        ->and($pagina['tu'])->toBeNull()
        ->and(array_column($pagina['passi'], 'fatto'))->toBe([true, true, false]);
    $this->actingAs($rita)->get(route('user.assemblee.verbale', $a->id))->assertNotFound();
    $this->actingAs($rita)->get(route('user.assemblee.verbale', ['assemblea' => $a->id, 'come' => 'pdf']))->assertNotFound();

    // Lo studio lo pubblica: chiusa.
    $verbale->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['stato'])->toBe('chiusa')->and($pagina['passi'])->toBe([
        ['chiave' => 'convocata', 'giorno' => '2026-12-05', 'fatto' => true],
        ['chiave' => 'svolta', 'giorno' => '2026-12-15', 'fatto' => true],
        ['chiave' => 'verbale', 'giorno' => '2026-12-15', 'fatto' => true],
    ])
        ->and($pagina['verbale'])->toMatchArray(['registrato_il' => '2026-12-15', 'numero' => '42',
            'apri_url' => route('user.assemblee.verbale', ['assemblea' => $a->id, 'come' => 'pdf']),
            'scarica_url' => route('user.assemblee.verbale', ['assemblea' => $a->id, 'come' => 'scarica'])])
        ->and($pagina['verbale']['impronta'])->toMatch('/^[0-9a-f]{4}…[0-9a-f]{4}$/')
        ->and($pagina['tu'])->toBe(['come' => 'in_sala', 'delegato' => null, 'dalle' => '18:45'])
        ->and($pagina['delega'])->toBeNull()
        ->and($pagina['documenti_url'])->toBeNull()->and($pagina['calendario_url'])->toBeNull()->and($pagina['idea'])->toBeNull()->and($pagina['presenti'])->toBeNull()
        ->and($pagina['seguito'])->toBe([]);
    expect(pasElenco($this, $rita, ['filtro' => 'chiuse'])['anni'][0]['assemblee'][0])->toMatchArray(['stato' => 'chiusa', 'tenuta_in' => 'seconda', 'prima_deserta' => true,
        'punti' => 6, 'tu' => ['come' => 'in_sala', 'delegato' => null, 'dalle' => '18:45']]);

    // La copia: da scaricare com'è, o come PDF da leggere nel browser.
    $this->actingAs($rita)->get($pagina['verbale']['scarica_url'])->assertOk();
    $pdf = $this->actingAs($rita)->get($pagina['verbale']['apri_url'])->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->headers->get('Content-Disposition'))->toContain('inline');
    // Un'assemblea che non vede: nessuna copia.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    $this->actingAs($rita)->get($pagina['verbale']['scarica_url'])->assertNotFound();
});

it('le delibere e come c\'eri, dal verbale: l\'esito del punto, il voto suo, assente ai punti in cui non c\'era; vale la sua presenza se è entrata anche con la delega', function () {
    [$s, $a] = pasVerbale($this, true);
    $rita = pasCondomino($s, 'rita');
    $bianchi = pasCondomino($s, 'bianchi');

    $pagina = pasPagina($this, $rita, $a);
    $delibere = collect($pagina['delibere'])->keyBy('numero');
    expect($delibere->keys()->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($delibere[1])->toMatchArray(['titolo' => 'Il rendiconto', 'esito' => 'approvata', 'voto' => 'contrario', 'per_delega' => false, 'assente' => false,
            'nota' => null, 'segnalazione' => null])
        ->and($delibere[2]['voto'])->toBe('favorevole')
        ->and($delibere[6]['esito'])->toBe('senza_voto')->and($delibere[6]['voto'])->toBeNull()->and($delibere[6]['assente'])->toBeFalse()
        ->and($pagina['come_c_eri'])->toBe(['presenza' => 'in_sala', 'dalle' => '18:45', 'delegato' => null, 'punti_votati' => 5, 'punti_presente' => 5]);

    // Bianchi Anna è entrata alle 19:20: assente ai punti 1 e 2.
    $anna = pasPagina($this, $bianchi, $a);
    $punti = collect($anna['delibere'])->keyBy('numero');
    expect($punti[1]['assente'])->toBeTrue()->and($punti[1]['voto'])->toBeNull()->and($punti[2]['assente'])->toBeTrue()->and($punti[3]['voto'])->toBe('favorevole')
        ->and($anna['come_c_eri']['punti_presente'])->toBe(3)->and($anna['come_c_eri']['punti_votati'])->toBe(5);

    // Rita ha dato una delega a Gallo e poi è venuta in sala: vale la sua presenza, non «per delega» (la scheda dello studio dice altro, e non cambia).
    DelegaDellAssemblea::create(['assemblea_id' => $a->id, 'delegante_anagrafica_id' => $s->persone['rita']->id, 'delegante_nome' => 'Colombo Rita',
        'delegato_anagrafica_id' => $s->persone['gallo']->id, 'delegato_nome' => 'Gallo Enzo', 'arrivata_come' => 'portale', 'stato' => 'valida',
        'unita' => [], 'ricevuta_il' => '2026-11-26', 'created_by' => $rita->id]);
    expect(pasPagina($this, $rita, $a)['tu'])->toMatchArray(['come' => 'in_sala', 'dalle' => '18:45']);
    $scheda = collect(\App\Services\Assemblee\AssembleeDellaPersona::perLaScheda($s->persone['rita'], $s->admin))->firstWhere('id', $a->id);
    expect($scheda['in_sala'])->toBe('Per delega a Gallo Enzo');

    // Condomino 40 non era in sala (nessuna presenza) e ha una delega valida: «per delega».
    $c40 = pasCondomino($s, 'c40');
    DelegaDellAssemblea::create(['assemblea_id' => $a->id, 'delegante_anagrafica_id' => $s->persone['c40']->id, 'delegante_nome' => 'Condomino 40',
        'delegato_anagrafica_id' => $s->persone['gallo']->id, 'delegato_nome' => 'Gallo Enzo', 'arrivata_come' => 'portale', 'stato' => 'valida',
        'unita' => [], 'ricevuta_il' => '2026-11-26', 'created_by' => $c40->id]);
    expect(pasPagina($this, $c40, $a)['tu'])->toBe(['come' => 'per_delega', 'delegato' => 'Gallo Enzo', 'dalle' => null]);
    expect(pasPagina($this, $c40, $a)['come_c_eri'])->toMatchArray(['presenza' => 'per_delega', 'delegato' => 'Gallo Enzo']);
    // Condomino 41 non c'era e non ha delegato: assente.
    $c41 = pasCondomino($s, 'c41');
    expect(pasPagina($this, $c41, $a)['tu'])->toBe(['come' => 'assente', 'delegato' => null, 'dalle' => null]);
});

it('il menu e la Casa: le assemblee in arrivo del palazzo scelto; la prossima ha le sue frasi e la sua delega', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');

    $casa = pasProps($this, $rita, route('user.dashboard'));
    expect($casa['conteggi']['assemblee'])->toBe(1)
        ->and($casa['prossima_assemblea'])->toMatchArray([
            'tipo' => 'Assemblea ordinaria', 'giorno' => '15', 'mese' => 'DIC', 'settimana' => 'mar',
            'dettaglio' => 'Seconda convocazione alle 18:30 · Sala condominiale, Via Roma 12',
            'convocazione' => 'Convocazione per raccomandata del 05/12', 'punti' => '6 punti', 'giorni_mancanti' => 19, 'quando' => 'martedì 15/12',
            'delega' => 'non_data', 'delega_delegato' => null,
            'href' => route('user.assemblee.show', $a->id), 'delega_href' => route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]),
        ])
        ->and(array_column($casa['prossima_assemblea']['punti_anteprima'], 'numero'))->toBe([1, 2, 3, 4, 5, 6])
        // Tutti i punti, con «riservato» per il cassetto di «+ altri N punti» (decisione 1543).
        ->and(collect($casa['prossima_assemblea']['punti_anteprima'])->every(fn (array $p) => array_keys($p) === ['numero', 'titolo', 'riservato'] && is_bool($p['riservato'])))->toBeTrue()
        ->and(collect($casa['da_fare'])->firstWhere('tipo', 'delega'))->toBeNull();

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id]);
    $casa = pasProps($this, $rita, route('user.dashboard'));
    expect($casa['prossima_assemblea'])->toMatchArray(['delega' => 'data', 'delega_delegato' => 'Gallo Enzo']);

    // Spenta nel portale: nessuna prossima assemblea, nessun numero.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    $casa = pasProps($this, $rita, route('user.dashboard'));
    expect($casa['prossima_assemblea'])->toBeNull()->and($casa['conteggi']['assemblee'])->toBe(0);
    // Passata: non è più in arrivo.
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    ConvocazioneDiViaRoma12::oggi('2026-12-16 10:00');
    expect(pasProps($this, $rita, route('user.dashboard'))['prossima_assemblea'])->toBeNull();
});

it('il numero del menu è del palazzo scelto, con più palazzi', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $altro = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $s->persone['rita']->condomini()->attach($altro->id);
    $rita = $rita->fresh();

    expect(pasProps($this, $rita, route('user.assemblee.index', ['condominio' => $s->c->id]))['conteggi']['assemblee'])->toBe(1)
        ->and(pasProps($this, $rita, route('user.assemblee.index', ['condominio' => $altro->id]))['conteggi']['assemblee'])->toBe(0)
        ->and(pasProps($this, $rita, route('user.assemblee.index', ['condominio' => $altro->id]))['numeri']['tutte'])->toBe(0);
});

it('un\'assemblea a mano, mai convocata, non c\'è: senza convocati non si vede', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->delete();

    expect(pasElenco($this, $rita)['numeri']['tutte'])->toBe(0);
    $this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->assertNotFound();
});

it('la pagina della segnalazione ha l\'indirizzo dell\'assemblea solo se la persona la vede', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $segnalazione = \App\Models\Segnalazione::create(['subject' => 'Il portone non si chiude', 'description' => 'Il portone resta aperto.', 'stato' => 'aperta',
        'priority' => 'media', 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        'commenti_moderati' => false, 'created_by' => $rita->id, 'condominio_id' => $s->c->id]);
    $punto = $a->punti()->where('numero', 4)->first();
    \App\Models\Assemblee\OggettoDelPunto::create(['punto_id' => $punto->id, 'oggetto_tipo' => 'segnalazione', 'oggetto_id' => $segnalazione->id, 'ruolo' => 'parla_di']);

    $tappa = fn () => collect(pasProps($this, $rita, route('user.segnalazioni.show', $segnalazione->id))['segnalazione']['tappe'] ?? [])->firstWhere('tipo', 'portata_in_assemblea');
    expect($tappa()['assemblea'])->toBe(['tipo' => 'ordinaria', 'giorno' => '2026-12-15', 'href' => route('user.assemblee.show', $a->id)]);
    // Spenta nel portale: la tappa resta, senza indirizzo.
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    expect($tappa())->not->toBeNull()->and($tappa()['assemblea'])->toBeNull();
});

it('le delegate dal portale hanno il freno: dieci gesti al minuto, poi 429', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $stati = [];
    for ($i = 0; $i < 11; $i++) {
        $stati[] = pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['rita']->id])->getStatusCode();
    }
    expect(array_slice($stati, 0, 10))->each->toBe(302)->and($stati[10])->toBe(429);
});

// ── Le correzioni della tappa 15 ───────────────────────────────────────────────────────────────────────

it('scritto a mano, il nome di un convocato è quel condòmino: la delega va alla sua anagrafica e conta nel quinto, nei due ordini; due omonimi si scelgono dall\'elenco', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    [$s, $a] = pasScena($this);
    $rossi = $s->persone['rossi'];
    foreach (['c31', 'c32', 'c33', 'c34', 'c35'] as $chi) {
        pasDelega($this, pasCondomino($s, $chi), $a, ['a_chi' => 'condomino', 'condomino_id' => $rossi->id])->assertSessionHasNoErrors();
    }

    // La sesta a Rossi Mario, scritta a mano: nasce rifiutata come quella scelta dall'elenco, ed è all'anagrafica di Rossi.
    $c36 = pasCondomino($s, 'c36');
    pasDelega($this, $c36, $a, ['a_chi' => 'altra', 'nome' => 'Mario', 'cognome' => 'Rossi'])->assertSessionHasNoErrors();
    $sesta = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($sesta->stato)->toBe(StatoDelega::RIFIUTATA)->and($sesta->delegato_anagrafica_id)->toBe($rossi->id)->and($sesta->delegato_nome)->toBe('Rossi Mario')
        ->and($sesta->dati['richiesta'])->toMatchArray(['a_chi' => 'altra', 'nome' => 'Mario Rossi'])
        ->and(pasPagina($this, $c36, $a)['delega'])->toMatchArray(['stato' => 'non_accettata', 'motivo' => 'quinto']);

    // Al contrario, in minuscolo e con gli spazi in più: è sempre lui.
    $c37 = pasCondomino($s, 'c37');
    pasDelega($this, $c37, $a, ['a_chi' => 'altra', 'nome' => 'rossi', 'cognome' => '  MARIO '])->assertSessionHasNoErrors();
    $settima = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($settima->stato)->toBe(StatoDelega::RIFIUTATA)->and($settima->delegato_anagrafica_id)->toBe($rossi->id)
        ->and(DelegaDellAssemblea::query()->where('delegato_anagrafica_id', $rossi->id)->where('stato', 'valida')->count())->toBe(5);

    // Sotto il quinto la delega scritta a mano è valida, all'anagrafica, e chi la riceve la vede in «Rappresenti anche».
    $rita = pasCondomino($s, 'rita');
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Enzo', 'cognome' => 'Gallo'])->assertSessionHasNoErrors();
    $aGallo = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($aGallo->stato)->toBe(StatoDelega::VALIDA)->and($aGallo->delegato_anagrafica_id)->toBe($s->persone['gallo']->id)
        ->and(array_column(pasPagina($this, pasCondomino($s, 'gallo'), $a)['deleghe_ricevute'], 'id'))->toBe([$aGallo->id]);

    // Due convocati con lo stesso nome: non si indovina, si sceglie dall'elenco.
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->where('anagrafica_id', $s->persone['c38']->id)->update(['nome' => 'Rossi Mario']);
    $prima = DelegaDellAssemblea::query()->count();
    pasDelega($this, pasCondomino($s, 'c39'), $a, ['a_chi' => 'altra', 'nome' => 'Mario', 'cognome' => 'Rossi'])
        ->assertSessionHasErrors(['nome' => __('portale.delega.errori.omonimi')]);
    expect(DelegaDellAssemblea::query()->count())->toBe($prima);

    // Una persona che non è fra i convocati resta un nome scritto.
    pasDelega($this, pasCondomino($s, 'c40'), $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara'])->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->latest('id')->first()->delegato_anagrafica_id)->toBeNull();
});

it('l\'amministratore si riconosce con il nome nei due ordini, anche fra i convocati scelti dall\'elenco', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $s->admin->forceFill(['name' => 'Andrea Costa'])->saveQuietly();
    $s->admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => Role::AMMINISTRATORE->value, 'guard_name' => 'web']));
    expect(DelegheDellAssemblea::eLAmministratore('Andrea Costa', null))->toBeTrue()
        ->and(DelegheDellAssemblea::eLAmministratore('Costa Andrea', null))->toBeTrue()
        ->and(DelegheDellAssemblea::eLAmministratore('  costa   ANDRÉA ', null))->toBeTrue()
        ->and(DelegheDellAssemblea::eLAmministratore('Costa Andreina', null))->toBeFalse()
        ->and(DelegheDellAssemblea::eLAmministratore('', null))->toBeFalse();

    // Un convocato «Costa Andrea» (l'amministratore è anche condòmino, senza l'utente collegato): dall'elenco non si sceglie.
    $s->persone['c30']->forceFill(['nome' => 'Costa Andrea'])->saveQuietly();
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    pasDelega($this, pasCondomino($s, 'rita'), $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])
        ->assertSessionHasErrors(['condomino_id' => __('portale.delega.errori.amministratore')]);
    expect(DelegaDellAssemblea::query()->count())->toBe(0);
});

it('la prima convocazione aperta e andata deserta dopo l\'appello non chiude la delega: la seconda è ancora da tenere', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $prima = SalaDiViaRoma12::seduta($a, 'prima');
    ConvocazioneDiViaRoma12::oggi('2026-12-14 08:45');
    SalaDiViaRoma12::applica($this, $s, $a, SalaDiViaRoma12::gesto('apri', ['seduta_id' => $prima->id, 'presidente' => ['anagrafica_id' => $s->persone['rossi']->id],
        'segretario' => ['nome' => 'L\'amministratore']], '2026-12-14 08:05'));
    SalaDiViaRoma12::applica($this, $s, $a, SalaDiViaRoma12::gesto('entra', ['seduta_id' => $prima->id, 'persona' => ['anagrafica_id' => $s->persone['gallo']->id],
        'come' => 'in_sala'], '2026-12-14 08:10', 0));
    // Con la prima aperta, no.
    expect(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['modificabile' => false, 'chiusa' => 'cominciata']);

    SalaDiViaRoma12::applica($this, $s, $a, SalaDiViaRoma12::gesto('deserta', ['seduta_id' => $prima->id], '2026-12-14 08:40'));
    expect($a->refresh()->stato)->toBe(StatoAssemblea::CONVOCATA)
        ->and(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['modificabile' => true, 'chiusa' => null]);
    $this->actingAs($rita)->getJson(route('user.assemblee.delegabili', ['assemblea' => $a->id, 'cerca' => 'Gallo']))->assertOk();
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->where('stato', 'valida')->count())->toBe(1);
});

it('«Come c\'eri» non conta la prima convocazione deserta: chi era entrato solo lì non era alla riunione', function () {
    [$s, $a] = pasVerbale($this, true);
    $prima = SalaDiViaRoma12::seduta($a, 'prima');
    $prima->forceFill(['aperta_il' => '2026-12-14 07:05:00'])->saveQuietly();
    $entra = fn (string $chi, array $insieme = []) => PresenzaInSala::create(['seduta_id' => $prima->id, 'chiave' => 'anagrafica:' . $s->persone[$chi]->id,
        'anagrafica_id' => $s->persone[$chi]->id, 'nome' => $s->persone[$chi]->nome, 'come' => 'in_sala', 'entrata_il' => '2026-12-14 07:10:00',
        'uscita_il' => '2026-12-14 07:40:00', 'rappresenta' => [], 'insieme' => $insieme === [] ? null : $insieme]);
    $entra('c41');
    $entra('c43', [['anagrafica_id' => $s->persone['c42']->id]]);

    foreach (['c41', 'c42', 'c43'] as $chi) {
        $pagina = pasPagina($this, pasCondomino($s, $chi), $a);
        expect($pagina['tu'], $chi)->toBe(['come' => 'assente', 'delegato' => null, 'dalle' => null])
            ->and($pagina['come_c_eri']['presenza'], $chi)->toBe('assente');
    }
    // Chi era alla seconda resta in sala, con l'ora della seconda.
    expect(pasPagina($this, pasCondomino($s, 'rita'), $a)['tu'])->toBe(['come' => 'in_sala', 'delegato' => null, 'dalle' => '18:45']);
});

it('«Rappresenti anche» dà il file solo delle deleghe date dal portale; con «Decide il presidente» la delega passa per l\'apertura e la decisione', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');

    // Una delega di carta di Rita a Gallo, con la scansione caricata dallo studio: Gallo la vede, il file no.
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.deleghe.store', [$s->c, $a]), ['delegante_anagrafica_id' => $s->persone['rita']->id,
        'delegato' => ['anagrafica_id' => $s->persone['gallo']->id], 'ricevuta_il' => '2026-11-25',
        'scansione' => UploadedFile::fake()->create('carta.pdf', 40, 'application/pdf')])->assertSessionHasNoErrors();
    $carta = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($carta->documento_id)->not->toBeNull()->and($carta->arrivata_come)->not->toBe(ArrivoDellaDelega::PORTALE);
    $ricevute = pasPagina($this, $gallo, $a)['deleghe_ricevute'];
    expect($ricevute)->toHaveCount(1)->and($ricevute[0]['delega_url'])->toBeNull();
    $file = fn (DelegaDellAssemblea $d) => route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]);
    $this->actingAs($gallo)->get($file($carta))->assertNotFound();
    // Rita, che l'ha data, la scarica: è sua.
    $this->actingAs($rita)->get($file($carta))->assertOk();

    // «Decide il presidente»: la sesta a Condomino 30, firmata a mano, resta da decidere.
    $impostazioni = app(AssembleeSettings::class);
    $impostazioni->delega_oltre_il_quinto = AssembleeSettings::DECIDE_IL_PRESIDENTE;
    $impostazioni->save();
    foreach (['c31', 'c32', 'c33', 'c34', 'c35'] as $chi) {
        pasDelega($this, pasCondomino($s, $chi), $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id])->assertSessionHasNoErrors();
    }
    $c36 = pasCondomino($s, 'c36');
    pasDelega($this, $c36, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['c30']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.pdf', 40, 'application/pdf')])->assertSessionHasNoErrors();
    $sesta = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($sesta->stato)->toBe(StatoDelega::VALIDA)->and($sesta->dati['da_decidere'])->toBeTrue()->and($sesta->documento_id)->not->toBeNull();
    $c30 = pasCondomino($s, 'c30');
    expect(array_column(pasPagina($this, $c30, $a)['deleghe_ricevute'], 'id'))->toHaveCount(5)->not->toContain($sesta->id);
    $this->actingAs($c30)->get($file($sesta))->assertNotFound();

    // La sala si apre: la delega passa per l'apertura e resta da decidere; per chi l'ha data è ricevuta, e non si cambia più.
    SalaDiViaRoma12::apriLaSeconda($this, $s, $a);
    expect($sesta->refresh()->stato)->toBe(StatoDelega::VALIDA)->and($sesta->dati['da_decidere'] ?? false)->toBeTrue()
        ->and(pasPagina($this, $c36, $a)['delega'])->toMatchArray(['stato' => 'ricevuta', 'modificabile' => false, 'chiusa' => 'cominciata']);
    $this->actingAs($c30)->get($file($sesta))->assertNotFound();

    // Il presidente l'accetta: da allora è fra quelle che Condomino 30 rappresenta, con il file.
    SalaDiViaRoma12::applica($this, $s, $a, SalaDiViaRoma12::gesto('delega_decidi', ['delega_id' => $sesta->id, 'accetta' => true,
        'motivo' => 'Nessuno si oppone'], '2026-12-15 18:50'));
    $ricevute = collect(pasPagina($this, $c30, $a)['deleghe_ricevute'])->keyBy('id');
    expect($ricevute)->toHaveCount(6)->and($ricevute[$sesta->id]['delega_url'])->toBe($file($sesta));
    $this->actingAs($c30)->get($file($sesta))->assertOk();
});

it('«Scarica la delega» porta l\'identificativo della delega mostrata: la valida a Bianchi, non la rifiutata a Rossi venuta dopo', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    [$s, $a] = pasScena($this);
    $utenti = [];
    foreach (['c31', 'c32', 'c33', 'c34', 'c35'] as $chi) {
        $utenti[$chi] = pasCondomino($s, $chi);
        pasDelega($this, $utenti[$chi], $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['rossi']->id])->assertSessionHasNoErrors();
    }
    $c36 = pasCondomino($s, 'c36');
    pasDelega($this, $c36, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['bianchi']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->createWithContent('a-bianchi.pdf', '%PDF-1.4 delega a Bianchi')])->assertSessionHasNoErrors();
    pasDelega($this, $c36, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['rossi']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->createWithContent('a-rossi.pdf', '%PDF-1.4 delega a Rossi')])->assertSessionHasNoErrors();
    [$aBianchi, $aRossi] = DelegaDellAssemblea::query()->where('delegante_anagrafica_id', $s->persone['c36']->id)->orderBy('id')->get()->all();
    expect($aBianchi->stato)->toBe(StatoDelega::VALIDA)->and($aRossi->stato)->toBe(StatoDelega::RIFIUTATA);

    $delega = pasPagina($this, $c36, $a)['delega'];
    expect($delega)->toMatchArray(['stato' => 'ricevuta', 'delegato' => 'Bianchi Anna',
        'delega_url' => route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $aBianchi->id])]);
    expect($this->actingAs($c36)->get($delega['delega_url'])->assertOk()->streamedContent())->toBe('%PDF-1.4 delega a Bianchi')
        // Senza l'identificativo, la stessa che la pagina mostra.
        ->and($this->actingAs($c36)->get(route('user.assemblee.delega.file', $a->id))->assertOk()->streamedContent())->toBe('%PDF-1.4 delega a Bianchi')
        // La rifiutata è sua, e con il suo identificativo la scarica.
        ->and($this->actingAs($c36)->get(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $aRossi->id]))->assertOk()->streamedContent())
        ->toBe('%PDF-1.4 delega a Rossi');
    // Un altro condòmino non scarica né l'una né l'altra; Rossi, delegato della rifiutata, nemmeno.
    foreach ([$aBianchi, $aRossi] as $d) {
        $this->actingAs($utenti['c31'])->get(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]))->assertNotFound();
    }
    $this->actingAs(pasCondomino($s, 'rossi'))->get(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $aRossi->id]))->assertNotFound();
});

it('«Annulla e riconvoca»: la nuova assemblea tiene «Deleghe dal portale» e, se la vecchia era mostrata ai convocati, è mostrata da adesso', function () {
    [$s, $a] = pasScena($this);
    $a->forceFill(['deleghe_dal_portale' => false])->saveQuietly();
    $riconvoca = fn (Assemblea $x) => $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.riconvoca', [$s->c, $x]), [
        'motivo' => 'Le raccomandate non arrivano in tempo',
        'sedute' => [['convocazione' => 'prima', 'fissata_il' => '2026-12-21 08:00'], ['convocazione' => 'seconda', 'fissata_il' => '2026-12-22 18:30']]]);

    $riconvoca($a)->assertSessionHasNoErrors()->assertRedirect();
    $nuova = Assemblea::query()->where('riconvocata_da_id', $a->id)->firstOrFail();
    expect($nuova->deleghe_dal_portale)->toBeFalse()->and($nuova->nel_portale_dal)->not->toBeNull();

    // Una non mostrata, con le deleghe accese: la nuova uguale.
    $b = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    expect($b->nel_portale_dal)->toBeNull()->and($b->deleghe_dal_portale)->toBeTrue();
    $riconvoca($b)->assertSessionHasNoErrors()->assertRedirect();
    $nuovaB = Assemblea::query()->where('riconvocata_da_id', $b->id)->firstOrFail();
    expect($nuovaB->deleghe_dal_portale)->toBeTrue()->and($nuovaB->nel_portale_dal)->toBeNull();
});

it('l\'impronta della copia viene dalla registrazione, non dal file letto a ogni visita; dopo una sostituzione si calcola una volta per quel file', function () {
    [$s, $a, $verbale] = pasVerbale($this, true);
    $rita = pasCondomino($s, 'rita');
    $corta = fn (string $h) => substr($h, 0, 4) . '…' . substr($h, -4);
    $registrata = RegistroModifica::query()->where('oggetto_tipo', 'verbale')->where('oggetto_id', $verbale->id)->whereNotNull('lotto')->get()
        ->map(fn (RegistroModifica $r) => $r->lotto['copia']['impronta'] ?? null)->filter()->first();
    expect($registrata)->toMatch('/^[0-9a-f]{64}$/')
        ->and(pasPagina($this, $rita, $a)['verbale']['impronta'])->toBe($corta($registrata));

    // Il file sul disco non si rilegge: cambiato sotto, l'impronta resta quella registrata.
    $disco = Storage::disk(app(ArchivioDocumenti::class)->nomeDisco());
    $documento = Documento::query()->findOrFail($verbale->documento_id);
    $disco->put($documento->path, 'un altro contenuto');
    expect(pasPagina($this, $rita, $a)['verbale']['impronta'])->toBe($corta($registrata));

    // «Sostituisci la copia»: il file nuovo ha la sua impronta, calcolata alla prima visita e tenuta per quel file.
    app(VersioniDeiDocumenti::class)->sostituisci($documento, UploadedFile::fake()->createWithContent('nuova.pdf', '%PDF-1.4 la copia nuova'));
    $documento->refresh();
    $nuova = hash('sha256', '%PDF-1.4 la copia nuova');
    expect(pasPagina($this, $rita, $a)['verbale']['impronta'])->toBe($corta($nuova))
        ->and(Cache::get('portale.verbale.impronta.' . $documento->id . '.' . sha1((string) $documento->path)))->toBe($nuova);
    $disco->put($documento->path, 'cambiato ancora');
    expect(pasPagina($this, $rita, $a)['verbale']['impronta'])->toBe($corta($nuova));
});

it('una delega per un\'assemblea che non vede è un 404 prima di guardare i campi', function () {
    [$s, $a] = pasScena($this, ['gallo']);
    // Gallo non è fra i convocati: 404 anche con il corpo vuoto, non gli errori dei campi.
    $this->actingAs(pasCondomino($s, 'gallo'))->post(route('user.assemblee.delega.store', $a->id), [])->assertNotFound();
    $rita = pasCondomino($s, 'rita');
    $this->actingAs($rita)->post(route('user.assemblee.delega.store', $a->id), [])->assertSessionHasErrors(['a_chi']);
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    $this->actingAs($rita)->post(route('user.assemblee.delega.store', $a->id), ['a_chi' => 'nessuno'])->assertNotFound();
});

it('la sala che si apre mentre arriva la delega o la revoca: il controllo si rifà con l\'assemblea bloccata, e non passa', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    // Fra il primo controllo e la scrittura, un'altra richiesta apre la sala: la si apre all'inizio della transazione del metodo indicato.
    $bersaglio = null;
    $aperta = false;
    Event::listen(TransactionBeginning::class, function () use (&$bersaglio, &$aperta, $a) {
        if ($bersaglio === null || ! collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
            ->contains(fn (array $f) => ($f['class'] ?? null) === $bersaglio[0] && ($f['function'] ?? null) === $bersaglio[1])) {
            return;
        }
        $bersaglio = null;
        $aperta = true;
        SalaDiViaRoma12::seduta($a)->forceFill(['aperta_il' => now()])->saveQuietly();
        Assemblea::query()->whereKey($a->id)->update(['stato' => StatoAssemblea::IN_CORSO->value]);
    });

    $bersaglio = [DelegheDellAssemblea::class, 'dalPortale'];
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])
        ->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    expect($aperta)->toBeTrue()->and(DelegaDellAssemblea::query()->count())->toBe(0);

    // Senza la sala che si apre (la sua scrittura è tornata indietro con la richiesta) la delega passa; la revoca invece incontra la sala.
    expect($a->refresh()->stato)->toBe(StatoAssemblea::CONVOCATA);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $aperta = false;
    $bersaglio = [AssembleeDelPortale::class, 'revoca'];
    $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))
        ->assertSessionHasErrors(['delega' => __('portale.delega.errori.chiusa')]);
    expect($aperta)->toBeTrue()->and(DelegaDellAssemblea::query()->firstOrFail()->stato)->toBe(StatoDelega::VALIDA);
});

it('una delibera annullata o revocata dopo non mostra più l\'esito di allora; il voto resta, e i punti votati non cambiano', function () {
    [$s, $a] = pasVerbale($this, true);
    $rita = pasCondomino($s, 'rita');
    $delDelPunto = fn (int $numero) => Delibera::query()->where('assemblea_id', $a->id)->whereHas('punto', fn ($q) => $q->where('numero', $numero));
    $delDelPunto(1)->update(['annullata_il' => '2027-02-10', 'annullata_nota' => 'Sentenza del tribunale']);
    $delDelPunto(2)->update(['revocata_il' => '2027-03-01']);

    $pagina = pasPagina($this, $rita, $a);
    $delibere = collect($pagina['delibere'])->keyBy('numero');
    expect($delibere[1])->toMatchArray(['esito' => 'annullata', 'voto' => 'contrario'])
        ->and($delibere[2])->toMatchArray(['esito' => 'revocata', 'voto' => 'favorevole'])
        ->and($delibere[3]['esito'])->toBe('approvata')
        ->and($pagina['come_c_eri'])->toMatchArray(['punti_votati' => 5, 'punti_presente' => 5]);
});

it('chi è convocato solo per alcuni punti: niente copia intera del verbale, la frase per chiederla allo studio; le delibere e «Come c\'eri» dei suoi punti', function () {
    [$s, $a] = pasVerbale($this, true);
    $rita = pasCondomino($s, 'rita');
    ConvocatoDellAssemblea::query()->where('assemblea_id', $a->id)->where('anagrafica_id', $s->persone['rita']->id)->update(['punti' => [1, 2]]);

    $pagina = pasPagina($this, $rita, $a);
    expect($pagina['verbale'])->toMatchArray(['numero' => '42', 'per_alcuni_punti' => true, 'apri_url' => null, 'scarica_url' => null])
        ->and(array_column($pagina['delibere'], 'numero'))->toBe([1, 2])
        ->and($pagina['come_c_eri'])->toMatchArray(['presenza' => 'in_sala', 'punti_votati' => 2, 'punti_presente' => 2]);
    foreach ([[], ['come' => 'pdf'], ['come' => 'scarica']] as $come) {
        $this->actingAs($rita)->get(route('user.assemblee.verbale', ['assemblea' => $a->id] + $come))->assertNotFound();
    }

    // Convocato per tutti i punti: la copia c'è.
    $gallo = pasCondomino($s, 'gallo');
    $suo = pasPagina($this, $gallo, $a)['verbale'];
    expect($suo['per_alcuni_punti'])->toBeFalse();
    $this->actingAs($gallo)->get($suo['scarica_url'])->assertOk();
});

it('la delega con il file che non si registra non lascia il file sul disco; un condòmino di un altro palazzo non si sceglie', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $disco = Storage::disk(app(ArchivioDocumenti::class)->nomeDisco());
    $file = $disco->allFiles();
    $documenti = Documento::query()->count();
    DelegaDellAssemblea::updating(function (DelegaDellAssemblea $d) {
        if ($d->isDirty('documento_id')) {
            throw new RuntimeException('La scrittura si è fermata a metà.');
        }
    });
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.pdf', 40, 'application/pdf')])->assertStatus(500);
    expect($disco->allFiles())->toBe($file)->and(DelegaDellAssemblea::query()->count())->toBe(0)->and(Documento::query()->count())->toBe($documenti);

    // Un'anagrafica che esiste, ma di un altro palazzo: come una che non c'è.
    $altrove = Anagrafica::factory()->create(['nome' => 'Esposito Luigi']);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $altrove->id])->assertSessionHasErrors(['condomino_id' => __('portale.delega.errori.condomino')]);
    expect(DelegaDellAssemblea::query()->count())->toBe(0);
});

it('i testi del server nella lingua scelta: i giorni, la riga della Casa, il luogo in videoconferenza, i messaggi della delega', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $lingua = app(GeneralSettings::class);
    $lingua->language = 'en';
    $lingua->save();

    $casa = pasProps($this, $rita, route('user.dashboard'));
    expect($casa['prossima_assemblea'])->toMatchArray(['settimana' => 'Tue', 'dettaglio' => 'Second call at 18:30 · Sala condominiale, Via Roma 12']);
    $riga = pasElenco($this, $rita)['in_arrivo'][0];
    expect($riga['prima']['settimana'])->toBe('Monday')->and($riga['seconda']['settimana'])->toBe('Tuesday');

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])
        ->assertSessionHas('message.message', 'The proxy has been sent to the office.');
    $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))
        ->assertSessionHas('message.message', 'The proxy has been revoked.');

    $a->forceFill(['modalita' => \App\Enums\Assemblee\ModalitaAssemblea::VIDEOCONFERENZA->value])->saveQuietly();
    expect(pasElenco($this, $rita)['in_arrivo'][0]['luogo'])->toBe('by videoconference');

    // In italiano, le stesse frasi di prima.
    $lingua->language = 'it';
    $lingua->save();
    expect(pasElenco($this, $rita)['in_arrivo'][0]['luogo'])->toBe('in videoconferenza');
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])
        ->assertSessionHas('message.message', 'La delega è stata mandata allo studio.');
});

/*
 * La delega in PDF e le email (decisione 1541): la firma con l'accesso ha il suo PDF, conservato fra i documenti dell'assemblea nello stesso gesto; la delega
 * parte per email al delegato (all'account, o all'anagrafica; per un'altra persona solo se si scrive l'email) e sempre allo studio; chi la riceve la scarica;
 * lo studio può volere solo la firma a mano; la ricerca trova i convocati, anche quelli a cui la lettera non è ancora partita, e nessun altro.
 */

/** L'email partita a un indirizzo (non a un utente): la notifica, il suo destinatario e il tipo. */
function pasEmailA(string $indirizzo, string $tipo): void
{
    Notification::assertSentOnDemand(DelegaDalPortaleNotification::class,
        fn ($n, $canali, $chi) => ($chi->routes['mail'] ?? null) === $indirizzo && $n->per === DelegaDalPortaleNotification::AL_DELEGATO && $n->tipo === $tipo);
}

it('con l\'accesso: il PDF è un documento dell\'assemblea, non pubblicato; l\'email al delegato (all\'account) e allo studio, con la delega allegata', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'email' => 'non-conta@example.com'])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    $doc = Documento::query()->findOrFail($d->documento_id);
    $archivio = app(ArchivioDocumenti::class);
    expect((bool) $doc->is_published)->toBeFalse()->and($doc->name)->toBe('Delega di Colombo Rita a Gallo Enzo')->and($doc->mime_type)->toBe('application/pdf')
        ->and(substr((string) Storage::disk($archivio->nomeDisco())->get($doc->path), 0, 5))->toBe('%PDF-')
        // Gallo ha l'account: l'email va lì, non all'anagrafica; l'email scritta vale solo per un'altra persona.
        ->and($d->dati['email_al_delegato'])->toBe('gallo@example.com');

    pasEmailA('gallo@example.com', DelegaDalPortaleNotification::DATA);
    Notification::assertSentOnDemand(DelegaDalPortaleNotification::class, fn ($n) => $n->pagina === route('user.assemblee.show', $a->id));
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class,
        fn ($n) => $n->per === DelegaDalPortaleNotification::ALLO_STUDIO && $n->tipo === DelegaDalPortaleNotification::DATA
            && $n->pagina === route('admin.gestionale.assemblee.show', [$s->c->id, $a->id]));
    Notification::assertNotSentTo($rita, DelegaDalPortaleNotification::class);

    // La lettera: chi, a chi, l'allegato in PDF; allo studio anche che al delegato è partita l'email.
    $alDelegato = (new DelegaDalPortaleNotification($d, DelegaDalPortaleNotification::AL_DELEGATO))->toMail(new AnonymousNotifiable());
    expect(implode(' ', $alDelegato->introLines))->toContain('Colombo Rita')
        ->and($alDelegato->rawAttachments)->toHaveCount(1)->and(substr($alDelegato->rawAttachments[0]['data'], 0, 5))->toBe('%PDF-')
        ->and($alDelegato->rawAttachments[0]['name'])->toStartWith('delega-');
    $alloStudio = (new DelegaDalPortaleNotification($d, DelegaDalPortaleNotification::ALLO_STUDIO))->toMail($s->admin);
    expect(implode(' ', $alloStudio->introLines))->toContain('Colombo Rita')->toContain('Gallo Enzo')->and($alloStudio->rawAttachments)->toHaveCount(1);
});

it('cambiata: chi l\'aveva riceve «revocata», il nuovo delegato la delega; revocata dal portale: il delegato e lo studio lo sanno, senza allegato', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $prima = DelegaDellAssemblea::query()->firstOrFail();
    $galloEmail = (string) $s->persone['gallo']->email;
    expect($prima->dati['email_al_delegato'])->toBe($galloEmail);

    Notification::fake();
    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara', 'email' => ' giulia@example.com '])->assertSessionHasNoErrors();
    $dopo = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($prima->refresh()->stato)->toBe(StatoDelega::REVOCATA)->and($prima->documento_id)->not->toBeNull()
        ->and($dopo->dati['email_al_delegato'])->toBe('giulia@example.com');
    pasEmailA($galloEmail, DelegaDalPortaleNotification::REVOCATA);
    pasEmailA('giulia@example.com', DelegaDalPortaleNotification::DATA);
    // Giulia non ha il portale: l'email non ha il pulsante della pagina.
    Notification::assertSentOnDemand(DelegaDalPortaleNotification::class, fn ($n, $c, $chi) => $chi->routes['mail'] === 'giulia@example.com' && $n->pagina === null);

    Notification::fake();
    $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))->assertSessionHasNoErrors();
    pasEmailA('giulia@example.com', DelegaDalPortaleNotification::REVOCATA);
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class,
        fn ($n) => $n->per === DelegaDalPortaleNotification::ALLO_STUDIO && $n->tipo === DelegaDalPortaleNotification::REVOCATA);
    $lettera = (new DelegaDalPortaleNotification($dopo->refresh(), DelegaDalPortaleNotification::AL_DELEGATO, DelegaDalPortaleNotification::REVOCATA))
        ->toMail(new AnonymousNotifiable());
    expect($lettera->rawAttachments)->toBe([]);
});

it('a un\'altra persona: l\'email è facoltativa; senza, la delega va solo allo studio; scritta male, l\'errore sul campo e niente delega', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');

    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara', 'email' => 'giulia-at-example'])->assertSessionHasErrors('email');
    expect(DelegaDellAssemblea::query()->count())->toBe(0);
    Notification::assertNothingSent();

    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara'])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    expect($d->dati['email_al_delegato'])->toBeNull()->and(pasPagina($this, $rita, $a)['delega']['email_al_delegato'])->toBeFalse();
    Notification::assertSentOnDemandTimes(DelegaDalPortaleNotification::class, 0);
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class, fn ($n) => $n->per === DelegaDalPortaleNotification::ALLO_STUDIO);
});

it('«Solo firmate a mano»: la pagina offre solo la firma a mano, la firma con l\'accesso non passa; a mano sì, con il file conservato', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $a->forceFill(['deleghe_solo_a_mano' => true])->saveQuietly();

    expect(pasPagina($this, $rita, $a)['delega']['firme'])->toBe(['mano']);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])
        ->assertSessionHasErrors(['firma' => __('portale.delega.errori.solo_a_mano')]);
    expect(DelegaDellAssemblea::query()->count())->toBe(0);

    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'firma' => 'mano',
        'file' => UploadedFile::fake()->create('delega.pdf', 120, 'application/pdf')])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    expect($d->dati['firma'])->toBe('mano')->and($d->documento_id)->not->toBeNull()->and($d->dati)->not->toHaveKey('accesso');
});

it('la ricerca trova solo i convocati: un inquilino del palazzo, che convocato non è, non c\'è e non si sceglie; si dà con «Un\'altra persona»', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $inquilino = Anagrafica::forceCreate(['nome' => 'Allegretti Danilo', 'email' => 'allegretti@example.com', 'indirizzo' => 'Via Roma 12', 'codice_fiscale' => 'LLGDNL80A01H501U']);
    $inquilino->condomini()->syncWithoutDetaching([$s->c->id]);

    expect($this->actingAs($rita)->getJson(route('user.assemblee.delegabili', ['assemblea' => $a->id, 'cerca' => 'Allegretti']))->assertOk()->json())->toBe([]);
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $inquilino->id])->assertSessionHasErrors('condomino_id');
    expect(DelegaDellAssemblea::query()->count())->toBe(0);

    pasDelega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Danilo', 'cognome' => 'Allegretti', 'email' => 'allegretti@example.com'])->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->firstOrFail()->delegato_nome)->toBe('Danilo Allegretti');
    pasEmailA('allegretti@example.com', DelegaDalPortaleNotification::DATA);
});

it('«Scarica da firmare»: la delega intestata, una pagina, per chi è convocato e finché la delega si dà dal portale; poi 404 e niente collegamento', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $url = route('user.assemblee.delega.modulo', $a->id);

    $r = $this->actingAs($rita)->get($url)->assertOk();
    expect((string) $r->headers->get('Content-Type'))->toContain('application/pdf')->and(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-');

    // Un inquilino di Via Roma 12, con il suo accesso, che non è fra i convocati: 404.
    $inquilino = Anagrafica::forceCreate(['nome' => 'Allegretti Danilo', 'email' => 'allegretti@example.com', 'indirizzo' => 'Via Roma 12', 'codice_fiscale' => 'LLGDNL80A01H501U']);
    $inquilino->condomini()->syncWithoutDetaching([$s->c->id]);
    $estraneo = User::factory()->create(['name' => 'Allegretti Danilo', 'email' => 'allegretti@example.com', 'email_verified_at' => now()]);
    $estraneo->assignRole(Role::UTENTE->value);
    $inquilino->forceFill(['user_id' => $estraneo->id])->saveQuietly();
    $this->actingAs($estraneo)->get($url)->assertNotFound();

    // Lo studio spegne le deleghe dal portale: niente modulo (e la card della delega non c'è).
    $a->forceFill(['deleghe_dal_portale' => false])->saveQuietly();
    $this->actingAs($rita)->get($url)->assertNotFound();
    // Riaccese, ma il giorno dell'assemblea è passato: la delega non si dà più, niente modulo e niente collegamento.
    $a->forceFill(['deleghe_dal_portale' => true])->saveQuietly();
    Carbon::setTestNow('2026-12-16 10:00');
    $this->actingAs($rita)->get($url)->assertNotFound();
    expect(pasPagina($this, $rita, $a)['delega'])->toMatchArray(['modificabile' => false, 'modulo_url' => null]);
});

it('una delega con l\'accesso nata prima del PDF: si scarica lo stesso, fatto adesso, da chi l\'ha data, dal delegato e dallo studio; un terzo no', function () {
    [$s, $a] = pasScena($this);
    $rita = pasCondomino($s, 'rita');
    $gallo = pasCondomino($s, 'gallo');
    pasDelega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    $d->forceFill(['documento_id' => null])->saveQuietly();

    $url = pasPagina($this, $rita, $a)['delega']['delega_url'];
    expect($url)->toBe(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]));
    foreach ([$rita, $gallo] as $chi) {
        expect(substr((string) $this->actingAs($chi)->get($url)->assertOk()->getContent(), 0, 5))->toBe('%PDF-');
    }
    $studio = $this->actingAs($s->admin)->get(route('admin.gestionale.assemblee.deleghe.scansione', [$s->c, $a, $d]))->assertOk();
    expect(substr((string) $studio->getContent(), 0, 5))->toBe('%PDF-');

    $terzo = pasCondomino($s, 'c30');
    $this->actingAs($terzo)->get($url)->assertNotFound();
});

it('ogni mezzo della convocazione ha la sua riga corta nella Casa, in quattro lingue (decisione 1543)', function () {
    foreach (\App\Enums\Assemblee\MezzoConvocazione::cases() as $mezzo) {
        foreach (['it', 'en', 'es', 'pt'] as $lingua) {
            $chiave = 'portale.casa.assemblea.convocazione_per.' . $mezzo->value;
            $testo = __($chiave, ['giorno' => '05/12'], $lingua);
            expect($testo)->not->toBe($chiave, "{$chiave} manca in {$lingua}")->and($testo)->toContain('05/12');
        }
    }
    expect(__('portale.casa.assemblea.convocazione_per.raccomandata', ['giorno' => '05/12'], 'it'))->toBe('Convocazione per raccomandata del 05/12')
        ->and(__('portale.casa.assemblea.convocazione_per.a_mano', ['giorno' => '05/12'], 'it'))->toBe('Convocazione consegnata a mano il 05/12');
});

it('tappa 16: il vuoto delle assemblee dice «il tuo condominio», come la bacheca, l\'agenda e i documenti; senza palazzo non scrive «del che», in nessuna lingua', function () {
    $testi = [];
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        // Per chi non ha palazzo (Teresa della prova remota) il nome è vuoto.
        $testi[$lingua] = __('portale.assemblee.vuoti.tutte_testo', ['palazzo' => ''], $lingua);
    }

    expect(array_filter($testi, fn (string $t) => $t === 'portale.assemblee.vuoti.tutte_testo' || str_contains($t, ':palazzo') || str_contains($t, '  ')))->toBe([])
        ->and($testi['it'])->toBe('Le assemblee del tuo condominio che lo studio mostra ai convocati compaiono qui.')
        ->and($testi['en'])->toContain('your building')
        ->and($testi['es'])->toContain('tu edificio')
        ->and($testi['pt'])->toContain('seu edifício');
});

it('tappa 16: «Tutti i 6 punti» nella finestra della delega, «gli» solo davanti a 8 e 11, come «tutti i punti» della pagina; nelle altre lingue l\'articolo non cambia', function () {
    $tutti = fn (int $n, string $lingua = 'it') => trans_choice('portale.delega.finestra.tutti', $n, ['count' => $n], $lingua);

    expect($tutti(1))->toBe('L\'unico punto')
        ->and($tutti(2))->toBe('Tutti i 2 punti')
        ->and($tutti(6))->toBe('Tutti i 6 punti')
        ->and($tutti(8))->toBe('Tutti gli 8 punti')
        ->and($tutti(11))->toBe('Tutti gli 11 punti')
        ->and($tutti(12))->toBe('Tutti i 12 punti')
        ->and($tutti(6, 'en'))->toBe('All 6 items')
        ->and($tutti(6, 'es'))->toBe('Todos los 6 puntos')
        ->and($tutti(6, 'pt'))->toBe('Todos os 6 pontos')
        ->and($tutti(8, 'es'))->toBe('Todos los 8 puntos');
});

it('tappa 16: il testo d\'aiuto della delega e «scegli …» citano il pulsante «A chi» con le parole che si vedono, al telefono e al computer, in quattro lingue', function () {
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach (['altra', 'altra_breve'] as $pulsante) {
            $parole = __("portale.delega.finestra.{$pulsante}", [], $lingua);
            foreach (['aiuto_a_chi', 'nessuno_azione'] as $frase) {
                $testo = __("portale.delega.finestra.{$frase}", ['altra' => $parole], $lingua);
                expect(str_contains($testo, "«{$parole}»"))->toBeTrue("{$lingua} {$frase} con {$pulsante}: {$testo}");
            }
        }
    }
    expect(__('portale.delega.finestra.aiuto_a_chi', ['altra' => __('portale.delega.finestra.altra_breve', [], 'it')], 'it'))
        ->toStartWith('Scrivi almeno tre lettere del nome o del cognome. Con «Altra persona» scrivi nome e cognome:');
});
