<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina «Registro delle modifiche» (del condominio e dello studio), nel cassetto che si apre di lato: che cosa c'è nel registro, i filtri e
 * le pagine, la stampa con la sua finestra (il periodo dal … al …, il conto delle righe, il limite di una stampa sola), la «Storia» di una scheda con
 * «Ripristina», «Verifica l'integrità», chi lo vede. Ogni frase dice ciò che la pagina e il server fanno oggi.
 *
 * Con `grafica-nuova` (il registro dello studio in Impostazioni) in bianco e nero, come le guide delle altre impostazioni: l'icona su un quadrato nero e le
 * frecce grigie. Dentro anche i testi delle tre card colorate che stavano in testa alla pagina («Che cosa tiene», «La conservazione»), la barra dei filtri
 * con il conto delle righe e «Cambia» della durata. Senza, la guida del registro del condominio, com'era.
 */
import { computed } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { CalendarClock, ChevronRight, Filter, History, Printer, RotateCcw, ShieldCheck, Users } from 'lucide-vue-next';

const props = defineProps<{ open: boolean; graficaNuova?: boolean }>();
defineEmits(['update:open']);

const punti = 'flex gap-2';
const freccia = computed(() => (props.graficaNuova ? 'mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400' : 'mt-0.5 h-4 w-4 shrink-0 text-blue-500'));
const icona = computed(() => (props.graficaNuova
    ? 'rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950'
    : 'rounded-lg bg-blue-100 p-2 text-blue-700 dark:bg-blue-900 dark:text-blue-300'));
