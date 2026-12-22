<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # «Dove» della segnalazione allo studio (1.13.0-beta.6, Coda 1179, decisione 1600)
 *
 * Il caso: nel portale Lucia Bianchi manda «Il portone non chiude» e sceglie «Ingresso». Lo studio lo legge nella scheda, nell'elenco e nelle due email di
 * una segnalazione nuova, lo può scegliere o correggere dai moduli «Nuova segnalazione» e «Modifica» (facoltativo), e il cambio sta nel registro. Le
 * parole sono quelle del portale, tranne «Casa mia», che allo studio si legge «Appartamento». Un «Dove» vuoto o sconosciuto non mostra niente.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\RegistroModifica;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Segnalazioni\ApproveSegnalazioneNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Support\Portale\SegnalazioniDelPortale;
use App\Support\Segnalazioni\DoveDellaSegnalazione;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/elenchiDelPortale.php';

beforeEach(function () {
    ContestoDelRegistro::azzera();
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->studio = User::factory()->create(['name' => 'Andrea Costa', 'email_verified_at' => now()]);
    $this->studio->assignRole(Role::AMMINISTRATORE->value);
    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->lucia = User::factory()->create(['name' => 'Lucia Bianchi', 'email_verified_at' => now()]);
    $this->lucia->assignRole(Role::UTENTE->value);
    $this->lucia->givePermissionTo(Permission::EDIT_OWN_SEGNALAZIONI->value);
    Anagrafica::create(['user_id' => $this->lucia->id, 'nome' => 'Lucia Bianchi', 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach($this->aurora->id);
});

function dst6Segnalazione(array $campi = []): Segnalazione
{
    return Segnalazione::create($campi + [
        'subject' => 'Il portone non chiude', 'description' => 'Il portone resta accostato anche dopo la spinta.', 'priority' => 'media',
        'stato' => 'aperta', 'condominio_id' => test()->aurora->id, 'created_by' => test()->lucia->id, 'is_private' => false, 'is_published' => true,
        'is_approved' => true, 'is_featured' => false, 'can_comment' => true, 'commenti_moderati' => false,
    ])->fresh();
}

function dst6Modulo(array $campi = []): array
{
    return $campi + ['subject' => 'Macchia sul soffitto', 'description' => 'Viene giù dal tetto.', 'priority' => 'media', 'stato' => 'aperta',
        'can_comment' => true, 'is_featured' => false, 'is_published' => true, 'condominio_id' => test()->aurora->id];
}

test('le parole dello studio sono quelle del portale, con «Appartamento» al posto di «Casa mia»', function () {
    expect(array_keys(DoveDellaSegnalazione::parole()))->toBe(array_keys(SegnalazioniDelPortale::DOVE))
        ->and(DoveDellaSegnalazione::parole())->toBe([
            'ingresso' => 'Ingresso', 'scale' => 'Scale', 'ascensore' => 'Ascensore', 'cortile' => 'Cortile', 'tetto_facciata' => 'Tetto e facciata',
            'box_cantine' => 'Box e cantine', 'casa_mia' => 'Appartamento', 'altro' => 'Altro',
        ])
        ->and(DoveDellaSegnalazione::parola('casa_mia'))->toBe('Appartamento')
        ->and(DoveDellaSegnalazione::parola(null))->toBeNull()
        ->and(DoveDellaSegnalazione::parola(''))->toBeNull()
        ->and(DoveDellaSegnalazione::parola('terrazzo'))->toBeNull();
});

test('la scheda dello studio riceve «Dove» con la parola, e niente quando manca o non si conosce', function () {
    $conDove = dst6Segnalazione(['dove' => 'ingresso']);
    $casa = dst6Segnalazione(['subject' => 'Macchia in camera', 'dove' => 'casa_mia']);
    $senza = dst6Segnalazione(['subject' => 'Senza parte']);
    $sconosciuto = dst6Segnalazione(['subject' => 'Parte strana', 'dove' => 'terrazzo']);

    $scheda = fn (Segnalazione $s) => $this->actingAs($this->studio)->get(route('admin.segnalazioni.show', $s))->assertOk()->viewData('page')['props']['segnalazione'];

    expect($scheda($conDove))->toMatchArray(['dove' => 'ingresso', 'dove_parola' => 'Ingresso'])
        ->and($scheda($casa))->toMatchArray(['dove' => 'casa_mia', 'dove_parola' => 'Appartamento'])
        ->and($scheda($senza))->toMatchArray(['dove' => null, 'dove_parola' => null])
        ->and($scheda($sconosciuto))->toMatchArray(['dove' => null, 'dove_parola' => null]);
});

test('l\'elenco dello studio riceve «Dove» righe per riga', function () {
    $conDove = dst6Segnalazione(['dove' => 'ingresso']);
    $senza = dst6Segnalazione(['subject' => 'Senza parte']);

    $righe = collect($this->actingAs($this->studio)->get(route('admin.segnalazioni.index'))->assertOk()->viewData('page')['props']['segnalazioni'])->keyBy('id');

    expect($righe[$conDove->id])->toMatchArray(['dove' => 'ingresso', 'dove_parola' => 'Ingresso'])
        ->and($righe[$senza->id])->toMatchArray(['dove' => null, 'dove_parola' => null]);
});

test('«Nuova segnalazione» e «Modifica» ricevono le otto parti nell\'ordine del portale, con «Appartamento»', function () {
    $s = dst6Segnalazione(['dove' => 'casa_mia']);
    $attese = [['value' => 'ingresso', 'label' => 'Ingresso'], ['value' => 'scale', 'label' => 'Scale'], ['value' => 'ascensore', 'label' => 'Ascensore'],
        ['value' => 'cortile', 'label' => 'Cortile'], ['value' => 'tetto_facciata', 'label' => 'Tetto e facciata'],
        ['value' => 'box_cantine', 'label' => 'Box e cantine'], ['value' => 'casa_mia', 'label' => 'Appartamento'], ['value' => 'altro', 'label' => 'Altro']];

    $nuova = $this->actingAs($this->studio)->get(route('admin.segnalazioni.create'))->assertOk()->viewData('page')['props'];
    $modifica = $this->actingAs($this->studio)->get(route('admin.segnalazioni.edit', $s))->assertOk()->viewData('page')['props'];

    expect($nuova['dove_opzioni'])->toBe($attese)
        ->and($modifica['dove_opzioni'])->toBe($attese)
        ->and($modifica['segnalazione']['dove'])->toBe('casa_mia');
});

test('l\'email «Nuova segnalazione guasto» dice «Dove» sotto l\'oggetto, e non lo dice se manca', function () {
    $conDove = dst6Segnalazione(['dove' => 'ingresso']);
    $senza = dst6Segnalazione(['subject' => 'Senza parte']);
    $casa = dst6Segnalazione(['subject' => 'Macchia in camera', 'dove' => 'casa_mia']);

    $righe = fn (Segnalazione $s) => (new NewSegnalazioneNotification($s->load('createdBy')))->toMail($this->studio)->introLines;
    $html = fn (Segnalazione $s) => (string) (new NewSegnalazioneNotification($s->load('createdBy')))->toMail($this->studio)->render();

    expect($righe($conDove))->toContain('**Dove:** Ingresso')
        ->and(array_search('**Dove:** Ingresso', $righe($conDove)))->toBe(array_search('**Oggetto:** Il portone non chiude', $righe($conDove)) + 1)
        ->and($html($conDove))->toContain('Dove:')
        ->and($righe($casa))->toContain('**Dove:** Appartamento')
        ->and(implode("\n", $righe($senza)))->not->toContain('Dove')
        ->and($html($senza))->not->toContain('Dove:');
});

test('l\'email «Nuova segnalazione da approvare» dice «Dove» sotto l\'oggetto, e non lo dice se manca', function () {
    $conDove = dst6Segnalazione(['dove' => 'ingresso', 'is_approved' => false]);
    $senza = dst6Segnalazione(['subject' => 'Senza parte', 'is_approved' => false]);

    $righe = fn (Segnalazione $s) => (new ApproveSegnalazioneNotification($s->load('createdBy')))->toMail($this->studio)->introLines;

    expect($righe($conDove))->toContain('**Dove:** Ingresso')
        ->and(array_search('**Dove:** Ingresso', $righe($conDove)))->toBe(array_search('**Oggetto:** Il portone non chiude', $righe($conDove)) + 1)
        ->and(implode("\n", $righe($senza)))->not->toContain('Dove');
});

test('lo studio crea una segnalazione con «Dove», o senza', function () {
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['dove' => 'ingresso']))->assertSessionHasNoErrors();
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Senza parte', 'dove' => null]))->assertSessionHasNoErrors();
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Campo assente']))->assertSessionHasNoErrors();

    expect(Segnalazione::where('subject', 'Macchia sul soffitto')->value('dove'))->toBe('ingresso')
        ->and(Segnalazione::where('subject', 'Senza parte')->value('dove'))->toBeNull()
        ->and(Segnalazione::where('subject', 'Campo assente')->value('dove'))->toBeNull();
});

