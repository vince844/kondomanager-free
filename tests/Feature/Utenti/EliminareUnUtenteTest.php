<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role as RoleEnum;
use App\Enums\VisibilityStatus;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Anagrafica;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\RegistroModifica;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Comunicazioni\ApproveComunicazioneNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Notifications\Comunicazioni\UpdatedComunicazioneNotification;
use App\Notifications\Segnalazioni\ApproveSegnalazioneNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use App\Notifications\Segnalazioni\UpdatedSegnalazioneNotification;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Support\Commenti\RegoleCommenti;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Eliminare un utente non cancella ciò che ha scritto: le comunicazioni, le segnalazioni, le scadenze nell'agenda e i commenti restano, con
 * l'autore «utente eliminato». La conferma di lettura invece va via con la persona. Chi cancella da sé il proprio account lascia l'atto nel
 * registro, come quando lo elimina l'amministratore. Una discussione privata con la persona eliminata non diventa leggibile ad altri, nemmeno
 * se la comunicazione passa poi ai palazzi.
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->andrea = User::factory()->create(['name' => 'Andrea Costa', 'email_verified_at' => now()]);
    $this->andrea->assignRole(RoleEnum::AMMINISTRATORE->value);
    $this->lucia = User::factory()->create(['name' => 'Lucia Neri', 'email_verified_at' => now()]);
    $this->lucia->assignRole(RoleEnum::COLLABORATORE->value);
    $this->roma = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    $this->giorgio = User::factory()->create(['name' => 'Giorgio Bianchi', 'email_verified_at' => now(), 'password' => bcrypt('password')]);
    $this->giorgio->assignRole(RoleEnum::UTENTE->value);
    $this->persona = Anagrafica::query()->create(['nome' => 'Giorgio Bianchi', 'indirizzo' => 'Via Roma 12', 'user_id' => $this->giorgio->id]);
    $this->persona->condomini()->attach($this->roma->id);
    $this->maria = User::factory()->create(['name' => 'Maria Verdi', 'email_verified_at' => now()]);
    $this->maria->assignRole(RoleEnum::UTENTE->value);
    Anagrafica::query()->create(['nome' => 'Maria Verdi', 'indirizzo' => 'Via Roma 12', 'user_id' => $this->maria->id])->condomini()->attach($this->roma->id);
});

function t6e_comunicazione(User $autore, array $campi = []): Comunicazione
{
    return Comunicazione::factory()->create(array_merge(['subject' => 'Lavori al tetto', 'created_by' => $autore->id, 'is_private' => false,
        'is_published' => true, 'is_approved' => true, 'can_comment' => true], $campi));
}

function t6e_commento(User $autore, Comunicazione|Segnalazione $su, string $corpo, array $campi = []): Commento
{
    return Commento::factory()->create(array_merge(['commentable_type' => $su->getMorphClass(), 'commentable_id' => $su->id,
        'user_id' => $autore->id, 'corpo' => $corpo, 'condominio_id' => null], $campi));
}

/** I commenti di una comunicazione o segnalazione che non c'è più: legati per tipo e numero, senza chiave, restano appesi a niente. */
function t6e_orfani(): int
{
    return DB::table('commenti')->where(fn ($q) => $q
        ->where(fn ($c) => $c->where('commentable_type', (new Comunicazione)->getMorphClass())
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('comunicazioni')->whereColumn('comunicazioni.id', 'commenti.commentable_id')))
        ->orWhere(fn ($s) => $s->where('commentable_type', (new Segnalazione)->getMorphClass())
            ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('segnalazioni')->whereColumn('segnalazioni.id', 'commenti.commentable_id'))))
        ->count();
}

