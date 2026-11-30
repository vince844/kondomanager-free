<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I testi che dicono chi fa partire i lavori in attesa (la coda) dicono la stessa cosa del codice.
 *
 * - `.env.example`: il commento sopra `SCHEDULE_QUEUE_WORKER=false` dice che `false` è il valore di serie, non che `true` lo sia.
 * - La guida del cron nelle impostazioni (`CronSetupGuide.vue`): la scheda «Su questo computer», le due righe di cPanel come Plesk, e cron-job.org che fa
 *   partire anche i lavori in attesa.
 * - La guida Plesk del repository non dice più che `true` è il valore di serie.
 */

it('il commento di `.env.example` dice che `false` è il valore di serie, e chi fa partire i lavori in attesa', function () {
    $env = file_get_contents(base_path('.env.example'));
    preg_match('/((?:^#.*\n)+)SCHEDULE_QUEUE_WORKER=false$/m', $env, $blocco);

    expect($blocco)->not->toBeEmpty();
    $commento = preg_replace('/\s+/', ' ', str_replace('#', ' ', $blocco[1]));
    expect($commento)->toContain('Il valore di serie è false')
        ->toContain('la seconda riga delle guide cPanel e Plesk')
        ->toContain('«Pianificatore interno» in Impostazioni generali')
        ->not->toContain('true è il default');
    expect(file_get_contents(config_path('app.php')))->toContain("'scheduler_queue_worker' => env('SCHEDULE_QUEUE_WORKER', false)");
});

it('la guida del cron nelle impostazioni ha la scheda «Su questo computer», le due righe di cPanel e i lavori in attesa con cron-job.org', function () {
    $guida = preg_replace('/\s+/', ' ', file_get_contents(resource_path('js/components/guides/CronSetupGuide.vue')));

    expect($guida)->toContain('<TabsTrigger value="locale">Su questo computer</TabsTrigger>')
        ->toContain('href="/impostazioni/generali#pianificatore-interno"')
        ->toContain('Riga 1 — Pianificatore')
        ->toContain('Riga 2 — Lavori in attesa')
        ->toContain('/usr/local/bin/php /home/tuosito/public_html/artisan queue:work --stop-when-empty --max-time=55 --tries=3')
        ->toContain('Con la stessa chiamata partono anche i <strong>lavori in attesa</strong>')
        ->not->toContain('Queue worker (e-mail, rate)')
        ->not->toMatch('/text-\[1[01]px\]/');
});

it('la guida Plesk del repository non dice più che `true` è il valore di serie', function () {
    $guida = file_get_contents(base_path('docs/plesk_cronjob_guide.md'));

    expect($guida)->not->toContain('Contiene affermazioni false')
        ->not->toContain('default nella distro')
        ->not->toContain('Con il flag a `true` (default)')
        ->toContain('SCHEDULE_QUEUE_WORKER=false  # valore di serie');
});