test('un «Dove» fuori dall\'elenco è rifiutato, in creazione e in modifica, con il nome del campo', function () {
    $s = dst6Segnalazione(['dove' => 'ingresso']);

    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['dove' => 'terrazzo']))->assertSessionHasErrors('dove');
    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['dove' => 'terrazzo']))->assertSessionHasErrors('dove');

    $messaggio = session('errors')->first('dove');
    expect(Segnalazione::where('subject', 'Macchia sul soffitto')->exists())->toBeFalse()
        ->and($s->fresh()->dove)->toBe('ingresso')
        ->and($messaggio)->not->toContain('validation.')->and($messaggio)->toContain('dove');
});

test('lo studio corregge «Dove» (da «Casa mia» a «Tetto e facciata»), il portale di Lucia lo dice, e il registro ha il cambio', function () {
    $s = dst6Segnalazione(['subject' => 'Macchia sul soffitto', 'dove' => 'casa_mia']);
    $prima = RegistroModifica::query()->max('id') ?? 0;

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['dove' => 'tetto_facciata']))->assertSessionHasNoErrors();

    $righe = RegistroModifica::query()->where('id', '>', $prima)->orderBy('id')->get();
    $riga = $righe->firstWhere(fn ($r) => collect($r->campi)->contains('chiave', 'dove'));
    $scheda = SegnalazioniDelPortale::scheda(Request::create('/')->setUserResolver(fn () => $this->lucia), $s)['segnalazione'];

    expect($s->fresh()->dove)->toBe('tetto_facciata')
        ->and($riga)->not->toBeNull()
        ->and(collect($riga->campi)->firstWhere('chiave', 'dove'))->toMatchArray(['etichetta' => 'Dove', 'prima' => 'Appartamento', 'dopo' => 'Tetto e facciata'])
        ->and($scheda['dove'])->toBe('tetto_facciata');
});

