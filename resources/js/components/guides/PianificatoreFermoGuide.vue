<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida dell'avviso del pianificatore («Che cosa vuol dire»), nel cassetto che si apre di lato, a schede come le guide dei movimenti
 * (decisione 1207, bozza `docs/design/dashboard_pianificatore_guida_a_schede_oggi_e_bozza.jpg`):
 *
 * - «Il tuo caso»: che cosa vede il programma e che cosa fare, secondo il rimedio dell'avviso; con il cron del server e una riga sola, le due righe
 *   una accanto all'altra, i passi e la riga da copiare;
 * - «Dove gira»: i cinque modi in cui gira il pianificatore, con «il tuo caso» segnato quando il programma lo sa;
 * - «Che cosa si ferma»: il pianificatore fermo, la coda ferma e quando compare l'avviso.
 */
import { computed, ref } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import { Check, Clock, Copy, Info, TriangleAlert, X } from 'lucide-vue-next';
import type { Rimedio } from '@/lib/pianificatore/avvisoDelPianificatore';

const props = defineProps<{ open: boolean; comando?: string | null; rimedio?: Rimedio | null }>();
defineEmits(['update:open']);

type Tono = 'ambra' | 'rosso' | 'neutro';

const RICHIAMI: Record<Tono | 'blu', string> = {
    ambra: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
    rosso: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
    neutro: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-300',
    blu: 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
};

/** «Il tuo caso» per i rimedi che si dicono in due o tre righe; la riga sola del server ha la sua forma nel modello. */
const CASI: Record<Exclude<Rimedio, 'seconda_riga'>, { tono: Tono; richiamo: string; titolo: string; punti: string[] }> = {
    alle_richieste: {
        tono: 'neutro',
        richiamo: 'Qui il pianificatore lo fa girare il pianificatore interno, mentre usi il programma.',
        titolo: 'Non devi fare niente',
        punti: [
            'I lavori in coda partono alla prossima pagina che apri.',
            'Se il programma resta chiuso, i lavori aspettano e partono alla prima pagina che si apre.',
            "L'avviso sparisce da solo.",
        ],
    },
    accendi_interno: {
        tono: 'rosso',
        richiamo: 'Nessuno fa girare il pianificatore: il pianificatore interno è spento e il programma non vede un cron.',
        titolo: 'Che cosa fare',
        punti: [
            'Sul tuo computer: accendi il pianificatore interno in Impostazioni generali. Non serve nessun cron.',
            'Su un server: servono le due righe del cron, spiegate nella guida di «Automazione cloud».',
        ],
    },
    automazione_cloud: {
        tono: 'ambra',
        richiamo: 'Qui il pianificatore lo chiama cron-job.org, da fuori.',
        titolo: 'Che cosa fare',
        punti: ["Apri «Automazione cloud» e controlla che il lavoro su cron-job.org sia acceso, con l'indirizzo giusto.", "Appena riparte, l'avviso sparisce da solo."],
    },
    chi_gestisce: {
        tono: 'ambra',
        richiamo: "Qui il pianificatore lo fa girare chi gestisce l'installazione.",
        titolo: 'Che cosa fare',
        punti: ["Avvisa chi gestisce l'installazione: il rimedio è dalla sua parte.", "Appena riparte, l'avviso sparisce da solo."],
    },
    contenitore: {
        tono: 'ambra',
        richiamo: 'Qui il pianificatore lo fanno girare i processi del contenitore Docker.',
        titolo: 'Che cosa fare',
        punti: ['Riavvia il contenitore.', "Appena riparte, l'avviso sparisce da solo."],
    },
};

type Dove = 'computer' | 'server' | 'cronjob' | 'docker' | 'altri';

const DOVE: Array<{ chiave: Dove; titolo: string; testo: string; sotto?: string }> = [
    {
        chiave: 'computer',
        titolo: 'Sul tuo computer',
        testo: "Il pianificatore interno, acceso dall'installazione. Nessun cron: i lavori partono mentre usi il programma.",
        sotto: 'Se è spento: Impostazioni generali, «Pianificatore interno».',
    },
    { chiave: 'server', titolo: 'Su un server, con il cron', testo: 'Due righe, ogni minuto: i lavori a orario e la coda.', sotto: 'Le scrive chi gestisce il server.' },
    { chiave: 'cronjob', titolo: 'Con cron-job.org', testo: "Lo chiama da fuori Automazione cloud: controlla che il lavoro sia acceso, con l'indirizzo giusto." },
    { chiave: 'docker', titolo: 'Con Docker', testo: 'Lo fanno girare i processi del contenitore. Se è fermo, riavvia il contenitore.' },
    { chiave: 'altri', titolo: 'Lo gestisce qualcun altro', testo: "Chi gestisce l'installazione: avvisalo." },
];

