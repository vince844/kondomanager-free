<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il telaio del portale in tutte le pagine del condòmino (compito 2, giro di correzioni 1, parte V; Vincenzo, 22/11/2026: «i
 * lavori che abbiamo fatto sul menu orizzontale e laterale si dovrebbero propagare anche alle altre pagine perchè in questo
 * momento non è uniforme»).
 *
 * Le pagine rifatte (la Casa, «La mia posizione», le assemblee, la scheda della segnalazione) hanno il telaio nuovo; le altre
 * pagine del condòmino avevano ancora il layout dello studio, e passando dall'una all'altra cambiava il menu. Qui cambia
 * solo il telaio, non il contenuto: le pagine si rifanno con i loro compiti (la bacheca, le segnalazioni, i documenti e
 * l'agenda, il profilo).
 * - Le pagine **solo del condòmino** usano `PortaleLayout` al posto di `AppLayout`.
 * - Le pagine **condivise con lo studio** (la comunicazione aperta, le impostazioni) usano `TelaioSecondoIlRuolo`, che dà il
 *   telaio del portale al condòmino e il layout di sempre allo studio.
 * - Una pagina nuova che un controller del condòmino apre deve stare in uno dei due elenchi: la guardia legge i controller.
 *
 * Nel core (1.13.0-beta.5, tappa 12c) gli elenchi seguono le pagine che ci sono: gli elenchi e le schede di prima del condòmino
 * (`ComunicazioniList`, `CategorieList`, `DocumentiList`, `EventiList`, `SegnalazioniList`, `SegnalazioniView`) sono tolti con la 12b, e
 * `SegnalazioniNew` con la 12c, perché «Nuova segnalazione» è la finestra dell'elenco; le pagine nuove della bacheca, delle segnalazioni,
 * dell'agenda e dei documenti sono fra quelle già fatte. Restano nel telaio del portale i sette moduli e il benvenuto.
 */

/** Le pagine che apre solo il condòmino. */
function portaleTelaioPagineDelCondomino(): array
{
    return [
        'portale/Benvenuto',
        'comunicazioni/user/ComunicazioniNew', 'comunicazioni/user/ComunicazioniEdit',
        'documenti/user/DocumentiNew', 'documenti/user/DocumentiEdit',
        'eventi/user/EventiNew', 'eventi/user/EventiEdit',
        'segnalazioni/user/SegnalazioniEdit',
    ];
}

/** Le pagine che il condòmino e lo studio condividono. */
function portaleTelaioPagineCondivise(): array
{
    return ['comunicazioni/ComunicazioniView', 'settings/Profile', 'settings/Password', 'settings/TwoFactor', 'settings/Notifications', 'settings/Appearance'];
}

/** Le pagine che hanno già il telaio nuovo, o che il compito non tocca (la dashboard di oggi, protetta). */
function portaleTelaioPagineGiaFatte(): array
{
    return ['portale/Casa', 'portale/posizione/Posizione', 'portale/assemblee/Elenco', 'portale/assemblee/Assemblea', 'portale/segnalazioni/Segnalazione', 'dashboard/UserDashboard',
        'portale/bacheca/Bacheca', 'portale/bacheca/Comunicazione', 'portale/segnalazioni/Elenco', 'portale/agenda/Agenda', 'portale/documenti/Documenti',
        'portale/documenti/Cartella'];
}

function portaleTelaioSorgente(string $pagina): string
{
    $file = resource_path("js/pages/{$pagina}.vue");
    expect(is_file($file))->toBeTrue("Manca resources/js/pages/{$pagina}.vue.");

    return file_get_contents($file);
}

test('le pagine solo del condòmino stanno nel telaio del portale, non in quello dello studio', function () {
    $sbagliate = [];
    foreach (portaleTelaioPagineDelCondomino() as $pagina) {
        $sorgente = portaleTelaioSorgente($pagina);
        if (! str_contains($sorgente, '@/layouts/PortaleLayout.vue') || str_contains($sorgente, '@/layouts/AppLayout.vue')) {
            $sbagliate[] = $pagina;
        }
    }

    expect($sbagliate)->toBe([], 'Senza il telaio del portale: ' . implode(', ', $sbagliate));
});

test('le pagine condivise con lo studio scelgono il telaio secondo chi entra', function () {
    $sbagliate = [];
    foreach (portaleTelaioPagineCondivise() as $pagina) {
        $sorgente = portaleTelaioSorgente($pagina);
        if (! str_contains($sorgente, '@/layouts/TelaioSecondoIlRuolo.vue')
            || str_contains($sorgente, '@/layouts/AppLayout.vue')
            || str_contains($sorgente, '@/layouts/PortaleLayout.vue')) {
            $sbagliate[] = $pagina;
        }
    }

    expect($sbagliate)->toBe([], 'Senza il telaio secondo chi entra: ' . implode(', ', $sbagliate));
});

test('ogni pagina che un controller del condòmino o delle impostazioni apre è in uno degli elenchi', function () {
    $controller = array_merge(
        glob(app_path('Http/Controllers/*/Utenti/*Controller.php')),
        glob(app_path('Http/Controllers/Settings/*Controller.php')),
        [app_path('Http/Controllers/Notifications/NotificationPreferenceController.php'), app_path('Http/Controllers/Dashboard/UserDashboardController.php')],
    );
    $conosciute = array_merge(portaleTelaioPagineDelCondomino(), portaleTelaioPagineCondivise(), portaleTelaioPagineGiaFatte());
    $mancano = [];
    foreach ($controller as $file) {
        preg_match_all('/Inertia::render\(\s*[\'"]([^\'"]+)[\'"]/', file_get_contents($file), $m);
        foreach ($m[1] as $pagina) {
            if (! in_array($pagina, $conosciute, true)) {
                $mancano[] = basename($file) . ": {$pagina}";
            }
        }
    }

    expect($controller)->not->toBe([]);
    expect($mancano)->toBe([], 'Pagine del condòmino senza telaio deciso: ' . implode('; ', $mancano));
});

test('il telaio secondo chi entra c\'è, e usa la regola del programma per riconoscere il condòmino', function () {
    $file = resource_path('js/layouts/TelaioSecondoIlRuolo.vue');
    expect(is_file($file))->toBeTrue('Manca resources/js/layouts/TelaioSecondoIlRuolo.vue.');
    $sorgente = file_get_contents($file);

    expect($sorgente)->toContain('@/composables/permissions');
    expect($sorgente)->toContain('getRolePrefix');
    expect($sorgente)->toContain('@/layouts/PortaleLayout.vue');
    expect($sorgente)->toContain('@/layouts/AppLayout.vue');
});
