<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le categorie dell'agenda (Coda 936).
 *
 * - Lo studio ne aggiunge, ne modifica e ne elimina, con i permessi degli eventi; ognuna ha uno dei dodici colori pronti.
 * - Di quelle di serie cambia solo il colore, anche se la richiesta chiede altro, e non si eliminano.
 * - Eliminandone una con degli eventi si dice dove metterli: nessuno resta senza categoria.
 * - Il programma ritrova le sue per chiave, e se mancano nascono; il seeder rilanciato non riscrive niente.
 * - La migrazione dà chiave e colore senza toccare i nomi, toglie il doppione «scadenze_amministrative» e si riprende a metà.
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\ColoreCategoriaEvento;
use App\Enums\Permission;
use App\Enums\VisibilityStatus;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\RegistroModifica;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\CategoriaEventoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

const CATEGORIE_MIGRAZIONE = 'migrations/2026_11_01_100000_add_slug_e_colore_to_categorie_evento.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CategoriaEventoSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));

    $this->utente = User::factory()->create(['email_verified_at' => now()]);
    $this->concedi = function (Permission ...$permessi) {
        foreach ([Permission::ACCESS_ADMIN_PANEL, Permission::VIEW_EVENTS, ...$permessi] as $permesso) {
            $this->utente->givePermissionTo($permesso->value);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->utente->fresh());
    };

    $this->evento = function (CategoriaEvento $categoria, string $giorno): Evento {
        $evento = Evento::create([
            'title' => 'Potatura', 'start_time' => "$giorno 09:00:00", 'end_time' => "$giorno 10:00:00", 'category_id' => $categoria->id,
            'created_by' => $this->utente->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
        ]);
        $evento->condomini()->attach(Condominio::factory()->create()->id);

        return $evento;
    };

    $this->serie = fn (CategoriaEventoEnum $quale) => CategoriaEvento::where('slug', $quale->chiave())->sole();
});

// ── La pagina ────────────────────────────────────────────────────────────────────────────────────────────────────────
test('la pagina dice di ognuna il colore, se è di serie, gli eventi in arrivo come l\'agenda e tutti quelli che ha', function () {
    ($this->concedi)();
    $giardino = CategoriaEvento::create(['name' => 'Giardino', 'description' => 'Le siepi', 'colore' => 'lime']);
    ($this->evento)($giardino, '2026-03-02');
    ($this->evento)($giardino, '2027-01-20');

    $this->get(route('admin.eventi.categorie.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('eventi/CategorieEventi')
        ->has('categorie', 8)
        ->where('categorie.0.name', 'Assemblea')->where('categorie.0.colore', 'viola')->where('categorie.0.di_serie', true)->where('categorie.0.eventi_count', 0)
        ->where('categorie.2.name', 'Giardino')->where('categorie.2.colore', 'lime')->where('categorie.2.di_serie', false)
        ->where('categorie.2.eventi_count', 2)->where('categorie.2.in_arrivo', 1));

    // Il nome apre l'agenda su quella categoria: le stesse righe.
    $this->get(route('admin.eventi.index', ['vista' => 'elenco', 'category_id' => [$giardino->id]]))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 1));
});

test('senza «Visualizza scadenze in agenda» la pagina non si apre', function () {
    $this->utente->givePermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    $this->actingAs($this->utente)->get(route('admin.eventi.categorie.index'))->assertForbidden();
});