test('svuotare «Dove» in modifica salva null, e il portale di Lucia non mostra niente e non lo richiede per modificare', function () {
    $s = dst6Segnalazione(['dove' => 'ingresso']);

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['dove' => null]))->assertSessionHasNoErrors();

    $scheda = SegnalazioniDelPortale::scheda(Request::create('/')->setUserResolver(fn () => $this->lucia), $s->fresh())['segnalazione'];
    expect($s->fresh()->dove)->toBeNull()
        ->and($scheda['dove'])->toBeNull();

    // Il modulo di Lucia non ha «Dove»: salvarlo non lo chiede e non lo tocca.
    $this->actingAs($this->lucia)->put(route('user.segnalazioni.update', $s), ['subject' => 'Il portone non chiude più', 'description' => 'Da ieri sera.', 'priority' => 'media',
        'stato' => 'aperta', 'condominio_id' => $this->aurora->id])->assertSessionHasNoErrors()->assertRedirect(route('user.segnalazioni.index'));
    expect($s->fresh())->subject->toBe('Il portone non chiude più')->dove->toBeNull();
});

test('la modifica dal portale non cancella «Dove» salvato: il suo modulo non lo manda', function () {
    $s = dst6Segnalazione(['dove' => 'ingresso']);

    $this->actingAs($this->lucia)->put(route('user.segnalazioni.update', $s), ['subject' => 'Il portone non chiude più', 'description' => 'Da ieri sera.',
        'priority' => 'media', 'stato' => 'aperta', 'condominio_id' => $this->aurora->id])->assertSessionHasNoErrors()->assertRedirect(route('user.segnalazioni.index'));

    expect($s->fresh())->subject->toBe('Il portone non chiude più')->dove->toBe('ingresso');
});

