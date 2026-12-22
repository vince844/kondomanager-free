<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il passo «La delibera» di «Approva il …» (1.13.0-beta.3, tappa 5, ritocchi), come la bozza approvata: prima le tre cose da sapere in tre tessere (il
 * rendiconto, il riparto, «Dall'approvazione a oggi»), poi che cosa è cambiato, voce per voce e persona per persona, con la differenza in una colonna sua.
 *
 * - «Il verbale» e «Apri» sulla registrazione nuova aprono un cassetto: la pagina non si lascia.
 * - Le cifre cambiate sono quelle che il server scrive nello stesso punto in cui nasce la frase del confronto (`confronto.voci`): le due cose non si separano.
 * - «Il conguaglio di ognuno» ha una tabella per gestione; il segno meno è un credito.
 * - Il riquadro «Che cosa vuol dire» dice che il conguaglio riportato è quello approvato, senza cifre.
 * - Restano i collegamenti che escono davvero, con la freccia ↗: il conguaglio dell'anno prima e le righe che restano fuori dal riporto.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Check, ArrowRight, ArrowUpRight } from 'lucide-vue-next';
import { PULSANTE_DELLA_RIGA } from '@/components/gestionale/esercizi/approvazione/pulsanteDellaRiga';
import { euroConMeno, euroConSegno as conSegnoDi } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';
import RigheDelleRegistrazioni from '@/components/gestionale/esercizi/approvazione/RigheDelleRegistrazioni.vue';
import { fraseDelleRegistrazioni, quanteRegistrazioni, registrazioniDopoLAssemblea, type Delibera } from '@/lib/gestionale/esercizi/approvazione';
import { annoDetto } from '@/lib/gestionale/esercizi/nomeDellEsercizio';

const props = defineProps<{ delibera: Delibera; nuovo: string }>();
const emit = defineEmits<{ (e: 'apri', chiave: string, titolo: string): void; (e: 'guida', sezione: string): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const AVVISO_DA_FARE = 'flex items-start gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const TESSERA = 'grid content-start gap-1 rounded-[10px] border border-neutral-300 bg-card px-3 py-2.5 dark:border-border';
const ETICHETTA = 'text-xs font-medium text-muted-foreground';

const ESITO_RIPARTO: Record<string, { testo: string; classi: string }> = {
    si: { testo: 'Approvato', classi: VERDE },
    no: { testo: 'Non approvato', classi: AMBRA },
    non_detto: { testo: 'Il verbale non lo dice', classi: AMBRA },
};
const nomeUnita = (nome: string, unita: string | null) => (unita ? `${nome}, ${unita}` : nome);
const conSegno = (v: number | null) => (v === null ? '—' : euro(v));
/** La differenza fra l'approvato e l'oggi, con il segno: «+ € 300,00». Senza una delle due cifre, un trattino. */
const differenza = (prima: number | null, oggi: number | null) => (prima === null || oggi === null ? '—' : conSegnoDi(oggi - prima, euroIntero));
const piu = (prima: number | null, oggi: number | null) => prima !== null && oggi !== null && oggi !== prima;

const c = computed(() => props.delibera.confronto);
/** Una riga «di cui» senza la sua voce madre sopra non compare. */
const vociCambiate = computed(() => {
    const righe = c.value.voci ?? [];

    return righe.filter((v, i) => !v.sotto || righe.slice(0, i).some((x) => !x.sotto));
});
const CONGUAGLIO_CAMBIATO = 'il conguaglio è cambiato per ';
/**
 * Con la tabella al posto delle frasi spariva ciò che non ha una cifra (il giorno delle cifre, l'esito dei controlli, il registro): resta sotto la tabella. Le
 * registrazioni e il conguaglio di ognuno hanno la loro sezione, e lì si dicono.
 */
const frasiSenzaCifra = computed(() => (c.value.frasi ?? []).filter((f) => !f.includes('€') && !f.startsWith('nel giornale') && !f.startsWith(CONGUAGLIO_CAMBIATO))
    .map((f) => f.charAt(0).toUpperCase() + f.slice(1) + '.'));

/** Le registrazioni dopo l'approvazione: le prime cinque nella pagina, l'elenco intero nel cassetto. */
const PRIME = 5;
const quante = computed(() => quanteRegistrazioni(c.value.scritture, c.value.scritture_quante));
const tutteLeRegistrazioni = computed(() => quante.value.nuova + quante.value.cambiata + quante.value.tolta);
const primeRegistrazioni = computed(() => c.value.scritture.slice(0, PRIME));
const altreRegistrazioni = computed(() => Math.max(0, tutteLeRegistrazioni.value - primeRegistrazioni.value.length));
const sottoDelleRegistrazioni = computed(() => registrazioniDopoLAssemblea(quante.value, giornoItaliano(props.delibera.versione.data)));
/** Le persone cambiate, non le righe: una persona con due unità ha due righe. Dal server; se non le manda, le righe. */
const personeDiverse = computed(() => c.value.persone_diverse ?? c.value.persone_cambiate);
const persone = (n: number) => (n === 1 ? '1 persona' : `${n} persone`);
/** «È cambiato per 3 persone su 3.», sotto il titolo del conguaglio di ognuno; lo stesso numero della tessera. */
const personeSu = computed(() => (personeDiverse.value ? `È cambiato per ${persone(personeDiverse.value)}${c.value.persone_su ? ` su ${c.value.persone_su}` : ''}.` : ''));
const frasiDelleTessere = computed(() => {
    const parti: string[] = [];
    if (tutteLeRegistrazioni.value) parti.push(fraseDelleRegistrazioni(quante.value));
    if (personeDiverse.value) parti.push(`${persone(personeDiverse.value)} con un conguaglio diverso`);

    return parti.join(' · ');
});

/** Le persone cambiate, una tabella per gestione, nell'ordine in cui il server le manda. */
const perGestione = computed(() => {
    const per = new Map<string, typeof props.delibera.confronto.persone>();
    for (const p of c.value.persone) per.set(p.gestione, [...(per.get(p.gestione) ?? []), p]);

    return [...per.entries()].map(([gestione, persone]) => ({ gestione, persone }));
});
const altre = computed(() => Math.max(0, c.value.persone_cambiate - c.value.persone.length));
</script>

<template>
    <div class="space-y-3.5 px-4 py-3" data-testid="passo-delibera">
        <!-- Le tre cose da sapere -->
        <div class="grid gap-2 sm:grid-cols-3" data-testid="tessere-della-delibera">
            <div :class="TESSERA" data-testid="versione-approvata">
                <span :class="ETICHETTA">Il rendiconto</span>
                <span><span :class="[BADGE, VERDE]"><Check class="mr-0.5 size-3" aria-hidden="true" />Approvato</span></span>
                <span class="text-xs leading-snug text-muted-foreground">Versione {{ delibera.versione.numero }} · assemblea del {{ giornoItaliano(delibera.versione.data) }}<template v-if="delibera.versione.verbale"> · verbale {{ delibera.versione.verbale }}</template></span>
                <span><button type="button" :class="PULSANTE_DELLA_RIGA" data-azione="il-verbale" @click="emit('apri', 'verbale', 'Il verbale')">Il verbale<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button></span>
            </div>
            <div :class="TESSERA" data-testid="esito-del-riparto">
                <span :class="ETICHETTA">Il riparto</span>
                <span><span :class="[BADGE, ESITO_RIPARTO[delibera.riparto.esito].classi]">{{ ESITO_RIPARTO[delibera.riparto.esito].testo }}</span></span>
                <span class="text-xs leading-snug text-muted-foreground">{{ delibera.riparto.frase }}</span>
            </div>
            <div :class="TESSERA" data-testid="tessera-del-confronto">
                <span :class="ETICHETTA">Dall'approvazione a oggi</span>
                <span><span :class="[BADGE, c.cambiato ? AMBRA : VERDE]">{{ c.cambiato ? 'Cambiato' : 'Invariato' }}</span></span>
                <span class="text-xs leading-snug text-muted-foreground">{{ c.cambiato ? frasiDelleTessere || 'È cambiato qualcosa.' : 'I conti sono quelli approvati.' }}</span>
            </div>
        </div>

        <!-- Decisione 1309: il conguaglio dell'anno prima non è ancora riportato. Avvisa e non ferma. -->
        <div v-if="delibera.avviso_dell_anno_prima" :class="AVVISO_DA_FARE" data-testid="avviso-anno-prima">
            <div class="min-w-0 space-y-1">
                <p>{{ delibera.avviso_dell_anno_prima.frase }} {{ delibera.avviso_dell_anno_prima.nota }}</p>
                <Link :href="delibera.avviso_dell_anno_prima.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="riporta-anno-prima">{{ delibera.avviso_dell_anno_prima.etichetta }}<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
            </div>
        </div>

        <template v-if="c.cambiato">
            <!-- Che cosa è cambiato nei conti, voce per voce -->
            <section class="space-y-1.5" data-testid="confronto">
                <h3 class="text-[13px] font-semibold text-foreground">Che cosa è cambiato nei conti</h3>
                <div v-if="vociCambiate.length" class="overflow-x-auto" data-testid="voci-cambiate">
                    <table class="w-full min-w-[380px] text-xs tabular-nums">
                        <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Voce</th><th class="py-1 pr-2 text-right font-medium">Approvato</th><th class="py-1 pr-2 text-right font-medium">Oggi</th><th class="py-1 text-right font-medium">Differenza</th></tr></thead>
                        <tbody>
                            <tr v-for="(v, i) in vociCambiate" :key="i" class="border-t border-border" :data-voce="v.sotto ? 'sotto' : 'voce'">
                                <td class="py-1.5 pr-2 break-words" :class="v.sotto ? 'pl-5 text-muted-foreground' : ''">{{ v.etichetta }}</td>
                                <td class="py-1.5 pr-2 text-right whitespace-nowrap">{{ conSegno(v.prima) }}</td>
                                <td class="py-1.5 pr-2 text-right whitespace-nowrap">{{ conSegno(v.oggi) }}</td>
                                <td class="py-1.5 text-right whitespace-nowrap" :class="piu(v.prima, v.oggi) ? 'text-amber-800 dark:text-amber-300' : ''" data-testid="differenza-della-voce">{{ differenza(v.prima, v.oggi) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <ul v-if="frasiSenzaCifra.length" class="mt-2 space-y-0.5 text-xs text-muted-foreground" data-testid="frasi-senza-cifra"><li v-for="(f, i) in frasiSenzaCifra" :key="i">{{ f }}</li></ul>
                </div>
                <p v-else-if="c.frase" :class="AVVISO_DA_FARE" data-testid="frase-del-confronto">{{ c.frase }}</p>

                <!-- Le registrazioni dopo l'approvazione: una tabella, le prime cinque, il resto nel cassetto -->
                <section v-if="c.scritture.length" class="space-y-1.5 pt-3" data-testid="registrazioni-dopo">
                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                        <h3 class="min-w-0 flex-1 text-[13px] font-semibold text-foreground">Le registrazioni dopo l'approvazione</h3>
                        <button type="button" class="text-xs font-medium whitespace-nowrap text-muted-foreground underline underline-offset-2 hover:text-foreground" data-azione="come-funziona-registrazioni" @click="emit('guida', 'registrazioni_dopo')">Come funziona</button>
                    </div>
                    <p class="text-xs text-muted-foreground" data-testid="sotto-delle-registrazioni">{{ sottoDelleRegistrazioni }}</p>
                    <RigheDelleRegistrazioni :righe="primeRegistrazioni" @apri="(k, t) => emit('apri', k, t)" />
                    <div v-if="altreRegistrazioni > 0" class="border-t border-border pt-2">
                        <button type="button" :class="PULSANTE_DELLA_RIGA" data-azione="altre-registrazioni" @click="emit('apri', 'registrazioni', 'Le registrazioni dopo l\'approvazione')">e altre {{ altreRegistrazioni }}<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
                    </div>
                </section>
            </section>

            <!-- Il conguaglio di ognuno, una tabella per gestione -->
            <section v-if="perGestione.length" class="space-y-3" data-testid="persone-cambiate">
                <div v-for="(g, n) in perGestione" :key="g.gestione" class="space-y-1.5" :data-gestione="g.gestione">
                    <h3 class="text-[13px] font-semibold text-foreground">Il conguaglio di ognuno <span class="font-normal text-muted-foreground">· {{ g.gestione }} · il segno meno è un credito</span></h3>
                    <p v-if="n === 0 && personeSu" class="text-xs text-muted-foreground" data-testid="persone-su">{{ personeSu }}</p>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[380px] text-xs tabular-nums">
                            <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Persona</th><th class="py-1 pr-2 text-right font-medium">Approvato</th><th class="py-1 pr-2 text-right font-medium">Oggi</th><th class="py-1 text-right font-medium">Differenza</th></tr></thead>
                            <tbody>
                                <tr v-for="(p, i) in g.persone" :key="i" class="border-t border-border">
                                    <td class="py-1.5 pr-2 break-words">{{ nomeUnita(p.nome, p.unita) }}</td>
                                    <td class="py-1.5 pr-2 text-right whitespace-nowrap">{{ conSegno(p.prima) }}</td>
                                    <td class="py-1.5 pr-2 text-right whitespace-nowrap">{{ conSegno(p.oggi) }}</td>
                                    <td class="py-1.5 text-right whitespace-nowrap" :class="piu(p.prima, p.oggi) ? 'text-amber-800 dark:text-amber-300' : ''" data-testid="differenza-della-persona">{{ differenza(p.prima, p.oggi) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p v-if="altre > 0" class="text-xs text-muted-foreground">e altre {{ altre }}</p>
            </section>

            <div :class="AVVISO_DA_FARE" data-testid="che-cosa-vuol-dire">
                <p><span class="font-semibold">Che cosa vuol dire.</span> Il conguaglio che porti {{ annoDetto(nuovo, 'nel') }} è quello <span class="font-semibold">approvato</span>, cioè quello del verbale. Le registrazioni fatte dopo non entrano nel conguaglio di nessuno: vanno sui «Riporti da esercizi precedenti», e lo vedi alla conferma.</p>
            </div>
        </template>

        <!-- Le righe che restano fuori dal riporto -->
        <section v-if="delibera.fuori.length" class="space-y-1.5" data-testid="righe-fuori">
            <h3 class="text-[13px] font-semibold text-foreground">Restano fuori dal riporto</h3>
            <ul class="grid gap-1.5">
                <li v-for="(f, i) in delibera.fuori" :key="i" class="flex flex-wrap items-start justify-between gap-x-3 rounded-md border border-border bg-muted/30 px-3 py-1.5 text-xs leading-snug" :data-perche="f.perche">
                    <span class="min-w-0 break-words">{{ nomeUnita(f.nome, f.unita) }} · {{ f.gestione }}: {{ f.frase }}</span>
                    <Link :href="f.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="apri-il-conguaglio">Apri il conguaglio<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
                </li>
            </ul>
        </section>
    </div>
</template>