// ── Aggiungere, modificare, eliminare ────────────────────────────────────────────────────────────────────────────────
test('aggiungere, modificare ed eliminare chiedono ognuno il suo permesso', function () {
    $dati = ['name' => 'Giardino', 'description' => null, 'colore' => 'lime'];

    ($this->concedi)();
    $this->post(route('admin.eventi.categorie.store'), $dati)->assertForbidden();
    ($this->concedi)(Permission::CREATE_EVENTS);
    $this->post(route('admin.eventi.categorie.store'), $dati)->assertRedirect()->assertSessionHasNoErrors();
    $giardino = CategoriaEvento::where('name', 'Giardino')->sole();
    expect($giardino->only(['description', 'colore', 'slug']))->toBe(['description' => '', 'colore' => 'lime', 'slug' => null]);

    $this->put(route('admin.eventi.categorie.update', $giardino), ['name' => 'Verde', 'colore' => 'verde'])->assertForbidden();
    $this->delete(route('admin.eventi.categorie.destroy', $giardino))->assertForbidden();

    ($this->concedi)(Permission::EDIT_EVENTS, Permission::DELETE_EVENTS);
    $this->put(route('admin.eventi.categorie.update', $giardino), ['name' => 'Verde comune', 'description' => ' Le siepi ', 'colore' => 'verde'])->assertSessionHasNoErrors();
    expect($giardino->fresh()->only(['name', 'description', 'colore']))->toBe(['name' => 'Verde comune', 'description' => 'Le siepi', 'colore' => 'verde']);
    $this->delete(route('admin.eventi.categorie.destroy', $giardino))->assertSessionHasNoErrors();
    expect($giardino->fresh())->toBeNull();
});

test('il nome serve e non può essere quello di un\'altra, maiuscole e spazi compresi; il colore è uno dei dodici', function () {
    ($this->concedi)(Permission::CREATE_EVENTS, Permission::EDIT_EVENTS);
    $giardino = CategoriaEvento::create(['name' => 'Giardino', 'description' => '', 'colore' => 'lime']);
    $nuova = fn (array $dati) => $this->post(route('admin.eventi.categorie.store'), $dati + ['colore' => 'blu']);

    $nuova(['name' => '  '])->assertSessionHasErrors('name');
    $nuova(['name' => ['x']])->assertSessionHasErrors('name');
    $nuova(['name' => ' giardino '])->assertSessionHasErrors(['name' => 'C\'è già una categoria con questo nome.']);
    $nuova(['name' => 'SCADENZE  RATE'])->assertSessionHasErrors('name');
    $nuova(['name' => 'Ascensore', 'colore' => '#ff0000'])->assertSessionHasErrors('colore');
    // Il nome di una di serie resta suo anche se la riga non c'è ancora.
    ($this->serie)(CategoriaEventoEnum::PULIZIA)->deleteQuietly();
    $nuova(['name' => 'Pulizia'])->assertSessionHasErrors('name');
    expect(CategoriaEvento::count())->toBe(7);

    // Salvare senza cambiare il nome non è un doppione di sé stessa.
    $this->put(route('admin.eventi.categorie.update', $giardino), ['name' => 'giardino', 'colore' => 'rosa'])->assertSessionHasNoErrors();
    expect($giardino->fresh()->colore)->toBe('rosa');
});

test('di una di serie cambia solo il colore, anche se la richiesta chiede altro, e non si elimina nemmeno vuota', function () {
    ($this->concedi)(Permission::EDIT_EVENTS, Permission::DELETE_EVENTS);
    $rate = ($this->serie)(CategoriaEventoEnum::SCADENZE_RATE_CONDOMINIALI);

    $this->put(route('admin.eventi.categorie.update', $rate), ['name' => 'Quote', 'description' => 'Altro', 'colore' => 'fucsia', 'slug' => null])->assertSessionHasNoErrors();
    expect($rate->fresh()->only(['name', 'description', 'colore', 'slug']))->toBe([
        'name' => 'Scadenze rate', 'description' => CategoriaEventoEnum::SCADENZE_RATE_CONDOMINIALI->description(), 'colore' => 'fucsia', 'slug' => 'scadenze_rate',
    ]);

    $this->delete(route('admin.eventi.categorie.destroy', $rate))->assertForbidden();
    expect($rate->fresh())->not->toBeNull();
});