/** Il modo in cui gira, quando il rimedio lo dice; con il pianificatore spento il programma non sa se è un computer o un server. */
const DOVE_DEL_RIMEDIO: Record<Rimedio, Dove | null> = {
    seconda_riga: 'server',
    alle_richieste: 'computer',
    automazione_cloud: 'cronjob',
    contenitore: 'docker',
    chi_gestisce: 'altri',
    accendi_interno: null,
};

const caso = computed(() => (props.rimedio && props.rimedio !== 'seconda_riga' ? CASI[props.rimedio] : null));
const tuo = computed(() => (props.rimedio ? DOVE_DEL_RIMEDIO[props.rimedio] : null));

const titoloDiSezione = 'mb-2.5 text-[15px] font-bold text-slate-900 dark:text-slate-100';
const riquadro = 'rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900';
const richiamo = 'flex gap-2 rounded-lg border p-3 text-[13px]';
const piccolo = 'text-xs text-slate-500 dark:text-slate-400';
const numero = 'inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-slate-900 text-[11px] font-bold text-white dark:bg-white dark:text-slate-900';
const pallino = 'mt-2 size-1 shrink-0 rounded-full bg-slate-400 dark:bg-slate-500';

const copiato = ref(false);

function copia() {
    if (!props.comando) return;
    navigator.clipboard?.writeText(props.comando).then(() => {
        copiato.value = true;
        setTimeout(() => (copiato.value = false), 2000);
    }).catch(() => {});
}
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-pianificatore-fermo">
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><Clock class="size-5" aria-hidden="true" /></div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: il pianificatore</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Fa partire, a orario e in fila, i lavori che il programma non fa mentre rispondi a una pagina.
                    </SheetDescription>
                </SheetHeader>

                <Tabs :default-value="rimedio ? 'caso' : 'dove'" class="w-full">
                    <TabsList class="mb-6 grid w-full" :class="rimedio ? 'grid-cols-3' : 'grid-cols-2'">
                        <TabsTrigger v-if="rimedio" value="caso" data-scheda="caso">Il tuo caso</TabsTrigger>
                        <TabsTrigger value="dove" data-scheda="dove">Dove gira</TabsTrigger>
                        <TabsTrigger value="ferma" data-scheda="ferma">Che cosa si ferma</TabsTrigger>
                    </TabsList>

                    <!-- Il tuo caso, con il cron del server e una riga sola: le due righe, i passi e la riga da copiare. -->
                    <TabsContent v-if="rimedio === 'seconda_riga'" value="caso" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-testid="seconda-riga">
                        <div :class="[richiamo, RICHIAMI.ambra]">
                            <TriangleAlert class="mt-px h-4 w-4 shrink-0" />
                            <p>Qui il pianificatore gira con il cron del server, ma sul server c'è una riga sola. Manca quella della coda.</p>
                        </div>

                        <section>
                            <h3 :class="titoloDiSezione">Le due righe del server</h3>
                            <div class="grid gap-2.5 sm:grid-cols-2">
                                <div :class="riquadro" data-riga="prima">
                                    <div class="flex items-center justify-between gap-2">
                                        <b class="text-slate-900 dark:text-slate-100">Prima riga</b>
                                        <span class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-1.5 py-px text-[11.5px] font-semibold text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"><Check class="size-3" /> c'è</span>
                                    </div>
                                    <p class="mt-1.5">Fa partire i lavori a orario: scadenze, promemoria F24, comunicazioni programmate.</p>
                                    <p :class="[piccolo, 'mt-1.5']">contiene «schedule:run»</p>
                                </div>
                                <div :class="riquadro" class="border-rose-200 dark:border-rose-900" data-riga="seconda">
                                    <div class="flex items-center justify-between gap-2">
                                        <b class="text-slate-900 dark:text-slate-100">Seconda riga</b>
                                        <span class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-1.5 py-px text-[11.5px] font-semibold text-rose-700 dark:bg-rose-950/50 dark:text-rose-300"><X class="size-3" /> manca</span>
                                    </div>
                                    <p class="mt-1.5">Fa partire la coda: le email, le ricevute, gli aggiornamenti dello scadenziario.</p>
                                    <p :class="[piccolo, 'mt-1.5']">contiene «queue:work»</p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h3 :class="titoloDiSezione">Come si aggiunge</h3>
                            <ol class="space-y-2">
                                <li class="flex gap-2.5"><span :class="numero">1</span><span>Nel pannello del server (in cPanel: «Cron Jobs») aggiungi un lavoro ogni minuto.</span></li>
                                <li class="flex gap-2.5"><span :class="numero">2</span><span>Incolla questa riga.</span></li>
                                <li class="flex gap-2.5"><span :class="numero">3</span><span>La prima riga resta com'è.</span></li>
                            </ol>
                            <template v-if="comando">
                                <div class="mt-3 rounded-lg bg-slate-900 p-3 text-xs leading-relaxed break-all text-slate-100" data-testid="comando">{{ comando }}</div>
                                <Button variant="outline" size="sm" class="mt-2 h-[30px] gap-2 text-xs" data-azione="copia-la-riga" @click="copia">
                                    <component :is="copiato ? Check : Copy" class="h-4 w-4" />
                                    {{ copiato ? 'Copiata' : 'Copia la riga' }}
                                </Button>
                            </template>
                            <p :class="[piccolo, 'mt-2']">Se il server ha php in un'altra cartella, cambia «php» con il percorso, per esempio /usr/local/bin/php.</p>
                        </section>

                        <div :class="[richiamo, RICHIAMI.blu]">
                            <Info class="mt-px h-4 w-4 shrink-0" />
                            <p>Il programma non può aggiungerla da solo: la scrive chi gestisce il server. Appena la coda riparte, l'avviso sparisce da solo.</p>
                        </div>
                    </TabsContent>

                    <!-- Il tuo caso, negli altri rimedi: che cosa vede il programma e che cosa fare. -->
                    <TabsContent v-else-if="caso" value="caso" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-testid="il-tuo-caso">
                        <div :class="[richiamo, RICHIAMI[caso.tono]]">
                            <component :is="caso.tono === 'neutro' ? Info : TriangleAlert" class="mt-px h-4 w-4 shrink-0" />
                            <p>{{ caso.richiamo }}</p>
                        </div>
                        <section>
                            <h3 :class="titoloDiSezione">{{ caso.titolo }}</h3>
                            <ul class="space-y-1.5">
                                <li v-for="punto in caso.punti" :key="punto" class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>{{ punto }}</span></li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- Dove gira: i cinque modi, con il tuo segnato quando il programma lo sa. -->
                    <TabsContent value="dove" class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300">
                        <h3 :class="titoloDiSezione">Chi fa girare il pianificatore</h3>
                        <div v-for="d in DOVE" :key="d.chiave" :class="[riquadro, tuo === d.chiave ? 'border-slate-900 dark:border-slate-200' : '']" :data-dove="d.chiave">
                            <div class="flex items-center justify-between gap-2">
                                <b class="text-slate-900 dark:text-slate-100">{{ d.titolo }}</b>
                                <span
                                    v-if="tuo === d.chiave"
                                    class="rounded-md bg-slate-900 px-1.5 py-px text-[11.5px] font-semibold text-white dark:bg-white dark:text-slate-900"
                                    data-il-tuo-caso
                                    >il tuo caso</span
                                >
                            </div>
                            <p class="mt-1.5">{{ d.testo }}</p>
                            <p v-if="d.sotto" :class="[piccolo, 'mt-1.5']">{{ d.sotto }}</p>
                        </div>
                    </TabsContent>

                    <!-- Che cosa si ferma: il pianificatore, la coda, e quando compare l'avviso. -->
                    <TabsContent value="ferma" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 :class="titoloDiSezione">Quando il pianificatore è fermo</h3>
                            <ul class="space-y-1.5">
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Le scadenze delle fatture e i promemoria F24 non arrivano in «Da fare».</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Le comunicazioni programmate non escono all'ora scelta.</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Il controllo della versione nuova non gira.</span></li>
                            </ul>
                        </section>
                        <section>
                            <h3 :class="titoloDiSezione">Quando la coda è ferma</h3>
                            <ul class="space-y-1.5">
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Le email (ricevute, lettere, convocazioni, avvisi del portale) non partono.</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Lo scadenziario e l'F24 non si aggiornano dopo un pagamento o una fattura.</span></li>
                            </ul>
                        </section>
                        <section>
                            <h3 :class="titoloDiSezione">Quando compare l'avviso</h3>
                            <ul class="space-y-1.5">
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Il pianificatore non ha girato negli ultimi 10 minuti, e il pianificatore interno è spento.</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Oppure gira, ma un lavoro della coda aspetta da più di 15 minuti.</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Lo vede chi usa il pannello; i pulsanti solo chi gestisce le impostazioni generali.</span></li>
                                <li class="flex gap-2"><span :class="pallino" aria-hidden="true"></span><span>Sparisce da solo appena tutto riparte.</span></li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