// ---------------------------------------------------------------------------------------------------------------------------------------------
// Decisione 1601: con «Altro» si scrive anche dove, a parole. Il caso: Paolo segnala «Perde il tubo della caldaia centrale», sceglie «Altro» e scrive
// «locale caldaia»; lo studio legge «Altro: locale caldaia».
// ---------------------------------------------------------------------------------------------------------------------------------------------

function dst6Paolo(): User
{
    $paolo = User::factory()->create(['name' => 'Paolo Neri', 'email_verified_at' => now()]);
    $paolo->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $paolo->id, 'nome' => 'Paolo Neri', 'indirizzo' => 'Via Roma 14', 'email' => null])->condomini()->attach(test()->aurora->id);

    return $paolo->fresh();
}

function dst6DalPortale(array $campi = []): array
{
    return $campi + ['titolo' => 'Perde il tubo della caldaia centrale', 'descrizione' => 'Gocciola sul pavimento.', 'dove' => 'altro', 'dove_altro' => 'locale caldaia',
        'urgente' => false, 'pubblica' => true];
}

test('la colonna «dove_altro» c\'è, di sessanta caratteri, nulla', function () {
    expect(\Illuminate\Support\Facades\Schema::hasColumn('segnalazioni', 'dove_altro'))->toBeTrue()
        ->and(in_array('dove_altro', (new Segnalazione)->getFillable(), true))->toBeTrue();
});

test('le parole dello studio: «Altro» con il testo si legge «Altro: locale caldaia», senza testo «Altro», e il testo di un\'altra parte non conta', function () {
    expect(DoveDellaSegnalazione::parola('altro', 'locale caldaia'))->toBe('Altro: locale caldaia')
        ->and(DoveDellaSegnalazione::parola('altro', '  '))->toBe('Altro')
        ->and(DoveDellaSegnalazione::parola('altro', null))->toBe('Altro')
        ->and(DoveDellaSegnalazione::parola('ingresso', 'locale caldaia'))->toBe('Ingresso');
});

test('il portale: «Altro» senza testo, o con più di sessanta caratteri, è rifiutato', function () {
    $paolo = dst6Paolo();
    $manda = fn (array $campi) => $this->actingAs($paolo)->post(route('user.segnalazioni.store', ['condominio' => $this->aurora->id]), dst6DalPortale($campi));

    $manda(['dove_altro' => null])->assertSessionHasErrors('dove_altro');
    $manda(['dove_altro' => '   '])->assertSessionHasErrors('dove_altro');
    $manda(['dove_altro' => str_repeat('a', 61)])->assertSessionHasErrors('dove_altro');
    expect(Segnalazione::count())->toBe(0);

    $manda(['dove_altro' => str_repeat('a', 60)])->assertSessionHasNoErrors();
    expect(Segnalazione::count())->toBe(1);
});