test('eliminandone una con degli eventi si dice dove metterli, anche quelli passati; senza dirlo non sparisce niente', function () {
    ($this->concedi)(Permission::DELETE_EVENTS);
    $giardino = CategoriaEvento::create(['name' => 'Giardino', 'description' => '', 'colore' => 'lime']);
    $suoi = [($this->evento)($giardino, '2026-03-02')->id, ($this->evento)($giardino, '2027-01-20')->id];
    $altro = ($this->evento)(($this->serie)(CategoriaEventoEnum::PULIZIA), '2027-01-20');
    $manutenzione = ($this->serie)(CategoriaEventoEnum::MANUTENZIONE);
    $elimina = fn (array $dati = []) => $this->delete(route('admin.eventi.categorie.destroy', $giardino), $dati);

    $elimina()->assertSessionHasErrors(['sposta_in' => 'Ha 2 eventi: scegli in quale categoria metterli.']);
    $elimina(['sposta_in' => $giardino->id])->assertSessionHasErrors('sposta_in');
    $elimina(['sposta_in' => 99999])->assertSessionHasErrors('sposta_in');
    expect(Evento::where('category_id', $giardino->id)->count())->toBe(2);

    $elimina(['sposta_in' => $manutenzione->id])->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', 'Categoria «Giardino» eliminata: i suoi 2 eventi sono in «Manutenzione».');
    expect($giardino->fresh())->toBeNull()
        ->and(Evento::where('category_id', $manutenzione->id)->pluck('id')->all())->toBe($suoi)
        ->and($altro->fresh()->category_id)->toBe($altro->category_id)
        ->and(Evento::whereNull('category_id')->count())->toBe(0);
});

test('una categoria eliminata esce dal filtro degli indirizzi aperti prima, nell\'elenco e nel calendario', function () {
    ($this->concedi)();
    $pulizia = ($this->serie)(CategoriaEventoEnum::PULIZIA);
    ($this->evento)($pulizia, '2027-01-20');
    ($this->evento)(($this->serie)(CategoriaEventoEnum::GENERICHE), '2027-01-21');
    $filtri = fn (string $vista, array $categorie) => $this->get(route('admin.eventi.index', ['vista' => $vista, 'category_id' => $categorie]))->assertOk();

    foreach (['elenco', 'calendario'] as $vista) {
        $filtri($vista, [99999])->assertInertia(fn (Assert $p) => $p->where('filters.category_id', [])->etc());
        $filtri($vista, [99999, $pulizia->id])->assertInertia(fn (Assert $p) => $p->where('filters.category_id', [(string) $pulizia->id])->etc());
    }
    $filtri('elenco', [99999])->assertInertia(fn (Assert $p) => $p->where('meta.total', 2));
    $filtri('elenco', [99999, $pulizia->id])->assertInertia(fn (Assert $p) => $p->where('meta.total', 1));
});

test('il registro delle modifiche dice il colore con il suo nome e dove sono andati gli eventi', function () {
    ($this->concedi)(Permission::CREATE_EVENTS, Permission::EDIT_EVENTS, Permission::DELETE_EVENTS);
    $prima = RegistroModifica::max('id') ?? 0;

    $this->post(route('admin.eventi.categorie.store'), ['name' => 'Giardino', 'colore' => 'lime']);
    $giardino = CategoriaEvento::where('name', 'Giardino')->sole();
    $this->put(route('admin.eventi.categorie.update', $giardino), ['name' => 'Giardino', 'colore' => 'fucsia']);
    ($this->evento)($giardino, '2027-01-20');
    $this->delete(route('admin.eventi.categorie.destroy', $giardino), ['sposta_in' => ($this->serie)(CategoriaEventoEnum::GENERICHE)->id]);

    $righe = RegistroModifica::where('id', '>', $prima)->where('area', 'agenda')->orderBy('id')->get();
    expect($righe->pluck('oggetto_nome')->unique()->all())->toBe(['Categoria dell\'agenda «Giardino»'])
        ->and($righe->pluck('azione')->all())->toBe(['creata', 'modificata', 'eliminata'])
        ->and(json_encode($righe[1]->campi, JSON_UNESCAPED_UNICODE))->toContain('Verde chiaro')->toContain('Fucsia')
        ->and($righe[2]->riepilogo)->toBe('Il suo evento è passato a «Generiche».');
});