const titolo = 'mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white';
const riquadro = 'space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50';
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-registro-modifiche">
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div :class="icona"><History class="size-5" aria-hidden="true" /></div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: registro delle modifiche</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Chi ha cambiato che cosa e quando, con il valore di prima e quello di dopo. Nessuno lo può modificare o cancellare, neanche l'amministratore.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <!-- Nella grafica nuova: i testi delle tre card che stavano in testa, e la barra dei filtri. -->
                    <template v-if="graficaNuova">
                        <section data-sezione="che-cosa-tiene">
                            <h3 :class="titolo"><History class="h-4 w-4" /> Che cosa tiene</h3>
                            <ul :class="riquadro">
                                <li :class="punti"><ChevronRight :class="freccia" /><span>Ogni modifica ai dati, in tutti i condomini e nello studio (utenti, ruoli, impostazioni), è una riga. Anche il programma, quando fa da solo, per esempio una pubblicazione programmata.</span></li>
                                <li :class="punti"><ChevronRight :class="freccia" /><span>Ogni riga dice quando, chi (una persona con il suo ruolo, o «Il programma»), su che cosa e che cosa è cambiato, con il valore di prima e quello di dopo.</span></li>
                                <li :class="punti"><ChevronRight :class="freccia" /><span>In alto tre card: le modifiche del mese e da quante persone, l'integrità con l'ultima verifica, e per quanto tempo si tengono le righe.</span></li>
                                <li :class="punti"><ChevronRight :class="freccia" /><span>Una riga con «Annullata dal ripristino del …» è una modifica venuta dopo una copia che è stata ripristinata: resta nel registro, segnata.</span></li>
                            </ul>
                        </section>

                        <section data-sezione="barra">
                            <h3 :class="titolo"><Filter class="h-4 w-4" /> La barra e le pagine</h3>
                            <ul :class="riquadro">
                                <li :class="punti"><ChevronRight :class="freccia" /><span>Sopra la tabella la barra: «Cerca nel registro…» (un nome, un dato, un valore), il condominio, «Chi», «Su che cosa», «Che cosa è successo» e il mese. A destra quante righe in tutto.</span></li>
                                <li :class="punti"><ChevronRight :class="freccia" /><span>Di serie la pagina mostra il mese di oggi. Filtri e pagine cambiano le righe senza ricaricare la pagina; un filtro cambiato torna alla prima pagina.</span></li>
                                <li :class="punti"><ChevronRight :class="freccia" /><span>In fondo alla tabella le pagine, come negli altri elenchi: «Righe per pagina» (20, 50 o 100), «Pagina 2 di 7» e le frecce.</span></li>
                            </ul>
                        </section>
                    </template>

                    <section v-else>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Filter class="h-4 w-4" /> Le righe e i filtri</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Ogni riga dice quando, chi (una persona con il suo ruolo, o «Il programma» per ciò che fa da solo), su che cosa e che cosa è cambiato.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Di serie la pagina mostra il mese di oggi. «Chi», «Su che cosa», «Che cosa è successo», «Periodo» e «Cerca» cambiano le righe senza ricaricare la pagina.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>In fondo alla tabella le pagine, come negli altri elenchi: quante righe in tutto, «Righe per pagina» (20, 50 o 100), «Pagina 2 di 7» e le frecce. Un filtro cambiato torna alla prima pagina.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Una riga con «Annullata dal ripristino del …» è una modifica venuta dopo una copia che è stata ripristinata: resta nel registro, segnata.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Printer class="h-4 w-4" /> La stampa</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight :class="freccia" /><span>«Stampa», accanto a «Registro», apre la finestra con i filtri della pagina già scritti. Cambiarli lì non cambia la pagina.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Il periodo va dal … al …: «Questo mese», «L'esercizio» (solo nel registro del condominio), «Dall'inizio», o «Scegli le date». Per esempio: per un'impugnazione basta il mese della delibera; per il passaggio di consegne, l'esercizio intero.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Sotto, quante righe usciranno, prima di stampare: «Stamperai 134 righe, dal 01/01/2026 al 31/12/2026».</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Una stampa sola regge al più 5.000 righe (meno, se il server ha poca memoria). Oltre, la riga arancio lo dice e «Stampa il PDF» resta spento: scegli un periodo più breve, o un esercizio alla volta.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Il PDF si apre in una scheda nuova: la carta dello studio, i filtri scelti in testa, il prima e il dopo di ogni dato, e in fondo l'impronta della stampa e quella dell'ultima riga.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><component :is="graficaNuova ? RotateCcw : History" class="h-4 w-4" /> La «Storia» e «Ripristina»</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight :class="freccia" /><span>«Storia» su una riga, o nell'intestazione di una scheda, apre le modifiche di quella scheda dalla più recente, con ogni dato com'era e com'è.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>«Ripristina» rimette il valore di prima di un dato: passa dagli stessi controlli della pagina della scheda e diventa una riga del registro, con il tuo nome. Se la scheda non passa i controlli (per esempio una scadenza del documento ormai passata), la finestra lo dice.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>In contabilità, nei piani rate e nei millesimi non si ripristina: si cambia dalla scheda, e in contabilità si storna.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ShieldCheck class="h-4 w-4" /> «Verifica l'integrità»</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight :class="freccia" /><span><template v-if="graficaNuova">Sta nel menu «Registro». </template>Ogni riga nasce con la firma del programma, fatta con una chiave che sta sul server e non nel database, e porta l'impronta di quella prima.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>La verifica rilegge la catena e dice «Il registro è integro.» oppure «Una riga non torna.», con la riga cambiata, aggiunta o tolta fuori dal programma e il rapporto da scaricare per chi gestisce il server.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Vede ciò che si fa con il solo database; non vede ciò che fa chi ha anche la chiave del server, che può riscrivere tutto. La catena rende visibile una modifica fatta fuori dal programma; non la impedisce.</span></li>
                        </ul>
                    </section>

                    <!-- Nella grafica nuova: la card «Nessuno la può cambiare» e «Cambia» della durata. -->
                    <section v-if="graficaNuova" data-sezione="conservazione">
                        <h3 :class="titolo"><CalendarClock class="h-4 w-4" /> La conservazione</h3>
                        <ul :class="riquadro">
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Le righe non si modificano e non si cancellano, neanche dall'amministratore: si tolgono da sole dopo la durata scelta, di serie 10 anni, come le scritture e i documenti giustificativi del condominio (art. 1130-bis c.c.).</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>La durata vale per tutto lo studio e la sceglie l'amministratore: «Cambia» sulla card «Conservazione», poi 10, 15 o 20 anni e «Salva la durata». Chi non è amministratore vede la durata, senza «Cambia».</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Nel registro di un condominio, all'amministratore, il menu «Registro» ha «Sospendi la cancellazione», per esempio per una causa in corso. Finché una sospensione è in corso, la cancellazione è ferma per tutto lo studio, e la card lo dice.</span></li>
                            <li :class="punti"><ChevronRight :class="freccia" /><span>Un condominio eliminato con la cancellazione sospesa non ha più la sua pagina: la sospensione si toglie dalla finestra di «Cambia», con «Togli la sospensione» e il motivo.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Users class="h-4 w-4" /> Chi lo vede</h3>
                        <p>
                            Il registro del condominio, quello dello studio, la stampa e la verifica: chi ha il permesso «Vede il registro delle modifiche», di serie
                            l'amministratore. La «Storia» delle schede dei condomini: anche il collaboratore («Vede la storia delle schede»). I condòmini e i fornitori
                            mai.
                        </p>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
