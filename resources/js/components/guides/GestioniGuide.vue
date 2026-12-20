<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto dell'elenco «Gestioni» (1.13.0-beta.2), a schede come le altre guide: l'elenco e «Nuova gestione», «Modifica» ed «Elimina» con i
 * loro rifiuti, e «Aggancia al 2027» (decisione 1161), con il caso del 2026 terminato e del 2027 in corso: quando c'è, che cosa fa, che cosa non fa, il
 * rifiuto. Accanto a ogni frase, nel sorgente, la riga di codice che la prova (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 * Se cambia uno di quei comportamenti, la guida si corregge insieme (e la sua prova).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Ban, CalendarCheck, ChevronRight, CircleSlash, FilePenLine, Layers, Link2, List, Plus, Trash2 } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-gestioni">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-blue-100 p-2 text-blue-700 dark:bg-blue-900 dark:text-blue-300">
                            <Layers class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: le gestioni</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Che cosa fa ogni azione dell'elenco, e come una gestione rimasta nel 2026 entra anche nel 2027.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="elenco" class="w-full">
                    <TabsList class="mb-6 grid h-auto w-full grid-cols-3">
                        <TabsTrigger value="elenco">L'elenco</TabsTrigger>
                        <TabsTrigger value="modifica">Modifica ed elimina</TabsTrigger>
                        <TabsTrigger value="aggancio">Aggancia al 2027</TabsTrigger>
                    </TabsList>

                    <!-- ── L'ELENCO ───────────────────────────────────────────────── -->
                    <TabsContent value="elenco" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="elenco">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><List class="h-4 w-4 text-blue-600" /> Che cosa mostra</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:73 «$gestioni = $esercizio->gestioni()» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Le gestioni dell'esercizio scelto in alto. Una gestione su due anni compare in tutti e due.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/gestioni/constants.ts:12 «label: 'Ordinaria'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Tipologia»: «Ordinaria» per le spese di ogni anno, «Straordinaria» per una spesa a parte, con il suo piano rate.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/columns.ts:27 «Le date della gestione: » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Inizio» e «Fine» dicono il periodo della gestione in quell'esercizio: una gestione che va avanti di anno in anno ha le date del 2026/2027 nel 2026/2027, non quelle del suo primo anno.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/columns.ts:27 «della_gestione» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Una straordinaria che in quell'esercizio non ha un periodo mostra le date della gestione, in grigio, e la «i» accanto lo dice.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Requests/Gestionale/Gestione/GestioneIndexRequest.php:48 «COALESCE(esercizio_gestione.data_inizio» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Ordinando per «Inizio» o per «Fine» l'elenco segue le date che vedi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableToolbar.vue:61 «Filtra per nome...» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Filtra per nome...» cerca nella denominazione.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Plus class="h-4 w-4 text-blue-600" /> Nuova gestione</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableToolbar.vue:77 «Nuova gestione» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Nuova gestione» la crea nell'esercizio della pagina, con nome, tipologia, date e note.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Requests/Gestionale/Gestione/CreateGestioneRequest.php:38 «nullable|required_if:tipo,ordinaria|date|after_or_equal:data_inizio» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Serve l'inizio. La fine serve all'ordinaria; per una straordinaria si può lasciare vuota, con i lavori in corso. La fine non viene prima dell'inizio.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/CreazioneDellaGestione.php:38 «self::periodoNellEsercizio($gestione, $esercizio)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Nell'esercizio conta il periodo in comune: una gestione dal 01/06/2026 al 31/05/2027, nel 2026, va dal 01/06/2026 al 31/12/2026.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Layers class="h-4 w-4 text-blue-600" /> Più di una ordinaria</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50" data-testid="piu-ordinarie">
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php:1074 «$altre = $ordinarie->slice(1)->values();» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Un condominio può avere più ordinarie nello stesso anno: per esempio un riscaldamento dal 01/10/2026 al 30/09/2027 accanto all'ordinaria generale, ognuna con le sue date.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/fatture/gestioneProposta.ts:8 «fra le ordinarie, quella che contiene la data del documento» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Una fattura propone l'ordinaria che contiene la data del documento; se la data sta in più d'una, o in nessuna, ti chiede di scegliere.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php:1031 «'sempre' => true, 'spuntata' => true,» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>All'apertura del nuovo esercizio la prima ordinaria attiva continua sempre.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php:1034 «foreach ($agganciabili as $g) {» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Ogni altra ordinaria attiva è proposta come una straordinaria: spuntata se il suo periodo finisce dopo l'anno vecchio, con il motivo, e la spunta si toglie. Le rate non emesse o non pagate restano sull'anno vecchio.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php:1327 «CreazioneDellaGestione::periodoNellEsercizio($g, $nuovo)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Se la spunta resta, nel nuovo anno vale per il periodo che ha dentro quell'anno: il riscaldamento va dal 01/01/2027 al 30/09/2027.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php:798 «scegli se continua» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Un'altra ordinaria che finisce con l'anno vecchio, come una scala, la scegli tu: non è spuntata, e un controllo lo dice.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Import/Livelli/LivelloEsercizi.php:432 «la prima attiva del condominio» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>I saldi di un'importazione vanno sulla prima ordinaria attiva.</span></li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── MODIFICA ED ELIMINA ────────────────────────────────────── -->
                    <TabsContent value="modifica" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="modifica">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><FilePenLine class="h-4 w-4 text-blue-600" /> Modifica</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:152 «Modifica» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Modifica» apre la scheda: «Nome gestione», tipologia, descrizione, date e note.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:293 «$esercizio->gestioni()->syncWithoutDetaching» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Dalla pagina dell'anno in corso o di un terminato, la gestione resta in quell'anno.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:617 «: le sue gestioni non cambiano» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>In un anno approvato o bloccato «Modifica» non c'è, e il programma la rifiuta: le gestioni di quell'anno non cambiano. Per portare la gestione nell'anno in corso c'è «Aggancia al 2027».</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Requests/Gestionale/Gestione/UpdateGestioneRequest.php:34 «$this->restaStraordinaria() ? 'exclude'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>La fine di una straordinaria non è un campo di «Modifica»: si scrive con «Chiudi i lavori» e si toglie con «Riapri i lavori», dal menu della riga o dalla scheda.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/columns.ts:56 «'In corso'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Una straordinaria con i lavori in corso ha «In corso» nella colonna della fine.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:156 «data-test="chiudi-lavori"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Chiudi i lavori» chiede il giorno in cui sono finiti, al più oggi, e prima del clic dice le cifre del conguaglio e in quale rendiconto va.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:161 «data-test="riapri-lavori"» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Riapri i lavori» toglie la fine finché il rendiconto dell'anno della fine non è approvato.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Riparto/DateDellOpera.php:80 «è già conguagliata nel rendiconto » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Una straordinaria già conguagliata in un rendiconto approvato non cambia più la data di fine.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Riparto/DateDellOpera.php:82 «in corso: la fine va dopo il » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Con i lavori ancora in corso in un rendiconto approvato, la fine va dopo quell'anno: il giorno vero scrivilo nelle note.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/DeliberaDellOpera.php:136 «si divide con i millesimi del » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Per i lavori deliberati dopo la fine, la data di fine decide anche l'anno dei millesimi. Se spostandola cambiano, il messaggio lo dice.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Trash2 class="h-4 w-4 text-blue-600" /> Elimina</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:184 «Sei sicuro di voler eliminare questa gestione?» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Elimina» chiede conferma: l'eliminazione non si annulla.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:370 «ci sono rate emesse in questa gestione» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Con rate emesse non si elimina: togli prima le rate dal piano rate.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:402 «Impossibile eliminare: la gestione contiene saldi iniziali pregressi» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Con saldi iniziali non si elimina: il messaggio dice quanti sono e dove si tolgono.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:413 «Elimina prima i movimenti.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Con scritture contabili non si elimina: elimina prima i movimenti.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:425 «$gestione->pianoConto->delete();» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Senza niente di questo va via con il suo piano dei conti e i suoi piani rate.</span></li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── AGGANCIA AL 2027 ───────────────────────────────────────── -->
                    <TabsContent value="aggancio" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="aggancio">
                        <p class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200" data-testid="esempio-aggancio">
                            L'esempio: il 2026 è terminato, il 2027 è in corso. «Rifacimento facciata» non era spuntata all'apertura del 2027: è rimasta nel 2026, e il
                            suo piano rate del 2027 si fa solo se la gestione è anche nel 2027.
                        </p>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><CalendarCheck class="h-4 w-4 text-blue-600" /> Quando c'è</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/esercizi/AperturaEsercizio.vue:861 «Le gestioni non spuntate restano nel» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Serve per una gestione non spuntata all'apertura del 2027: è rimasta nel 2026, e resta attiva.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:594 «if ($esercizio->stato === Esercizio::IN_CORSO)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Nel menu della riga, nella pagina di un anno che non è in corso: il 2026 terminato, approvato o bloccato.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:599 «$inCorso->data_inizio->gt($esercizio->data_inizio)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Solo se dopo c'è un anno in corso: il 2027. Dalla pagina del 2027 non c'è.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:53 «!props.aggancio.gia.includes(props.gestione.id)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Solo per le gestioni che il 2027 non ha: per le altre la voce non c'è.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:581 «'al' => 'al ' . self::anni($inCorso)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Il nome dice l'anno in corso: per un esercizio a cavallo ha i due anni, come 2026/2027.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Link2 class="h-4 w-4 text-blue-600" /> Che cosa fa</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:68 «La gestione entra anche ${props.aggancio?.nel}, in corso» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>«Aggancia al 2027» chiede conferma, poi la gestione entra anche nel 2027, in corso.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:487 «'esercizio' => $inCorso->id])» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Si apre l'elenco del 2027, con un messaggio che dice il periodo.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:35 «$periodo = CreazioneDellaGestione::periodoNellEsercizio($gestione, $inCorso);» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>La gestione prende i suoi giorni dentro il 2027, come al clic dell'apertura: un riscaldamento fino al 30/09/2027 entra dal 01/01/2027 al 30/09/2027.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:61 «return ', dal ' . $inCorso->data_inizio->format('d/m/Y')» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Un'ordinaria finita con il 2026 vale tutto il 2027, e il messaggio lo dice con le date.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:64 «senza un periodo: » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Una straordinaria già finita prima del 2027 (finita il 30/06/2026, per esempio) entra nel 2027 senza un periodo: nessuna data si inventa, e il messaggio dice quando è finita.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:62 «è finita il ${toItalian(props.gestione.data_fine)}» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>La conferma lo dice già prima del clic, per una straordinaria che finisce prima dell'inizio del 2027 o comincia dopo la sua fine.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:490 «le sue voci restano con gli importi di oggi» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Se il 2026 è terminato con l'apertura del 2027, nel 2026 le sue voci restano con gli importi di oggi, anche se nel 2027 li cambi.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:78 «le voci tecniche ripartono da € 0,00, come al clic» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Un'ordinaria riparte da € 0,00 nelle voci tecniche, come al clic dell'apertura: il messaggio dice quali.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><CircleSlash class="h-4 w-4 text-blue-600" /> Che cosa non fa</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/gestioni/DataTableRowActions.vue:69 «Qui nome e date non cambiano.» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Nome, date e riga della gestione nel 2026 non cambiano.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:489 «' suo piano rate del '» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Non crea il piano rate del 2027: lo crei tu da «Piani rate».</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:37 «RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', fn () => $inCorso» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Non sposta fatture, rate o incassi: aggiunge solo il legame con il 2027.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Esercizi/AggancioDellaGestione.php:90 «non ha la fotografia del preventivo» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Se un anno della gestione non ha la fotografia del preventivo (un anno registrato da una versione più vecchia), le voci tecniche restano come sono, anche nel 2027: il messaggio lo dice.</span></li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Ban class="h-4 w-4 text-blue-600" /> Il rifiuto</h3>
                            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:470 «è già nel » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Se un'altra finestra l'ha già agganciata, il messaggio dice che è già nel 2027 e niente cambia.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Gestioni/GestioneController.php:467 «Non c'è un esercizio in corso dopo il » --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-blue-500" /><span>Se dopo il 2026 non c'è un anno in corso, il server rifiuta: «Non c'è un esercizio in corso dopo il 2026 a cui agganciare la gestione.»</span></li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