it('Andrea elimina Lucia: la sua comunicazione e la scadenza di Giorgio restano, e la bacheca dice «utente eliminato»', function () {
    $comunicazione = t6e_comunicazione($this->lucia);
    $comunicazione->condomini()->attach($this->roma->id);
    $scadenza = Evento::create(['title' => 'Rata 1 Ordinaria 2026', 'start_time' => now()->addDays(5), 'end_time' => now()->addDays(5),
        'created_by' => $this->lucia->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true]);
    $scadenza->anagrafiche()->attach($this->persona->id);

    $this->actingAs($this->andrea)->delete(route('utenti.destroy', ['utenti' => $this->lucia->id]))->assertSessionHasNoErrors();

    expect(User::query()->whereKey($this->lucia->id)->exists())->toBeFalse()
        ->and($comunicazione->fresh())->not->toBeNull()
        ->and($comunicazione->fresh()->created_by)->toBeNull()
        ->and($scadenza->fresh())->not->toBeNull()
        ->and(DB::table('anagrafica_evento')->where('evento_id', $scadenza->id)->count())->toBe(1);

    $risposta = $this->actingAs($this->andrea)->get(route('admin.comunicazioni.index'))->assertOk();
    $this->actingAs($this->andrea)->get(route('admin.comunicazioni.show', $comunicazione))->assertOk();
    expect(json_encode($risposta->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->toContain(DocumentoResource::AUTORE_ELIMINATO);
    $this->flushSession();
    $portale = $this->actingAs($this->giorgio->fresh())->get(route('user.eventi.index'))->assertOk();
    expect(json_encode($portale->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->toContain('Rata 1 Ordinaria 2026');
});

it('Giorgio chiede di cancellare il suo account e lo studio lo elimina: la segnalazione e i commenti restano, la conferma di lettura no, e il registro ha «Utente eliminato»', function () {
    $segnalazione = Segnalazione::factory()->create(['subject' => 'Perdita in cantina', 'created_by' => $this->giorgio->id,
        'condominio_id' => $this->roma->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'can_comment' => true]);
    $suo = t6e_commento($this->giorgio, $segnalazione, 'Si allaga di nuovo');
    $risposta = t6e_commento($this->andrea, $segnalazione, 'Mandiamo l\'idraulico giovedì');
    $avviso = t6e_comunicazione($this->andrea);
    DB::table('comunicazione_letture')->insert(['comunicazione_id' => $avviso->id, 'user_id' => $this->giorgio->id, 'aperta_il' => now(),
        'created_at' => now(), 'updated_at' => now()]);
    $prima = RegistroModifica::query()->max('id') ?? 0;

    // Dalla 1.13.0-beta.5 (decisione 709) il condòmino non elimina il suo account da solo: lo chiede con la password, e lo studio lo elimina
    // dall'elenco utenti. Le conseguenze dell'eliminazione sono le stesse di prima.
    $this->actingAs($this->giorgio)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('user.profilo'));
    expect(User::query()->whereKey($this->giorgio->id)->exists())->toBeTrue();
    $this->flushSession();
    $this->actingAs($this->andrea)->delete(route('utenti.destroy', ['utenti' => $this->giorgio->id]))->assertSessionHasNoErrors();

    expect(User::query()->whereKey($this->giorgio->id)->exists())->toBeFalse()
        ->and($segnalazione->fresh()?->created_by)->toBeNull()
        ->and($suo->fresh())->not->toBeNull()
        ->and($suo->fresh()->user_id)->toBeNull()
        ->and($risposta->fresh())->not->toBeNull()
        ->and(DB::table('comunicazione_letture')->where('comunicazione_id', $avviso->id)->count())->toBe(0)
        // Il secondo livello: con la segnalazione che resta, nessun commento resta appeso a niente.
        ->and(t6e_orfani())->toBe(0);

    $atto = RegistroModifica::query()->where('id', '>', $prima)->where('azione', 'atto_utenza')->where('riepilogo', 'Utente eliminato')->first();
    expect($atto)->not->toBeNull()
        ->and($atto->oggetto_nome)->toBe('Utente di Giorgio Bianchi')
        ->and($atto->oggetto_id)->toBe($this->giorgio->id);

    $pagina = $this->actingAs($this->andrea)->get(route('admin.segnalazioni.index'))->assertOk();
    expect(json_encode($pagina->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->toContain(DocumentoResource::AUTORE_ELIMINATO);
    $this->actingAs($this->andrea)->get(route('admin.segnalazioni.show', $segnalazione))->assertOk();
});

it('la discussione privata con Giorgio, eliminato, non diventa leggibile a Maria quando la comunicazione passa ai palazzi', function () {
    $comunicazione = t6e_comunicazione($this->andrea, ['subject' => 'Il suo debito']);
    $comunicazione->condomini()->attach($this->roma->id);
    $comunicazione->anagrafiche()->attach($this->persona->id);
    t6e_commento($this->giorgio, $comunicazione, 'Pagherò a rate', ['discussione_user_id' => $this->giorgio->id, 'condominio_id' => $this->roma->id]);
    t6e_commento($this->andrea, $comunicazione, 'Le mando il piano di rientro', ['discussione_user_id' => $this->giorgio->id, 'condominio_id' => $this->roma->id]);

    $this->actingAs($this->andrea)->delete(route('utenti.destroy', ['utenti' => $this->giorgio->id]))->assertSessionHasNoErrors();
    expect(Commento::query()->where('commentable_id', $comunicazione->id)->count())->toBe(2);

    // Lo studio toglie le persone: la comunicazione va al palazzo, con la discussione unica.
    $comunicazione->anagrafiche()->detach();
    $comunicazione = $comunicazione->fresh();
    $letti = RegoleCommenti::discussioniVisibili($this->maria->fresh(), $comunicazione, 'user')
        ->flatMap(fn (array $d) => RegoleCommenti::commentiInDiscussione($this->maria->fresh(), $comunicazione, $d, 'user'))
        ->pluck('corpo')->all();

    expect($letti)->not->toContain('Pagherò a rate')->not->toContain('Le mando il piano di rientro')
        ->and(Commento::query()->where('commentable_id', $comunicazione->id)->whereNull('discussione_user_id')->count())->toBe(0);
});

it('le notifiche di comunicazioni e segnalazioni partite dopo l\'eliminazione dell\'autore dicono «utente eliminato»', function () {
    $comunicazione = t6e_comunicazione($this->lucia);
    $segnalazione = Segnalazione::factory()->create(['created_by' => $this->lucia->id, 'condominio_id' => $this->roma->id]);
    $this->lucia->delete();
    $comunicazione = $comunicazione->fresh();
    $segnalazione = $segnalazione->fresh();

    foreach ([new NewComunicazioneNotification($comunicazione), new ApproveComunicazioneNotification($comunicazione),
        new UpdatedComunicazioneNotification($comunicazione), new NewSegnalazioneNotification($segnalazione),
        new ApproveSegnalazioneNotification($segnalazione), new UpdatedSegnalazioneNotification($segnalazione)] as $notifica) {
        $righe = implode(' ', $notifica->toMail($this->andrea)->introLines);
        expect($righe)->toContain(DocumentoResource::AUTORE_ELIMINATO);
    }
});

// Il commento resta in attesa anche se chi l'ha scritto cancella l'account mentre l'email «da moderare» aspetta in coda: l'email deve partire.
it('l\'email «da moderare» parte anche se l\'autore del commento si è eliminato nel frattempo', function () {
    $comunicazione = t6e_comunicazione($this->andrea);
    $commento = t6e_commento($this->giorgio, $comunicazione, 'Posso parlare io in assemblea?', ['stato' => 'in_attesa']);
    $this->giorgio->delete();

    $righe = implode(' ', (new \App\Notifications\Commenti\CommentoInAttesaNotification(Commento::findOrFail($commento->id)))->toMail($this->andrea)->introLines);

    expect($righe)->toContain(DocumentoResource::AUTORE_ELIMINATO);
});

it('la finestra dell\'eliminazione dice che cosa resta, nel profilo e nell\'elenco utenti', function () {
    expect(__('settings.delete_user.confirm_description'))->toContain('utente eliminato')
        ->and(__('users.dialogs.delete_user_description'))->toContain('utente eliminato');
});