test('il portale: con «Altro» il testo si salva, con un\'altra parte si butta, e la scheda di Paolo lo dice', function () {
    $paolo = dst6Paolo();
    $this->actingAs($paolo)->post(route('user.segnalazioni.store', ['condominio' => $this->aurora->id]), dst6DalPortale(['dove_altro' => '  locale caldaia  ']))->assertSessionHasNoErrors();
    $this->actingAs($paolo)->post(route('user.segnalazioni.store', ['condominio' => $this->aurora->id]), dst6DalPortale(['titolo' => 'Scale sporche', 'dove' => 'scale']))->assertSessionHasNoErrors();

    $altro = Segnalazione::where('subject', 'Perde il tubo della caldaia centrale')->firstOrFail();
    $scale = Segnalazione::where('subject', 'Scale sporche')->firstOrFail();
    $scheda = SegnalazioniDelPortale::scheda(Request::create('/')->setUserResolver(fn () => $paolo), $altro)['segnalazione'];

    expect($altro->dove)->toBe('altro')->and($altro->dove_altro)->toBe('locale caldaia')
        ->and($scale->dove)->toBe('scale')->and($scale->dove_altro)->toBeNull()
        ->and($scheda)->toMatchArray(['dove' => 'altro', 'dove_altro' => 'locale caldaia']);
});

