<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La scheda del fornitore nella grafica nuova (decisione 947): ciò che le pagine chiedono al server.
 *
 * Verifica:
 * - la testa della scheda (`testa`, da `TestaDelFornitore`) uguale in tutte le schede, con la categoria e i numeri delle
 *   schede: referenti, debiti pregressi, documenti;
 * - «Referenti»: l'elenco con il ruolo scritto per esteso e «ha un accesso»; le persone da aggiungere arrivano solo
 *   quando si apre la finestra (`only: ['anagrafiche']`), senza chi è già referente; l'indirizzo `create` apre la
 *   pagina con la finestra già aperta;
 * - «Situazione debitoria»: i condomini della finestra arrivano solo quando la si apre, con il nome dell'esercizio
 *   aperto dove va il debito;
 * - le categorie: accanto a ogni fornitore della categoria c'è il comune.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaFornitore;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Saldo;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $admin = User::factory()->create();
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $this->actingAs($admin);

    $this->idraulico = CategoriaFornitore::create(['name' => 'Idraulico']);
    $this->fornitore = Fornitore::create([
        'ragione_sociale' => 'Idraulica Tevere S.r.l.', 'stato' => 'attivo', 'giorni_scadenza' => 30,
        'modalita_pagamento_default' => 'bonifico', 'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100,
        'categoria_id' => $this->idraulico->id, 'partita_iva' => '01234567890', 'codice_fiscale' => '01234567890',
        'comune' => 'Roma',
    ]);

    $this->mario = Anagrafica::create(['nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1', 'email' => 'mario@esempio.it']);
    $this->anna = Anagrafica::create(['nome' => 'Anna Bianchi', 'indirizzo' => 'Via Po 2']);
    $this->fornitore->referenti()->attach($this->mario->id, ['ruolo' => 'tecnico']);

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);
    Esercizio::factory()->create(['condominio_id' => $this->aurora->id, 'nome' => '2025', 'stato' => 'chiuso', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
    Esercizio::factory()->create(['condominio_id' => $this->aurora->id, 'nome' => '2026', 'stato' => 'aperto', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
});

it('la testa è la stessa in tutte le schede, con la categoria e i numeri', function () {
    $this->fornitore->documenti()->create([
        'name' => 'DURC 2026', 'path' => 'documenti/durc.pdf', 'mime_type' => 'application/pdf', 'file_size' => 20,
        'is_published' => true, 'is_approved' => true,
    ]);

    $attesa = fn (Assert $page) => $page
        ->where('testa.id', $this->fornitore->id)
        ->where('testa.ragione_sociale', 'Idraulica Tevere S.r.l.')
        ->where('testa.categoria', 'Idraulico')
        ->where('testa.partita_iva', '01234567890')
        ->where('testa.conteggi', ['referenti' => 1, 'debiti' => 0, 'documenti' => 1]);

    $f = $this->fornitore->id;
    $this->get(route('admin.fornitori.show', $f))->assertOk()->assertInertia(fn (Assert $page) => $attesa($page->component('fornitori/FornitoriView')));
    $this->get(route('admin.fornitori.anagrafiche.index', $f))->assertOk()->assertInertia(fn (Assert $page) => $attesa($page));
    $this->get(route('admin.fornitori.situazione-debitoria.index', $f))->assertOk()->assertInertia(fn (Assert $page) => $attesa($page));
    $this->get(route('admin.fornitori.documenti.index', $f))->assertOk()->assertInertia(fn (Assert $page) => $attesa($page));
});

it('«Referenti»: il ruolo per esteso, e le persone da aggiungere solo quando si apre la finestra', function () {
    $this->get(route('admin.fornitori.anagrafiche.index', $this->fornitore->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('fornitori/anagrafiche/AnagraficheList')
            ->where('apriAggiunta', false)
            ->has('referenti', 1)
            ->where('referenti.0.nome', 'Mario Rossi')
            ->where('referenti.0.ruolo', 'Tecnico')
            ->where('referenti.0.email', 'mario@esempio.it')
            ->where('referenti.0.ha_accesso', false)
            ->missing('anagrafiche')
            ->reloadOnly('anagrafiche', fn (Assert $reload) => $reload
                ->has('anagrafiche', 1)
                ->where('anagrafiche.0.id', $this->anna->id)
                ->where('anagrafiche.0.indirizzo', 'Via Po 2')));
});

it('«Aggiungi referente» da un indirizzo: la pagina dei referenti con la finestra già aperta', function () {
    $this->get(route('admin.fornitori.anagrafiche.create', $this->fornitore->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('fornitori/anagrafiche/AnagraficheList')
            ->where('apriAggiunta', true)
            ->has('anagrafiche', 1)
            ->where('anagrafiche.0.nome', 'Anna Bianchi'));
});

it('«Situazione debitoria»: i condomini solo quando si apre la finestra, con l\'esercizio aperto', function () {
    Saldo::create([
        'condominio_id' => $this->aurora->id, 'fornitore_id' => $this->fornitore->id, 'saldo_iniziale' => -38000,
        'esercizio_id' => Esercizio::where('condominio_id', $this->aurora->id)->where('stato', 'aperto')->value('id'),
    ]);

    $this->get(route('admin.fornitori.situazione-debitoria.index', $this->fornitore->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('testa.conteggi.debiti', 1)
            ->missing('condomini')
            ->reloadOnly('condomini', fn (Assert $reload) => $reload
                ->has('condomini', 2)
                ->where('condomini.0.nome', 'Aurora')
                ->where('condomini.0.esercizio_aperto', '2026')
                ->where('condomini.1.nome', 'Platani')
                ->where('condomini.1.esercizio_aperto', null)));
});

it('le categorie: accanto a ogni fornitore il comune', function () {
    $this->get(route('admin.categorie-fornitore.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            // Le categorie di serie arrivano con l'installazione: si cerca quella della prova.
            ->where('categorie', fn ($categorie) => collect($categorie)->firstWhere('id', $this->idraulico->id)['fornitori']
                === [['id' => $this->fornitore->id, 'nome' => 'Idraulica Tevere S.r.l.', 'indirizzo' => null, 'comune' => 'Roma',
                    'url' => route('admin.fornitori.show', $this->fornitore->id)]]));
});
