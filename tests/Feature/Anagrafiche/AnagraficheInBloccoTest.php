<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco «Anagrafiche» (decisioni 941 e 943), dalla rotta come la pagina:
 *
 * - «Aggiungi a un condominio»: chi non c'è entra, chi c'è resta com'è, i condomini che la persona ha restano; la «Storia» lo scrive;
 * - «Togli da un condominio»: esce solo chi lì non ha unità in corso; chi le ha resta e il messaggio lo dice, giallo;
 * - il permesso della scheda persona per persona, e il perimetro dei condomini di chi guarda;
 * - il CSV: intestazione, BOM, `;`, le celle che un foglio di calcolo leggerebbe come formula con l'apostrofo davanti;
 * - le prop della finestra arrivano solo quando si chiedono (`Inertia::optional`);
 * - «Scrivi una comunicazione» apre la nuova comunicazione con le persone e i loro condomini già scelti.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Services\Anagrafiche\CardElencoAnagrafiche;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-12-03 10:00:00');

    $this->admin = User::factory()->create(['name' => 'Marta Neri', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);

    $this->ada = Anagrafica::query()->create(['nome' => 'Ada Bassi', 'indirizzo' => 'Via Aurora 1', 'codice_fiscale' => 'BSSDAA80A41H501X']);
    $this->bruno = Anagrafica::query()->create(['nome' => 'Bruno Conti', 'indirizzo' => 'Via Aurora 1']);
    $this->carlo = Anagrafica::query()->create(['nome' => 'Carlo Dini', 'indirizzo' => 'Via Platani 9']);
    $this->ada->condomini()->attach($this->aurora->id);
    $this->bruno->condomini()->attach([$this->aurora->id, $this->platani->id]);

    // Ada ha un'unità in corso in Aurora; Bruno lì non ne ha più (finita ieri).
    $interno = Immobile::forceCreate(['condominio_id' => $this->aurora->id, 'codice_immobile' => 'AIB-AUR-1', 'nome' => 'Interno 1', 'descrizione' => '', 'interno' => '1']);
    foreach ([[$this->ada, null], [$this->bruno, '2026-12-02']] as [$persona, $fine]) {
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $persona->id, 'immobile_id' => $interno->id, 'tipologia' => 'proprietario', 'quota' => 50,
            'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => $fine, 'created_at' => now(), 'updated_at' => now()]);
    }
});

function aibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

function aibCondomini(Anagrafica $a): array
{
    return $a->condomini()->orderBy('nome')->pluck('nome')->all();
}

it('«Aggiungi»: chi non c\'è entra, chi c\'è resta com\'è, i condomini che ha restano, e la «Storia» lo scrive', function () {
    $prima = RegistroModifica::query()->max('id') ?? 0;

    $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.aggiungi-condominio-in-blocco'), [
        'ids' => [$this->ada->id, $this->bruno->id, $this->carlo->id],
        'condominio_id' => $this->platani->id,
    ])->assertRedirect();

    expect(aibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '2 persone aggiunte a «Platani»: Ada Bassi e Carlo Dini. Bruno Conti c\'era già.'])
        ->and(aibCondomini($this->ada))->toBe(['Aurora', 'Platani'])
        ->and(aibCondomini($this->bruno))->toBe(['Aurora', 'Platani'])
        ->and(aibCondomini($this->carlo))->toBe(['Platani']);

    $righe = RegistroModifica::query()->where('id', '>', $prima)->orderBy('id')->get();
    expect($righe)->toHaveCount(2)
        ->and($righe[0]->oggetto_nome)->toBe('Anagrafica di Ada Bassi')
        ->and($righe[0]->autore_nome)->toBe('Marta Neri')
        ->and($righe[0]->campi[0])->toMatchArray(['etichetta' => 'Condomini', 'prima' => 'Aurora', 'dopo' => 'Aurora, Platani'])
        ->and($righe[1]->oggetto_nome)->toBe('Anagrafica di Carlo Dini');
});

it('«Togli»: esce solo chi lì non ha unità in corso; chi le ha resta, e il messaggio giallo lo dice', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.togli-condominio-in-blocco'), [
        'ids' => [$this->ada->id, $this->bruno->id, $this->carlo->id],
        'condominio_id' => $this->aurora->id,
    ])->assertRedirect();

    expect(aibMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 persona tolta da «Aurora»: Bruno Conti. Per Ada Bassi no: ha unità in questo condominio. Carlo Dini non era in questo condominio.'])
        ->and(aibCondomini($this->ada))->toBe(['Aurora'])
        ->and(aibCondomini($this->bruno))->toBe(['Platani'])
        ->and(aibCondomini($this->carlo))->toBe([]);
});