test('il portale: l\'elenco di Paolo porta il testo di «Altro», e niente per le altre parti o senza testo', function () {
    $paolo = dst6Paolo();
    $conTesto = dst6Segnalazione(['created_by' => $paolo->id, 'subject' => 'Con testo', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);
    $senzaTesto = dst6Segnalazione(['created_by' => $paolo->id, 'subject' => 'Senza testo', 'dove' => 'altro']);
    $scale = dst6Segnalazione(['created_by' => $paolo->id, 'subject' => 'Altra parte', 'dove' => 'scale', 'dove_altro' => 'avanzo di prima']);

    $righe = collect($this->actingAs($paolo)->get(route('user.segnalazioni.index'))->assertOk()->viewData('page')['props']['segnalazioni'])->keyBy('titolo');

    expect($righe['Con testo']['dove_altro'])->toBe('locale caldaia')
        ->and($righe['Senza testo']['dove_altro'])->toBeNull()
        ->and($righe['Altra parte']['dove_altro'])->toBeNull();
});

test('lo studio legge «Altro: locale caldaia» nella scheda e nell\'elenco, e la risorsa manda anche il testo', function () {
    $s = dst6Segnalazione(['subject' => 'Perde il tubo', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);
    $senza = dst6Segnalazione(['subject' => 'Altro senza testo', 'dove' => 'altro']);

    $scheda = $this->actingAs($this->studio)->get(route('admin.segnalazioni.show', $s))->assertOk()->viewData('page')['props']['segnalazione'];
    $righe = collect($this->actingAs($this->studio)->get(route('admin.segnalazioni.index'))->assertOk()->viewData('page')['props']['segnalazioni'])->keyBy('id');

    expect($scheda)->toMatchArray(['dove' => 'altro', 'dove_altro' => 'locale caldaia', 'dove_parola' => 'Altro: locale caldaia'])
        ->and($righe[$s->id])->toMatchArray(['dove_parola' => 'Altro: locale caldaia'])
        ->and($righe[$senza->id])->toMatchArray(['dove_altro' => null, 'dove_parola' => 'Altro']);
});

test('le due email dicono «Altro: locale caldaia», come lo vede chi le riceve', function () {
    $s = dst6Segnalazione(['subject' => 'Perde il tubo', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);

    foreach ([NewSegnalazioneNotification::class, ApproveSegnalazioneNotification::class] as $classe) {
        $mail = (new $classe($s->load('createdBy')))->toMail($this->studio);

        expect($mail->introLines)->toContain('**Dove:** Altro: locale caldaia')
            ->and((string) $mail->render())->toContain('Altro: locale caldaia');
    }
});

test('le due email tengono il testo di «Altro» com\'è: parentesi, trattino basso, e tutti i 60 caratteri', function () {
    $con = dst6Segnalazione(['subject' => 'Con parentesi', 'dove' => 'altro', 'dove_altro' => 'locale caldaia (piano -1), scala_B']);
    $lungo = str_repeat('a', 55) . ' (-1)';
    $sessanta = dst6Segnalazione(['subject' => 'Sessanta', 'dove' => 'altro', 'dove_altro' => $lungo]);
    expect(mb_strlen($lungo))->toBe(60);

    foreach ([NewSegnalazioneNotification::class, ApproveSegnalazioneNotification::class] as $classe) {
        expect((string) (new $classe($con->load('createdBy')))->toMail($this->studio)->render())->toContain('Altro: locale caldaia (piano -1), scala_B')
            ->and((string) (new $classe($sessanta->load('createdBy')))->toMail($this->studio)->render())->toContain('Altro: ' . $lungo);
    }
});

test('le due email: HTML, enfasi e collegamenti scritti da un condòmino in «Altro» restano testo, e non fanno niente', function () {
    $storta = dst6Segnalazione(['subject' => 'Testo storto', 'dove' => 'altro', 'dove_altro' => '<b>caldaia</b> **forte** [clic](http://x.test) `x`']);

    foreach ([NewSegnalazioneNotification::class, ApproveSegnalazioneNotification::class] as $classe) {
        $html = (string) (new $classe($storta->load('createdBy')))->toMail($this->studio)->render();

        expect($html)->not->toContain('<b>caldaia')->not->toContain('<strong>forte')->not->toContain('<a href="http://x.test"')->not->toContain('<code>x')
            ->and($html)->toContain('&lt;b&gt;caldaia')->toContain('**forte**')->toContain('[clic](http://x.test)');
    }
});

test('lo studio crea con «Altro» e il testo, lo butta con un\'altra parte, e il testo oltre sessanta caratteri è rifiutato', function () {
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Con testo', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']))->assertSessionHasNoErrors();
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Altra parte', 'dove' => 'ingresso', 'dove_altro' => 'locale caldaia']))->assertSessionHasNoErrors();
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Altro senza testo', 'dove' => 'altro']))->assertSessionHasNoErrors();
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Troppo lungo', 'dove' => 'altro', 'dove_altro' => str_repeat('a', 61)]))
        ->assertSessionHasErrors('dove_altro');

    expect(Segnalazione::where('subject', 'Con testo')->first())->dove->toBe('altro')->dove_altro->toBe('locale caldaia')
        ->and(Segnalazione::where('subject', 'Altra parte')->first())->dove->toBe('ingresso')->dove_altro->toBeNull()
        ->and(Segnalazione::where('subject', 'Altro senza testo')->first())->dove->toBe('altro')->dove_altro->toBeNull()
        ->and(Segnalazione::where('subject', 'Troppo lungo')->exists())->toBeFalse();
});

test('lo studio cambia da «Altro» a «Ingresso»: il testo diventa null, e il registro ha il cambio di «Dove, a parole»', function () {
    $s = dst6Segnalazione(['subject' => 'Macchia sul soffitto', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);
    $prima = RegistroModifica::query()->max('id') ?? 0;

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['dove' => 'ingresso', 'dove_altro' => 'locale caldaia']))->assertSessionHasNoErrors();

    $campi = RegistroModifica::query()->where('id', '>', $prima)->get()->flatMap(fn ($r) => $r->campi)->keyBy('chiave');
    expect($s->fresh())->dove->toBe('ingresso')->dove_altro->toBeNull()
        ->and($campi['dove_altro'])->toMatchArray(['etichetta' => 'Dove, a parole', 'prima' => 'locale caldaia', 'dopo' => null])
        ->and($campi['dove'])->toMatchArray(['etichetta' => 'Dove', 'prima' => 'Altro', 'dopo' => 'Ingresso']);
});