// ── Quelle di serie, per il programma ────────────────────────────────────────────────────────────────────────────────
test('il programma ritrova le sue per chiave; quella senza chiave la prende, e se manca nasce con il suo colore', function () {
    $amministrative = CategoriaEventoEnum::SCADENZE_AMMINISTRATIVE;
    $c = ($this->serie)($amministrative);
    $c->forceFill(['name' => 'Rinominata a mano', 'colore' => 'rosa'])->saveQuietly();
    expect(CategoriaEvento::diSerie($amministrative)->id)->toBe($c->id)
        ->and($c->fresh()->only(['name', 'colore']))->toBe(['name' => 'Rinominata a mano', 'colore' => 'rosa']);

    $c->forceFill(['name' => $amministrative->value, 'slug' => null])->saveQuietly();
    expect(CategoriaEvento::diSerie($amministrative)->id)->toBe($c->id)->and($c->fresh()->slug)->toBe('scadenze_amministrative');

    $c->deleteQuietly();
    $nuova = CategoriaEvento::diSerie($amministrative);
    expect($nuova->fresh()->only(['name', 'slug', 'colore', 'description']))->toBe([
        'name' => 'Scadenze amministrative', 'slug' => 'scadenze_amministrative', 'colore' => 'blu', 'description' => $amministrative->description(),
    ])->and(CategoriaEvento::diSerie($amministrative)->id)->toBe($nuova->id);
});

test('nessun punto del programma cerca più una categoria dell\'agenda per nome', function () {
    $trovati = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && $file->getFilename() !== 'CategoriaEvento.php'
            && preg_match('/CategoriaEvento::(query\(\)->)?(where\(\s*\'name\'|firstOrCreate|updateOrCreate|firstOrNew)/', (string) file_get_contents($file->getPathname()))) {
            $trovati[] = $file->getFilename();
        }
    }
    expect($trovati)->toBe([]);
});

test('il seeder rilanciato lascia il colore scelto dallo studio e non fa doppioni', function () {
    ($this->serie)(CategoriaEventoEnum::ASSEMBLEA)->update(['colore' => 'marrone']);
    $this->seed(CategoriaEventoSeeder::class);

    expect(CategoriaEvento::count())->toBe(7)->and(($this->serie)(CategoriaEventoEnum::ASSEMBLEA)->colore)->toBe('marrone');
});

test('i dodici colori del server sono gli stessi della pagina', function () {
    preg_match_all('/^\s*tono\(\'([a-z]+)\'/m', (string) file_get_contents(resource_path('js/lib/eventi/coloriCategorie.ts')), $pagina);
    expect($pagina[1])->toBe(array_column(ColoreCategoriaEvento::cases(), 'value'));
});

// ── La migrazione ────────────────────────────────────────────────────────────────────────────────────────────────────
/** Le categorie com'erano prima: senza le due colonne. */
function categorieComEranoPrima(): void
{
    (require database_path(CATEGORIE_MIGRAZIONE))->down();
    DB::table('categorie_evento')->delete();
}

test('su un\'installazione che ha già le sue categorie: chiave e colore, gli stessi nomi, e «Auto» diventa una descrizione', function () {
    categorieComEranoPrima();
    DB::table('categorie_evento')->insert([
        ['name' => 'Assemblea', 'description' => 'La mia descrizione'],
        ['name' => 'Scadenze rate', 'description' => 'Auto'],
        ['name' => 'Giardino', 'description' => 'Scritta a mano'],
    ]);

    (require database_path(CATEGORIE_MIGRAZIONE))->up();

    expect(DB::table('categorie_evento')->orderBy('id')->get(['name', 'slug', 'colore', 'description'])->map(fn ($c) => (array) $c)->all())->toBe([
        ['name' => 'Assemblea', 'slug' => 'assemblea', 'colore' => 'viola', 'description' => 'La mia descrizione'],
        ['name' => 'Scadenze rate', 'slug' => 'scadenze_rate', 'colore' => 'verde', 'description' => 'Scadenze di pagamento rate visibili ai condòmini.'],
        ['name' => 'Giardino', 'slug' => null, 'colore' => null, 'description' => 'Scritta a mano'],
    ]);

    // La chiave e il colore della migrazione sono quelli del programma.
    foreach (CategoriaEventoEnum::cases() as $quale) {
        $c = CategoriaEvento::diSerie($quale);
        expect([$c->slug, $c->colore])->toBe([$quale->chiave(), $quale->colore()->value]);
    }
});