it('una riga di titolarità che finisce oggi conta ancora come unità in corso', function () {
    DB::table('anagrafica_immobile')->where('anagrafica_id', $this->ada->id)->update(['data_fine' => '2026-12-03']);

    $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.togli-condominio-in-blocco'), [
        'ids' => [$this->ada->id],
        'condominio_id' => $this->aurora->id,
    ]);

    expect(aibMessaggio($risposta)['type'])->toBe('error')
        ->and(aibCondomini($this->ada))->toBe(['Aurora']);
});

it('senza «Modifica anagrafiche» non cambia nessuno, e il messaggio dice perché', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_ANAGRAFICHE->value]);

    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.anagrafiche.aggiungi-condominio-in-blocco'), [
        'ids' => [$this->ada->id, $this->carlo->id],
        'condominio_id' => $this->platani->id,
    ]);

    expect(aibMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessuna persona aggiunta a «Platani». Per 2 persone no: non le puoi modificare.'])
        ->and(aibCondomini($this->ada))->toBe(['Aurora'])
        ->and(aibCondomini($this->carlo))->toBe([]);
});

it('il perimetro: un condominio fuori è un 403, una persona fuori è un «no»', function () {
    $this->app->instance(CardElencoAnagrafiche::class, new class([$this->aurora->id]) extends CardElencoAnagrafiche
    {
        public function __construct(private array $ids) {}

        public function condominiVisibili(User $user): ?array
        {
            return $this->ids;
        }
    });

    $this->actingAs($this->admin)->post(route('admin.anagrafiche.aggiungi-condominio-in-blocco'), [
        'ids' => [$this->ada->id], 'condominio_id' => $this->platani->id,
    ])->assertForbidden();

    // Carlo non è in Aurora: per chi vede solo Aurora non esiste.
    $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.togli-condominio-in-blocco'), [
        'ids' => [$this->bruno->id, $this->carlo->id], 'condominio_id' => $this->aurora->id,
    ]);
    expect(aibMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 persona tolta da «Aurora»: Bruno Conti. Per 1 persona no: non la puoi modificare.']);
});

it('la richiesta: al massimo 100 persone, e il condominio che esiste', function () {
    $this->actingAs($this->admin)->post(route('admin.anagrafiche.aggiungi-condominio-in-blocco'), [
        'ids' => range(1, 101), 'condominio_id' => $this->platani->id,
    ])->assertSessionHasErrors('ids');

    $this->actingAs($this->admin)->post(route('admin.anagrafiche.togli-condominio-in-blocco'), [
        'ids' => [$this->ada->id], 'condominio_id' => 999999,
    ])->assertSessionHasErrors('condominio_id');
});

it('il CSV: BOM, «;», per nome, e la cella che comincia con «=» con l\'apostrofo davanti', function () {
    $this->carlo->update(['nome' => '=HYPERLINK("http://x")', 'email' => 'carlo@example.org']);

    $risposta = $this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$this->bruno->id, $this->carlo->id, $this->ada->id]]))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $testo = $risposta->streamedContent();
    expect(str_starts_with($testo, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(explode("\n", trim(substr($testo, 3))))->toBe([
            'Nome;"Codice fiscale";Indirizzo;Email;PEC;Telefono;Cellulare;Condomini',
            '"\'=HYPERLINK(""http://x"")";;"Via Platani 9";carlo@example.org;;;;',
            '"Ada Bassi";BSSDAA80A41H501X;"Via Aurora 1";;;;;Aurora',
            '"Bruno Conti";;"Via Aurora 1";;;;;"Aurora, Platani"',
        ]);
});

it('le prop della finestra arrivano solo quando si chiedono', function () {
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))
        ->assertInertia(fn (AssertableInertia $p) => $p->missing('condomini_blocco')->missing('unita_in_corso')->missing('quote_o_saldi')
            ->reloadOnly(['condomini_blocco', 'unita_in_corso', 'quote_o_saldi'], fn (AssertableInertia $r) => $r
                ->where('condomini_blocco', [['id' => $this->aurora->id, 'nome' => 'Aurora'], ['id' => $this->platani->id, 'nome' => 'Platani']])
                ->where('unita_in_corso', [['anagrafica_id' => $this->ada->id, 'condominio_id' => $this->aurora->id]])
                // La titolarità non chiusa di Ada tiene anche per la regola della scheda; quella di Bruno è finita ieri (Coda 1125).
                ->where('quote_o_saldi', [['anagrafica_id' => $this->ada->id, 'condominio_id' => $this->aurora->id]])));
});

it('«Scrivi una comunicazione» apre la nuova comunicazione con le persone e i loro condomini', function () {
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', ['anagrafiche' => [$this->bruno->id, $this->carlo->id, $this->ada->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('precompilata.condomini_ids', [$this->aurora->id, $this->platani->id])
            // Carlo non ha condomini: non può ricevere la comunicazione, quindi non entra.
            ->where('precompilata.anagrafiche', [$this->ada->id, $this->bruno->id])
            ->where('precompilata.subject', ''));
});
