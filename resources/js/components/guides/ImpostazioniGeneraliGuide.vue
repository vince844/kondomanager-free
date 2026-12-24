<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina delle impostazioni generali, nella finestra che si apre di lato: per ogni impostazione della pagina che cosa fa, a chi si applica e
 * da dove parte, i due interruttori di questa installazione (portale dei condòmini e pianificatore interno) con i controlli per andare online, con la cancellazione delle aperture e che cosa si salva quando. Accanto a ogni frase, nel sorgente, la riga di codice che la prova
 * (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 *
 * In bianco e nero (decisione 1031), come la guida dell'elenco delle impostazioni (decisione 1029); in fondo, come si usa la pagina: la ricerca e «Annulla».
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { ChevronRight, Globe, Image, Laptop, MessagesSquare, Search, Settings2, ShieldCheck, UserPlus } from 'lucide-vue-next'

defineProps<{ open: boolean }>()
defineEmits(['update:open'])
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-impostazioni-generali">
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="mb-2 flex items-center gap-3">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><Settings2 class="size-5" aria-hidden="true" /></div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: impostazioni generali</SheetTitle>
          </div>
          <!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:162 «$userPreferences->open_condominio_on_login = $validated» -->
          <!-- prova: resources/js/components/GestionaleHeader.vue:91 «title: 'Condominio',» -->
          <!-- prova: resources/js/layouts/gestionale/StrutturaLayout.vue:72 «title: 'Impostazioni',» -->
          <SheetDescription class="text-sm text-muted-foreground">
            Valgono per tutto lo studio, tranne «Apri condominio al login», che vale solo per te. Le scelte di un solo condominio stanno nel suo menu «Condominio», alla scheda «Impostazioni».
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Laptop class="h-4 w-4" /> Questa installazione</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: app/Settings/GeneralSettings.php:34 «public bool $portale_condomini = true;» --><!-- prova: app/Http/Controllers/Comunicazioni/ComunicazioneController.php:236 «$portaleSpento = PortaleCondomini::spento();» --><!-- prova: app/Http/Controllers/Inviti/InvitoController.php:96 «if (PortaleCondomini::spento()) {» --><!-- prova: app/Http/Middleware/CheckUserRegistration.php:27 «if (PortaleCondomini::spento()) {» --><!-- prova: app/Http/Controllers/Users/UserReinviteController.php:57 «! RegoleAllegati::haPannello($user)» --><!-- prova: app/Http/Controllers/Documenti/DocumentoController.php:214 «$validated['is_published'] = false;» --><!-- prova: app/Traits/ScaricaEApprovaDocumento.php:75 «$documento->is_published = $documento->is_approved && ! $portaleSpento;» --><!-- prova: app/Http/Controllers/Documenti/DocumentiInBloccoController.php:61 «$d->is_published = ! $portaleSpento;» --><!-- prova: app/Http/Controllers/Documenti/DocumentoController.php:467 «if (! $portaleSpento) {» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Portale dei condòmini</strong>: di serie acceso. Spento, una comunicazione si salva come bozza, nessun condòmino la vede e non parte nessuna email; un documento caricato o approvato resta non pubblicato e non manda email, nemmeno con l’avviso via mail della modifica; inviti, reinvito dei condòmini e registrazione non partono.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:202 «Chi ha già un account entra ancora nel portale.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Chi ha già un account</strong> entra ancora nel portale, anche spento, e vede ciò che è già pubblicato.</span></li>
                <li class="flex gap-2"><!-- prova: app/Support/PortaleCondomini.php:14 «Accenderlo non pubblica e non manda» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Riaccenderlo</strong> non pubblica le bozze e non manda niente: si pubblicano una per una.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:223 «'chiave' => 'indirizzo',» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:230 «'chiave' => 'posta',» --><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:552 «v-if="form.portale_condomini && controlliPerAndareOnline.length"» --><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:190 «'Tutto a posto' : `${quantiDaSistemare.value} da sistemare`» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:259 «private static function consigliPerLIndirizzo(): array» --><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:578 «data-consigli» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Per andare online</strong>: da acceso, sotto gli interruttori, un cassetto che dice quanti controlli sono da sistemare. Aperto, ognuno ha un puntino verde (a posto) o ambra (da sistemare): l'indirizzo (si raggiunge da internet?), la posta (ha il suo server?) e il pianificatore. Per l'indirizzo dice anche come si sistema. Non bloccano: decidi tu.</span></li>
                <li class="flex gap-2"><!-- prova: app/Settings/GeneralSettings.php:37 «public bool $pianificatore_interno = false;» --><!-- prova: app/Settings/GeneralSettings.php:36 «mentre si usa il programma, dove non c'è un cron» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Pianificatore interno</strong>: di serie spento. Acceso, scadenze, promemoria e controllo degli aggiornamenti partono mentre usi il programma, senza un cron: serve sul tuo computer.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:197 «? 'contenitore' : 'interruttore';» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:194 «return 'installazione';» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:154 «self::modoDelPianificatoreInterno() === 'interruttore'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Con Docker l'interruttore è fermo: il pianificatore lo fa girare il contenitore. Dove lo gestisce chi gestisce l'installazione, l'interruttore non c'è.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Globe class="h-4 w-4" /> Il programma</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: app/Http/Middleware/SetLocaleMiddleware.php:32 «App::setLocale($locale);» --><!-- prova: app/Notifications/LocalizedNotification.php:42 «app(GeneralSettings::class)->language» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Lingua</strong>: una sola per tutti, non si sceglie utente per utente. Cambia le pagine tradotte e le email.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/app.ts:37 «${title} - ${appName}» --><!-- prova: app/Notifications/InviteUserNotification.php:58 «'appName' => config('app.name')» --><!-- prova: app/Notifications/NewUserEmailNotification.php:52 «'appName' => config('app.name')» --><!-- prova: app/Notifications/Users/AvvisoDiSicurezzaNotification.php:82 «'appName' => config('app.name')» --><!-- prova: app/Support/Email/NomeNelleEmail.php:32 «if ($studio !== '') {» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Nome</strong>: nella scheda del browser e nelle email di invito, benvenuto e sicurezza. In testa e in firma alle email vale solo se nelle stampe non è scritto il nome dello studio.</span></li>
                <li class="flex gap-2"><!-- prova: app/Helpers/RedirectHelper.php:75 «$user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value])» --><!-- prova: app/Helpers/RedirectHelper.php:80 «return route('admin.gestionale.index'» --><!-- prova: app/Http/Requests/Settings/CreateImpostazioniGeneraliRequest.php:65 «'required_if:open_condominio_on_login,true'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Apri condominio al login</strong>: solo per te. Acceso, se sei amministratore o collaboratore dopo l'accesso entri nel «Condominio predefinito» invece che nella dashboard; senza sceglierlo non si salva.</span></li>
                <li class="flex gap-2"><!-- prova: app/Traits/PaginaElenco.php:84 «app(GeneralSettings::class)->default_per_page» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:75 «il portale condòmino non ha un selettore» --><!-- prova: app/Http/Controllers/Gestionale/Movimenti/ScritturaContabileController.php:83 «predefinito: 20» --><!-- prova: app/Http/Controllers/Gestionale/Movimenti/RegistroContabilitaController.php:57 «predefinito: 20» --><!-- prova: app/Http/Controllers/Gestionale/Movimenti/MastrinoController.php:47 «predefinito: 20» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Righe per pagina</strong>: il numero vale dove non hai ancora scelto; nel gestionale ognuno lo cambia elenco per elenco (il portale non ha il selettore). Libro giornale, registro di contabilità e mastrini partono da 20.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Image class="h-4 w-4" /> Il logo online</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: resources/js/layouts/auth/AuthCardLayout.vue:46 «max-h-12 max-w-[260px]» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Logo delle pagine di accesso</strong>: sopra la card dell’accesso, della registrazione e della password dimenticata, alto al massimo 48 pixel e senza deformarlo. Nel tema scuro sta su un fondo bianco.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Frontend/WelcomeController.php: «perLePagine()['icona']» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Icona del menu</strong>: quadrata, nel menu del gestionale e del portale e in alto nella pagina iniziale, al posto del «Km». Si vede a 32 pixel: meglio il disegno senza le scritte.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniLogoOnlineController.php:73 «$togli === $campo» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Si salvano da soli</strong>: appena scegli il file, senza «Salva impostazioni». «Togli» rimette il «Km» di KondoManager.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Requests/Settings/AggiornaLogoOnlineRequest.php:38 «mimes:jpeg,png,jpg» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniLogoOnlineController.php:38 «800» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniLogoOnlineController.php:39 «256» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>PNG o JPG</strong>: il programma li riscrive più piccoli, 800 pixel il logo e 256 l’icona. Sono separati dal logo delle stampe: cambiarne uno non tocca l’altro.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/layouts/auth/AuthCardLayout.vue:73 «<NotaDiLicenza />» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>La nota «KondoManager»</strong> con il collegamento ai sorgenti, in fondo alle pagine, resta sempre: la chiede la licenza.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><UserPlus class="h-4 w-4" /> Chi si registra</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: routes/auth.php:19 «'CheckUserRegistration'» --><!-- prova: resources/js/pages/Welcome.vue:56 «:registrazioni-aperte="can_register"» --><!-- prova: resources/js/pages/auth/Login.vue:94 «v-if="$page.props.can_register"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Registrazione utenti</strong>: accesa, ci si registra dalla pagina iniziale e da quella di accesso. A portale dei condòmini spento resta chiusa.</span></li>
                <li class="flex gap-2"><!-- prova: app/Services/UserRegistrationService.php:64 «if ($daUnInvito && ! in_array($nome, Role::concedibiliDaTutti(), true))» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Ruolo dei nuovi utenti</strong>: lo riceve chi si registra dal sito; chi accetta un invito lo riceve solo se è «utente» o «fornitore», altrimenti riceve «utente».</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Requests/Settings/CreateImpostazioniGeneraliRequest.php:83 «hasRole(Role::AMMINISTRATORE->value)» --><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:108 «ConfermaPasswordRecente::scaduta($request)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il ruolo lo cambia solo un amministratore</strong>. Cambiarlo, o accendere la registrazione con un ruolo diverso da «utente» e «fornitore», può chiedere di ridigitare la password.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MessagesSquare class="h-4 w-4" /> Segnalazioni, comunicazioni e allegati</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: app/Support/Commenti/RegoleCommenti.php:459 «if (self::haPannello($user) && (» --><!-- prova: app/Support/Commenti/RegoleCommenti.php:473 «return 'in_attesa';» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Commenti in moderazione</strong>: acceso, i commenti aspettano l'approvazione, tranne quelli di chi dal pannello li può approvare o pubblicare.</span></li>
                <li class="flex gap-2"><!-- prova: app/Settings/GeneralSettings.php:19 «$commenti_segnalazioni_moderati_di_serie = false» --><!-- prova: app/Settings/GeneralSettings.php:20 «$commenti_comunicazioni_moderati_di_serie = true» --><!-- prova: app/Models/Segnalazione.php:93 «->commenti_moderati = app» --><!-- prova: app/Models/Comunicazione.php:87 «->commenti_moderati = app» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Gli interruttori sono due: <strong>segnalazioni</strong> (di serie spento) e <strong>comunicazioni</strong> (di serie acceso). Valgono per gli elementi nuovi; ognuno si cambia dalla sua scheda.</span></li>
                <li class="flex gap-2"><!-- prova: app/Support/Allegati/RegoleAllegati.php:195 «self::permesso($elemento, 'approva')» --><!-- prova: app/Settings/GeneralSettings.php:21 «$allegati_moderati_di_serie = true» --><!-- prova: app/Models/Segnalazione.php:99 «->allegati_moderati = app» --><!-- prova: app/Settings/GeneralSettings.php:22 «$allegati_massimo_per_elemento = 5» --><!-- prova: app/Http/Requests/Settings/CreateImpostazioniGeneraliRequest.php:35 «min:1|max:50» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Allegati</strong>: in moderazione di serie per gli elementi nuovi, tranne quelli di chi li può approvare. Quanti file al massimo per elemento: da 1 a 50 (di serie 5).</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Resources/Portale/SegnalazionePortaleResource.php:37 «segnalazioni_assegnazione_visibile_nel_portale» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Chi segue la segnalazione</strong>: acceso, il condòmino ne legge il nome nel portale.</span></li>
                <li class="flex gap-2"><!-- prova: app/Support/Segnalazioni/AssegnazioneSegnalazioni.php:147 «$campi['stato'] = 'in lavorazione';» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Assegnata, «in lavorazione»</strong>: acceso, una segnalazione aperta cambia stato da sola quando la assegni.</span></li>
                <li class="flex gap-2"><!-- prova: app/Support/Comunicazioni/LettureComunicazione.php:41 «comunicazioni_registra_aperture» --><!-- prova: lang/it/impostazioni.php:376 «il condòmino ne è avvisato sotto la comunicazione» --><!-- prova: lang/it/impostazioni.php:377 «conviene sentire chi segue la privacy» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Aperture delle comunicazioni</strong>: acceso, il programma segna quando un condòmino apre nel portale, e il condòmino lo legge sotto la comunicazione. È un dato personale: senti chi segue la privacy.</span></li>
                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:320 «LettureComunicazione::cancellaAperture();» --><!-- prova: app/Support/Comunicazioni/LettureComunicazione.php:320 «update(['aperta_il' => null]);» --><!-- prova: lang/it/impostazioni.php:384 «Le prese visione restano.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Cancella le aperture registrate»</strong>: agisce subito, dopo la conferma, su tutte le comunicazioni: non si recuperano, e le prese visione restano.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ShieldCheck class="h-4 w-4" /> Sicurezza ed errori</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: app/Settings/GeneralSettings.php:31 «$due_fattori_obbligatoria_pannello = false» --><!-- prova: app/Http/Middleware/DueFattoriPerIlPannello.php:82 «return redirect()->route('two-factor.show');» --><!-- prova: app/Http/Middleware/DueFattoriPerIlPannello.php:111 «return self::obbligatoria() && self::entraNelPannello($user);» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Verifica in due passaggi</strong>: di serie spenta. Accesa, chi entra nel pannello la attiva prima di lavorare, anche tu, e non può toglierla. Condòmini e fornitori non cambiano.</span></li>
                <li class="flex gap-2"><!-- prova: app/Settings/GeneralSettings.php:28 «$errori_avviso_dalla_pagina = true» --><!-- prova: app/Http/Controllers/System/AvvisoDellErroreController.php:94 «$compito->avvisato($volta, $utente);» --><!-- prova: app/Http/Controllers/System/AvvisoDellErroreController.php:124 «PreferenzeDegliAvvisi::soloAccesi(User::query(), ErroreAvvisatoNotification::TIPO)» --><!-- prova: lang/it/errors.php:45 «'Avvisa lo studio'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Avvisa lo studio</strong>: di serie acceso. Condòmini e fornitori hanno «Avvisa lo studio» sulla pagina d'errore: arriva un compito in «Da fare», e un'email a chi l'ha accesa nelle sue notifiche.</span></li>
                <li class="flex gap-2"><!-- prova: app/Support/Errori/PaginaDiErrore.php:112 «hasRole('collaboratore')» --><!-- prova: lang/it/errors.php:46 «'Avvisa l'amministratore'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Spento, condòmini e fornitori vedono il codice dell'errore da comunicarti. I collaboratori dello studio tengono «Avvisa l'amministratore» anche da spento.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Search class="h-4 w-4" /> Usare la pagina</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:488 «data-campo="filtra-impostazioni"» --><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:282 «normalize('NFD')» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>La ricerca</strong> in alto lascia le righe che hanno la parola nel titolo o nella spiegazione; se la parola è solo nel titolo di un riquadro, restano tutte le sue righe. Maiuscole e accenti non contano.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:506 «data-conteggio-impostazioni» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il numero a destra dice quante impostazioni restano; la × svuota la ricerca. Cercare non cambia niente di ciò che si salva.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:873 «data-azione="annulla-basso"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Annulla»</strong>, in basso accanto a «Salva impostazioni», torna all'elenco delle impostazioni senza salvare.</span></li>
                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:423 «`Impostazioni salvate alle ${oraDiAdesso()}`» --><!-- prova: resources/js/pages/impostazioni/impostazioniGenerali.vue:405 «esito.dati === datiDelModulo()» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Dopo il salvataggio</strong> la barra in basso dice che le impostazioni sono salvate e a che ora, finché non cambi altro; se il server non salva, lo dice lì in rosso.</span></li>
              </ul>
            </div>
          </section>

          <!-- prova: app/Http/Controllers/Impostazioni/ImpostazioniGeneraliController.php:158 «$settings->save();» -->
          <!-- prova: app/Services/RegistroModifiche/ImpostazioniNelRegistro.php:21 «'general' => ['Impostazioni generali', 'impostazioni_generali']» -->
          <!-- prova: app/Services/RegistroModifiche/CatalogoDelRegistro.php:148 «Models\UserPreference::class => 'preferenze personali dell'interfaccia'» -->
          <p class="text-xs text-slate-500 dark:text-slate-400">Gli interruttori e i campi cambiano solo con «Salva impostazioni». La «Storia» in alto dice chi ha cambiato che cosa; non registra «Apri condominio al login», che è tua, né la cancellazione delle aperture.</p>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