test('il doppione «scadenze_amministrative» si toglie e i suoi eventi passano a quella giusta; da solo, ne prende il nome', function () {
    categorieComEranoPrima();
    $giusta = DB::table('categorie_evento')->insertGetId(['name' => 'Scadenze amministrative', 'description' => 'Auto']);
    $doppione = DB::table('categorie_evento')->insertGetId(['name' => 'scadenze_amministrative', 'description' => 'Auto']);
    $evento = ($this->evento)(CategoriaEvento::findOrFail($doppione), '2027-01-20');

    $migrazione = require database_path(CATEGORIE_MIGRAZIONE);
    $migrazione->up();
    expect(DB::table('categorie_evento')->pluck('id')->all())->toBe([$giusta])->and($evento->fresh()->category_id)->toBe($giusta);

    $migrazione->down();
    DB::table('categorie_evento')->where('id', $giusta)->update(['name' => 'scadenze_amministrative']);
    $migrazione->up();
    expect((array) DB::table('categorie_evento')->first(['id', 'name', 'slug']))->toBe(['id' => $giusta, 'name' => 'Scadenze amministrative', 'slug' => 'scadenze_amministrative'])
        ->and($evento->fresh()->category_id)->toBe($giusta);
});

test('interrotta dopo la prima colonna si riprende, e rieseguita non tocca ciò che lo studio ha scelto', function () {
    categorieComEranoPrima();
    DB::table('categorie_evento')->insert(['name' => 'Pulizia', 'description' => 'Le scale']);
    Schema::table('categorie_evento', fn ($t) => $t->string('slug', 60)->nullable());

    $migrazione = require database_path(CATEGORIE_MIGRAZIONE);
    $migrazione->up();
    expect((array) DB::table('categorie_evento')->first(['slug', 'colore']))->toBe(['slug' => 'pulizia', 'colore' => 'celeste']);

    DB::table('categorie_evento')->update(['colore' => 'rosa']);
    $migrazione->up();
    expect(DB::table('categorie_evento')->value('colore'))->toBe('rosa');
});

/**
 * Le migrazioni della 1.12.0 che scrivono nell'agenda lo fanno con il codice di oggi, che cerca la chiave: la colonna deve nascere prima di loro.
 */
test('chi aggiorna dalla 1.11.0 con una segnalazione aperta arriva in fondo, e il compito è nella sua categoria', function () {
    $segnalazione = Segnalazione::factory()->create(['stato' => 'aperta', 'condominio_id' => Condominio::factory()]);
    Evento::query()->each(fn (Evento $evento) => $evento->deleteQuietly());
    categorieComEranoPrima();
    $scadenze = DB::table('categorie_evento')->insertGetId(['name' => 'Scadenze amministrative', 'description' => 'Auto']);

    $daLanciare = [
        basename(CATEGORIE_MIGRAZIONE, '.php'), '2026_11_15_230000_crea_i_compiti_delle_segnalazioni_aperte', '2026_11_17_120000_crea_i_compiti_da_moderare',
        '2026_11_22_100000_allinea_i_promemoria_delle_ritenute',
    ];
    expect(DB::table('migrations')->whereIn('migration', $daLanciare)->delete())->toBe(4);
    Artisan::call('migrate', ['--force' => true]);

    expect(DB::table('migrations')->whereIn('migration', $daLanciare)->count())->toBe(4)
        ->and(Evento::query()->where('eventable_id', $segnalazione->id)->sole()->category_id)->toBe($scadenze)
        ->and(CategoriaEvento::query()->sole()->only(['slug', 'colore']))->toBe(['slug' => 'scadenze_amministrative', 'colore' => 'blu']);
});