test('la modifica dal portale non tocca né «Dove» né il testo di «Altro»: il suo modulo non li manda', function () {
    $paolo = dst6Paolo();
    $paolo->givePermissionTo(Permission::EDIT_OWN_SEGNALAZIONI->value);
    $s = dst6Segnalazione(['created_by' => $paolo->id, 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);

    $this->actingAs($paolo)->put(route('user.segnalazioni.update', $s), ['subject' => 'Perde ancora', 'description' => 'Da ieri.', 'priority' => 'media',
        'stato' => 'aperta', 'condominio_id' => $this->aurora->id])->assertSessionHasNoErrors()->assertRedirect(route('user.segnalazioni.index'));

    expect($s->fresh())->subject->toBe('Perde ancora')->dove->toBe('altro')->dove_altro->toBe('locale caldaia');
});

test('la modifica dello STUDIO senza «Dove» e con «dove_altro» non cambia né «Dove» né il testo salvati', function () {
    $s = dst6Segnalazione(['subject' => 'Macchia sul soffitto', 'dove' => 'altro', 'dove_altro' => 'locale caldaia']);

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['subject' => 'Macchia più grande', 'dove_altro' => 'sottotetto']))
        ->assertSessionHasNoErrors();

    expect($s->fresh())->subject->toBe('Macchia più grande')->dove->toBe('altro')->dove_altro->toBe('locale caldaia');
});

test('la modifica dello STUDIO senza «Dove» e senza «dove_altro» non tocca «Dove»', function () {
    $s = dst6Segnalazione(['subject' => 'Macchia sul soffitto', 'dove' => 'ingresso']);

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.update', $s), dst6Modulo(['subject' => 'Macchia più grande']))->assertSessionHasNoErrors();

    expect($s->fresh())->subject->toBe('Macchia più grande')->dove->toBe('ingresso');
});

test('lo studio salva «0» come testo di «Altro», come il portale', function () {
    $this->actingAs($this->studio)->post(route('admin.segnalazioni.store'), dst6Modulo(['subject' => 'Zero', 'dove' => 'altro', 'dove_altro' => '0']))->assertSessionHasNoErrors();

    $s = Segnalazione::where('subject', 'Zero')->firstOrFail();
    expect($s->dove_altro)->toBe('0')
        ->and(DoveDellaSegnalazione::parola($s->dove, $s->dove_altro))->toBe('Altro: 0');
});

test('l\'aiutante delle prove del portale manda «dove_altro» a null se la prova lo dice, e il server rifiuta', function () {
    $paolo = dst6Paolo();

    mandaDalPortale($paolo, ['subject' => 'Perde il tubo', 'description' => 'Gocciola.', 'condominio_id' => $this->aurora->id, 'dove' => 'altro', 'dove_altro' => null])
        ->assertSessionHasErrors('dove_altro');
    mandaDalPortale($paolo, ['subject' => 'Perde il tubo', 'description' => 'Gocciola.', 'condominio_id' => $this->aurora->id])->assertSessionHasNoErrors();
    expect(Segnalazione::count())->toBe(1);
});

test('la guida del portale dice che con «Altro» si scrive anche dove, con il caso di «locale caldaia»', function () {
    expect(__('portale.guida.segnalazioni.nuova.testo'))->toContain('Con «Altro» scrivi anche dove, per esempio «locale caldaia»: lo studio lo legge accanto ad «Altro».')
        // decisione 1607: la riga grigia sotto il campo vuoto non c'è più, la dice l'asterisco
        ->and(__('portale.segnalazioni.finestra.dove_altro_aiuto'))->toBe('portale.segnalazioni.finestra.dove_altro_aiuto');
});
