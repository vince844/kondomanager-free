<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Guida della sezione «Utenti e accessi».
 *
 * Nasce con la beta.55, che ha reso efficace la sospensione e ha introdotto le regole su chi può
 * concedere quale ruolo: erano comportamenti nuovi e nessuna superficie li spiegava. La guida
 * in-app è quella che legge **chi sta usando il programma in quel momento**, quindi è il primo
 * posto dove un cambio di regola va raccontato, non l'ultimo.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import {
  UsersRound, ChevronRight, ShieldCheck, MonitorX, KeyRound, Send, Filter, TriangleAlert, ListChecks,
} from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0">
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="flex items-center gap-3 mb-2">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
              <UsersRound class="size-5" aria-hidden="true" />
            </div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: utenti e accessi</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">
            Chi entra nel programma, con quali poteri, e cosa succede davvero quando sospendi qualcuno.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <!-- 1 — Utente non è anagrafica -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Un utente non è un'anagrafica</h3>
            <p class="mb-3">
              L'<strong>anagrafica</strong> è la persona: quella che possiede un'unità, riceve il riparto e paga le rate. L'<strong>utente</strong> è un accesso al programma. Le due cose si collegano — un condòmino che vuole entrare nel portale ha bisogno di entrambe — ma restano separate, e la maggior parte delle anagrafiche non ha nessun utente collegato.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Eliminare un utente <strong>non</strong> cancella la sua anagrafica: i dati contabili restano intatti.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Un'anagrafica può essere collegata a <strong>un solo utente</strong>: se provi a riusarla, il programma te lo dice e ti nomina chi la sta già usando.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 2 — I ruoli -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I quattro ruoli di sistema</h3>
            <p class="mb-3">
              Il ruolo è il pacchetto di permessi che una persona si porta dietro. Quelli di sistema non si possono modificare né cancellare — è voluto: sono il pavimento su cui poggia tutto il resto. L'amministratore può però creare ruoli su misura e comporli permesso per permesso: le pagine dei ruoli sono solo sue.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-indigo-600 dark:text-indigo-400">
                  <ShieldCheck class="w-4 h-4" />
                  <h4 class="font-bold">Amministratore</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Tutti i permessi. È l'unico che governa gli accessi degli altri.</p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-emerald-600 dark:text-emerald-400">
                  <ShieldCheck class="w-4 h-4" />
                  <h4 class="font-bold">Collaboratore</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Lavora nello studio: crea e corregge le utenze di condòmini e fornitori, anagrafiche, condomini, comunicazioni.</p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-slate-600 dark:text-slate-400">
                  <UsersRound class="w-4 h-4" />
                  <h4 class="font-bold">Utente</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Il condòmino: vede il proprio, apre segnalazioni, commenta.</p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-amber-600 dark:text-amber-400">
                  <UsersRound class="w-4 h-4" />
                  <h4 class="font-bold">Fornitore</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Vede e commenta le segnalazioni che lo riguardano, niente di più.</p>
              </div>
            </div>
          </section>

          <!-- 3 — Chi concede cosa -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Chi può concedere quale ruolo</h3>
            <div class="mb-3 divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
              <div class="grid gap-1 p-3 sm:grid-cols-[10rem_1fr] sm:gap-3">
                <p class="font-bold text-slate-900 dark:text-white">Utente e fornitore</p>
                <p>Chi non è amministratore — il collaboratore, o un ruolo su misura con i permessi degli utenti — assegna solo questi ruoli: creare e correggere le utenze dei condòmini e dei fornitori è il suo mestiere.</p>
              </div>
              <div class="grid gap-1 p-3 sm:grid-cols-[10rem_1fr] sm:gap-3">
                <p class="font-bold text-slate-900 dark:text-white">Gli altri ruoli</p>
                <p>Amministratore, collaboratore e i ruoli su misura governano l'installazione: li assegna solo un amministratore, e nella tendina degli altri non compaiono.</p>
              </div>
            </div>
            <ul class="mb-4 list-disc space-y-2 pl-5">
              <li>Per lo stesso motivo chi non è amministratore gestisce solo gli account che hanno i ruoli <strong>utente</strong> e <strong>fornitore</strong> e nessun permesso aggiuntivo che lui non ha.</li>
              <li>Gli altri account li gestisce solo l'amministratore: chi non lo è non ne apre la scheda e non li sospende, non li riattiva, non invia loro di nuovo l'accesso, non li elimina e non ne cambia la verifica dell'email, e nell'elenco quei comandi non compaiono.</li>
              <li>Vale anche per il proprio account del collaboratore: nome ed email si cambiano nelle impostazioni, in «Profilo», e la password in «Password».</li>
            </ul>
            <p class="mb-2"><strong>Dare poteri chiede la password.</strong> Queste azioni ti chiedono di ridigitarla, se non l'hai fatto negli ultimi quindici minuti:</p>
            <ul class="mb-2 list-disc space-y-1 pl-5">
              <li>concedere un ruolo diverso da utente e fornitore o un permesso aggiuntivo (tranne quelli sui propri contenuti);</li>
              <li>cambiare l'email di un account che non è solo utente o fornitore o che ha un permesso aggiuntivo (tranne quelli sui propri contenuti);</li>
              <li>creare o modificare un ruolo su misura;</li>
              <li>cambiare il ruolo predefinito dei nuovi utenti e accendere la registrazione pubblica quando quel ruolo non è utente o fornitore.</li>
            </ul>
            <p class="mb-3">La password si ridigita in una finestra sulla stessa pagina: quello che hai scritto resta nel modulo e, dopo la conferma, il salvataggio riparte da solo.</p>
            <ul class="mb-3 list-disc space-y-2 pl-5">
              <li>Un invito del modulo «Inviti» non dà poteri: chi lo accetta riceve il ruolo predefinito dei nuovi utenti solo se è utente o fornitore, altrimenti riceve utente.</li>
              <li>L'email di attivazione di un account già creato, anche quella di «Invia di nuovo l'accesso», non cambia il ruolo: l'account tiene quello che ha.</li>
              <li>Un altro ruolo si assegna dalla sua scheda, con le regole qui sopra.</li>
            </ul>
            <div class="flex gap-3 p-4 bg-amber-50 dark:bg-amber-900/20 rounded-xl border border-amber-200 dark:border-amber-800">
              <KeyRound class="w-5 h-5 text-amber-600 shrink-0" />
              <div>
                Vale anche per i <strong>permessi singoli</strong>: nessuno può concedere un permesso che non ha lui stesso. Se stai modificando qualcuno che ha permessi che tu non possiedi, quelli restano dove sono — salvare la sua scheda non glieli toglie.
              </div>
            </div>
          </section>

          <!-- 4 — La sospensione -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Sospendere: cosa succede davvero</h3>
            <p class="mb-3">
              Sospendere <strong>chiude la porta subito</strong>. Non è un promemoria e non aspetta il prossimo accesso: chi è collegato in quel momento si ritrova alla schermata di ingresso alla prima pagina che apre, e da lì non rientra finché non lo riattivi.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Vale su <strong>tutte le porte</strong>: accesso normale, doppia autenticazione, e la sessione già aperta.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Non cancella niente: anagrafica, documenti, segnalazioni e storico restano al loro posto. È una porta chiusa, non una gomma.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Riattivare è un clic sulla stessa riga, e la persona rientra con tutto quello che aveva prima.</span>
                </li>
              </ul>
            </div>
            <div class="flex gap-3 mt-3 p-4 bg-slate-50 dark:bg-slate-800/50 rounded-xl border">
              <MonitorX class="w-5 h-5 text-rose-600 shrink-0" />
              <div>
                Sospendere è un potere a sé: richiede il permesso <strong>«Sospendi utenti»</strong>, che di partenza ha solo l'amministratore. Chi non ce l'ha non vede nemmeno la voce nel menù.
              </div>
            </div>
          </section>

          <!-- 5 — L'ultimo amministratore -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">L'ultimo amministratore non si tocca</h3>
            <div class="flex gap-3 p-4 bg-rose-50 dark:bg-rose-900/20 rounded-xl border border-rose-200 dark:border-rose-800">
              <TriangleAlert class="w-5 h-5 text-rose-600 shrink-0" />
              <div>
                Se resta un solo amministratore attivo, il programma non ti lascia sospenderlo, eliminarlo né cambiargli ruolo — e nessuno può fare nessuna di queste tre cose <strong>a sé stesso</strong>. Da un'installazione senza amministratori non si esce dall'interfaccia: servirebbe intervenire sul database.
              </div>
            </div>
            <p class="mt-3">
              Se devi passare la mano, l'ordine è: crei o promuovi il nuovo amministratore <em>prima</em>, e solo dopo togli i poteri a quello vecchio.
            </p>
          </section>

          <!-- 6 — Reinvito -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Inviare di nuovo l'accesso azzera la password</h3>
            <div class="flex gap-3 p-4 bg-slate-50 dark:bg-slate-800/50 rounded-xl border">
              <Send class="w-5 h-5 text-indigo-600 shrink-0" />
              <div>
                «Invia di nuovo l'accesso» rimanda l'email di attivazione e <strong>svuota la password attuale</strong>: è utile per chi non è mai riuscito a entrare, ma su un utente attivo lo lascia fuori finché non ne imposta una nuova dal link ricevuto. Non è un semplice sollecito.
              </div>
            </div>
            <p class="mt-3">
              Il link dell'email vale tre giorni, e solo per l'utente com'era quando è partito: se dopo l'invio correggi l'email o il nome, sospendi o riattivi l'utente o ne cambi la verifica, quel link non vale più, e chi lo apre torna al login con un avviso. Basta un nuovo «Invia di nuovo l'accesso», che rende non più valido anche ogni link mandato prima.
            </p>
          </section>

          <!-- 7 — Trovare qualcuno -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Trovare qualcuno nell'elenco</h3>
            <div class="flex gap-3 p-4 bg-slate-50 dark:bg-slate-800/50 rounded-xl border">
              <Filter class="w-5 h-5 text-indigo-600 shrink-0" />
              <div>
                Oltre alla ricerca per nome puoi filtrare per <strong>ruolo</strong> e, dentro «Filtri», per <strong>stato</strong>, <strong>email</strong> e <strong>data di registrazione</strong>, il giorno in cui l'account è nato. I filtri si combinano fra loro. Lavorano sull'archivio intero e non sulle righe della pagina che stai guardando: «tutti i sospesi» è tutti, anche quelli che stanno a pagina otto.
              </div>
            </div>
          </section>

          <!-- 8 — Chi resta fuori da un invito (Coda 945, decisioni 991, 992 e 994) -->
          <section data-sezione-guida="inviti-esito">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Chi resta fuori da un invito</h3>
            <div class="flex gap-3 p-4 bg-slate-50 dark:bg-slate-800/50 rounded-xl border">
              <Send class="w-5 h-5 text-indigo-600 shrink-0" />
              <div>
                Ogni indirizzo ha il suo esito: chi può ricevere l'invito lo riceve, anche se un altro della lista resta fuori. Dopo l'invio, se qualcuno è rimasto fuori, si apre un cassetto che dice com'è andata, indirizzo per indirizzo. Chiuso il cassetto, «Vedi com'è andata» nella riga sopra l'elenco lo riapre.
              </div>
            </div>
            <div class="mt-3 bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Ha già un account</strong>: resta fuori, perché l'invito non collega un account che esiste già. Lo colleghi ai condomini dalla sua scheda, in Rubrica.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Già invitato</strong>: resta fuori finché il suo invito aspetta; dopo tre giorni scade.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Invito scaduto</strong>: si rinnova da solo, e il nuovo vale di nuovo tre giorni.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 9 — Più inviti insieme (decisione 994) -->
          <section data-sezione-guida="inviti-in-blocco">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Più inviti insieme</h3>
            <div class="flex gap-3 p-4 bg-slate-50 dark:bg-slate-800/50 rounded-xl border">
              <ListChecks class="w-5 h-5 text-indigo-600 shrink-0" />
              <div>
                Scegli gli inviti con la casella di ogni card, o tutta la pagina con quella davanti alla ricerca. La barra in alto ha le azioni, e ognuna chiede conferma.
              </div>
            </div>
            <div class="mt-3 bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Rinnova</strong>: c'è se fra gli scelti c'è un invito scaduto. A quell'indirizzo parte un invito nuovo di tre giorni, con gli stessi condomini. C'è anche nel menu della card di un invito scaduto.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Elimina</strong>: il link nella mail non vale più. Chi si è già registrato tiene il suo accesso.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Chi resta com'è</strong>: un invito che aspetta, uno accettato, o un indirizzo che intanto ha un account non si rinnova. Il messaggio dice quanti.</span>
                </li>
              </ul>
            </div>
          </section>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
