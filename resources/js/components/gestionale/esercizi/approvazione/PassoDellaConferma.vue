<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il passo «Conferma» di «Approva il …» (1.13.0-beta.3, tappa 5, ritocchi), come la bozza approvata.
 *
 * - **Con scelte che mancano:** un riquadro solo, «Mancano N scelte prima di approvare», con una riga per scelta e «Vai» che porta al passo dove si fa. Le cifre
 *   non si dicono: cambiano con le scelte, e una scelta che manca non si dà per fatta.
 * - **Con tutto scelto:** tre tessere (il 2025 da terminato ad approvato; il conguaglio nel 2026 con le persone; i «Riporti da esercizi precedenti» se c'è il
 *   risultato), la tabella «Come si compone il conguaglio» con una colonna per gestione e «Insieme», poi «E poi»: gli inquilini, le loro rate non pagate che passano ai proprietari, gli accordi di rientro e i
 *   saldi scritti a mano (che cosa ne fa il clic), le persone con le unità compensate e, in una riga con «Vai», chi resta «Per unità» (Coda 1057), le righe fuori, le stagioni in
 *   corso, i saldi senza piano con il collegamento ↗ e il blocco.
 * - Il riporto rinviato («Aspetta il riparto») ha la sua forma: la tessera dice «resta una proposta» e non promette il riporto.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight } from 'lucide-vue-next';
import { PULSANTE_DELLA_RIGA } from '@/components/gestionale/esercizi/approvazione/pulsanteDellaRiga';
import { euroConMeno, euroConSegno as conSegnoDi } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import type { Conferma, Delibera, Passo } from '@/lib/gestionale/esercizi/approvazione';
import { annoDetto } from '@/lib/gestionale/esercizi/nomeDellEsercizio';

const props = defineProps<{
    conferma: Conferma;
    modo: 'approva' | 'riporta';
    oggetto: { il: string; anno: string };
    nuovo: string;
    delibera?: Delibera;
}>();
const emit = defineEmits<{ (e: 'vai', passo: Passo['chiave']): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const AVVISO_DA_FARE = 'flex items-start gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const TESSERA = 'grid content-start gap-1 rounded-[10px] border border-neutral-300 bg-card px-3 py-2.5 dark:border-border';
const ETICHETTA = 'text-xs font-medium text-muted-foreground';
const persone = (n: number) => `${n} ${n === 1 ? 'persona' : 'persone'}`;

const mancano = computed(() => props.conferma.mancano);
const primaMaiuscola = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);

/** Il risultato dell'anno: una cifra sola, con le gestioni dentro, che va sui «Riporti da esercizi precedenti». */
const risultato = computed(() => {
    const r = props.conferma.risultato;

    return r.length === 0 ? null : { totale: r.reduce((somma, x) => somma + x.importo, 0), frase: r.map((x) => x.frase).join('; ') };
});
/** Il segno e l'euro: «+ € 30,00» se le quote superano i costi, «− € 30,00» se i costi superano le quote. */
const euroConSegno = (v: number) => conSegnoDi(v, euroIntero);

const colonne = computed(() => props.conferma.riporto?.per_gestione ?? []);
/** L'intestazione di una colonna: il nome della gestione, e dove va se non è la sua («Tetto 2025», sull'ordinaria). */
const intestazione = (c: { nome: string; dove: string | null }) => (c.dove ? `«${c.nome}», ${c.dove.replace(/\s*«[^»]*»\s*$/, '')}` : c.nome);
const cifra = (v: number | null | undefined) => (v === null || v === undefined || v === 0 ? '—' : euro(v));
const somma = (voce: 'conguaglio' | 'non_pagate' | 'mai_emesse' | 'acconto' | 'compensato' | 'gia_scritto') => colonne.value.reduce((s, c) => s + (c[voce] ?? 0), 0);
/** Il credito passato da una gestione all'altra (Coda 1057): più dove si prende, meno dove arriva; «Insieme» fa € 0,00 e lo si scrive. */
const conCompensato = computed(() => colonne.value.some((c) => c.compensato));
const conRatePagate = computed(() => colonne.value.some((c) => c.non_pagate));
/** Il conguaglio che i saldi del nuovo anno hanno già, scritto a mano (Coda 1227). */
const conGiaScritti = computed(() => colonne.value.some((c) => c.gia_scritto));
const conAcconti = computed(() => colonne.value.some((c) => c.acconto));
const conRateMaiEmesse = computed(() => colonne.value.some((c) => c.mai_emesse));
const totaleInsieme = computed(() => props.conferma.riporto?.totale ?? colonne.value.reduce((s, c) => s + c.totale, 0));
</script>

<template>
    <div class="space-y-3.5 px-4 py-3" data-testid="passo-conferma">
        <!-- Le scelte che mancano: un riquadro solo, ognuna con «Vai» -->
        <template v-if="mancano.length">
            <div class="grid gap-1.5 rounded-[10px] border border-rose-200 bg-rose-50 px-3 py-2.5 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200" data-testid="scelte-che-mancano">
                <p class="text-[13px] font-semibold">{{ mancano.length === 1 ? 'Manca 1 scelta prima di approvare' : `Mancano ${mancano.length} scelte prima di approvare` }}</p>
                <div v-for="(m, i) in mancano" :key="`${i}-${m.chiave}`" class="flex items-center justify-between gap-3 text-xs" :data-manca="m.chiave">
                    <span class="min-w-0 break-words">{{ m.breve ?? m.frase }}</span>
                    <button v-if="m.passo" type="button" :class="PULSANTE_DELLA_RIGA" data-azione="vai" @click="emit('vai', m.passo)">Vai<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">Le cifre qui sotto cambiano quando fai le scelte che mancano.</p>
        </template>

        <template v-else>
            <!-- Le tre cifre che contano -->
            <div class="grid gap-2 sm:grid-cols-3" data-testid="tessere-della-conferma">
                <div :class="TESSERA" data-testid="tessera-dell-esercizio">
                    <span :class="ETICHETTA">{{ primaMaiuscola(oggetto.il) }}</span>
                    <span class="flex flex-wrap items-center gap-1.5">
                        <template v-if="modo === 'approva'"><span :class="[BADGE, GRIGIO]">Terminato</span><span aria-hidden="true">→</span></template>
                        <span :class="[BADGE, VERDE]">Approvato</span>
                    </span>
                    <span class="text-xs leading-snug text-muted-foreground">{{ primaMaiuscola(oggetto.il) }} non si scrive più, salvo «Rifai le scelte» e «Annulla».</span>
                </div>
                <div v-if="conferma.riporto" :class="TESSERA" data-testid="riporto">
                    <span :class="ETICHETTA">Il conguaglio {{ annoDetto(nuovo, 'nel') }}</span>
                    <span class="text-[15px] font-semibold tabular-nums text-foreground">{{ euro(conferma.riporto.totale) }}</span>
                    <span class="text-xs leading-snug text-muted-foreground"><template v-if="conferma.riporto.persone === 0 && conferma.riporto.per_gestione.some((g) => g.gia_scritto)">i conguagli sono già nei saldi scritti a mano</template><template v-else>per {{ persone(conferma.riporto.persone) }}, nei saldi iniziali</template></span>
                </div>
                <div v-else-if="conferma.proposta" :class="TESSERA" data-testid="riporto-rinviato">
                    <span :class="ETICHETTA">Il conguaglio {{ annoDetto(nuovo, 'nel') }}</span>
                    <span class="text-[15px] font-semibold tabular-nums text-foreground">{{ euro(conferma.proposta.totale) }}</span>
                    <span class="text-xs leading-snug text-muted-foreground">resta una proposta, per {{ persone(conferma.proposta.persone) }}: si riporta quando il riparto è approvato</span>
                </div>
                <div v-if="risultato" :class="TESSERA" data-testid="risultato">
                    <span :class="ETICHETTA">Sui «Riporti da esercizi precedenti»</span>
                    <span class="text-[15px] font-semibold tabular-nums text-foreground">{{ euroConSegno(risultato.totale) }}</span>
                    <span class="text-xs leading-snug text-muted-foreground">senza una persona: {{ risultato.frase }}</span>
                </div>
            </div>

            <!-- Come si compone il conguaglio: una colonna per gestione -->
            <section v-if="conferma.riporto && colonne.length" class="space-y-1.5" data-testid="composizione-del-conguaglio">
                <h3 class="text-[13px] font-semibold text-foreground">Come si compone il conguaglio {{ annoDetto(nuovo, 'nel') }}</h3>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[420px] text-xs tabular-nums">
                        <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium" /><th v-for="c in colonne" :key="c.gestione_id" class="py-1 pr-2 text-right font-medium" data-testid="colonna-della-gestione">{{ intestazione(c) }}</th>
                            <th v-if="colonne.length > 1" class="py-1 text-right font-medium">Insieme</th></tr></thead>
                        <tbody>
                            <tr class="border-t border-border" data-riga="conguaglio">
                                <td class="py-1.5 pr-2">Il conguaglio approvato<span v-if="delibera?.versione.verbale" class="text-muted-foreground"> · verbale {{ delibera.versione.verbale }}</span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.conguaglio) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ cifra(somma('conguaglio')) }}</td>
                            </tr>
                            <tr v-if="conRatePagate" class="border-t border-border" data-riga="non_pagate">
                                <td class="py-1.5 pr-2">Le rate non pagate<span class="text-muted-foreground"> · nel saldo<template v-if="conferma.riporto.chi_non_pagate">, {{ conferma.riporto.chi_non_pagate }}</template></span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.non_pagate) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ cifra(somma('non_pagate')) }}</td>
                            </tr>
                            <tr v-if="conRateMaiEmesse" class="border-t border-border" data-riga="mai_emesse">
                                <td class="py-1.5 pr-2">Le rate mai emesse<span class="text-muted-foreground"> · nel conguaglio<template v-if="conferma.riporto.rate_mai_emesse">, {{ conferma.riporto.rate_mai_emesse }}</template></span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.mai_emesse) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ cifra(somma('mai_emesse')) }}</td>
                            </tr>
                            <tr v-if="conAcconti" class="border-t border-border" data-riga="acconto">
                                <td class="py-1.5 pr-2">Gli acconti versati<span class="text-muted-foreground"> · a credito, nel saldo</span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.acconto) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ cifra(somma('acconto')) }}</td>
                            </tr>
                            <tr v-if="conGiaScritti" class="border-t border-border" data-riga="gia_scritto">
                                <td class="py-1.5 pr-2">Già scritto a mano {{ annoDetto(nuovo, 'nel') }}<span class="text-muted-foreground"> · resta nei saldi</span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.gia_scritto) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ cifra(somma('gia_scritto')) }}</td>
                            </tr>
                            <tr v-if="conCompensato" class="border-t border-border" data-riga="compensato">
                                <td class="py-1.5 pr-2">Compensato con altre gestioni<span class="text-muted-foreground"> · scelto da te<template v-if="conferma.riporto.persone_compensate">, {{ persone(conferma.riporto.persone_compensate) }}</template></span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ cifra(c.compensato) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap">{{ euro(somma('compensato')) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-neutral-300 font-semibold dark:border-border" data-riga="totale">
                                <td class="py-1.5 pr-2">Nei saldi {{ annoDetto(nuovo, 'del') }}<span class="font-normal text-muted-foreground"> · {{ persone(conferma.riporto.persone) }}</span></td>
                                <td v-for="c in colonne" :key="c.gestione_id" class="py-1.5 pr-2 text-right whitespace-nowrap">{{ euro(c.totale) }}</td>
                                <td v-if="colonne.length > 1" class="py-1.5 text-right whitespace-nowrap" data-testid="totale-insieme">{{ euro(totaleInsieme) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p v-if="conferma.riporto.persone_degli_inquilini" class="text-xs text-muted-foreground" data-testid="persone-degli-inquilini">Per questo le persone sono {{ conferma.riporto.persone }}: {{ conferma.riporto.persone_degli_inquilini === 1 ? 'un inquilino senza rate ha un saldo suo' : `${conferma.riporto.persone_degli_inquilini} inquilini senza rate hanno un saldo suo` }}.</p>
            </section>

            <!-- E poi -->
            <section class="space-y-1" data-testid="e-poi">
                <h3 class="text-[13px] font-semibold text-foreground">E poi</h3>
                <div v-for="(x, i) in conferma.inquilini ?? []" :key="'i' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="inquilino-della-conferma">
                    <span class="text-muted-foreground">{{ x.nome }}</span><span class="break-words">{{ x.frase }}</span>
                </div>
                <div v-for="(x, i) in conferma.rate_degli_inquilini ?? []" :key="'r' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="rate-dell-inquilino-nella-conferma">
                    <span class="text-muted-foreground">{{ x.nome }}</span><span class="break-words">{{ x.frase }}</span>
                </div>
                <div v-for="(x, i) in conferma.acconti ?? []" :key="'c' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="acconto-della-conferma">
                    <span class="text-muted-foreground">{{ x.chi }}</span><span class="break-words">{{ x.frase }}</span>
                </div>
                <div v-for="(x, i) in conferma.compensa ?? []" :key="'u' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="compenso-della-conferma">
                    <span class="text-muted-foreground">{{ x.chi }}</span><span class="break-words">{{ x.frase }}</span>
                </div>
                <div v-if="conferma.compensa_per_unita" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="compensa-per-unita">
                    <span class="text-muted-foreground">Credito e debito</span>
                    <span class="break-words">{{ conferma.compensa_per_unita }}
                        <button type="button" :class="PULSANTE_DELLA_RIGA" class="ml-1 align-middle" data-azione="vai" @click="emit('vai', 'decidere')">Vai<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button></span>
                </div>
                <div v-for="(x, i) in conferma.accordi_e_saldi ?? []" :key="'a' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="accordo-o-saldo-della-conferma">
                    <span class="text-muted-foreground">{{ x.chi }}</span><span class="break-words">{{ x.frase }}</span>
                </div>
                <div v-for="(f, i) in conferma.fuori" :key="'f' + i" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="riga-fuori">
                    <span class="text-muted-foreground">Resta fuori</span><span class="break-words">{{ f.nome }}{{ f.unita ? `, ${f.unita}` : '' }}, spesa {{ euro(f.spesa) }}. {{ f.frase }}</span>
                </div>
                <div v-for="g in conferma.in_corso" :key="g.gestione_id" class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="stagione-in-corso">
                    <span class="text-muted-foreground">In corso</span><span>La gestione «{{ g.nome }}» è in corso: non si tocca.</span>
                </div>
                <div v-for="s in conferma.senza_piano" :key="s.gestione_id" :class="AVVISO_DA_FARE" data-testid="senza-piano">
                    <div class="min-w-0 space-y-1">
                        <p>I saldi della gestione «{{ s.nome }}», {{ euro(s.importo) }} per {{ persone(s.persone) }}, non sono in nessun piano rate: {{ s.perche === 'stagione' ? 'la gestione è una stagione in corso' : 'il piano è fermo' }}. Una rata li chiede solo dentro un piano.</p>
                        <Link :href="s.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="rendi-incassabili">Rendi incassabili questi saldi<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
                    </div>
                </div>
                <!-- I saldi scritti a mano che il clic non conta: quelli dell'unità che non si sa dividere, e quelli di chi ha il conguaglio a zero -->
                <template v-for="(lista, quale) in { 'saldo-dell-unita': conferma.dell_unita ?? [], 'saldo-senza-conguaglio': conferma.senza_conguaglio ?? [] }" :key="quale">
                    <div v-for="s in lista" :key="s.saldo_id" :class="AVVISO_DA_FARE" :data-testid="quale">
                        <div class="min-w-0 space-y-1">
                            <p>{{ s.frase }}</p>
                            <Link :href="s.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="saldi-iniziali">Apri «Saldi iniziali»<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
                        </div>
                    </div>
                </template>
                <div class="grid gap-x-3 gap-y-0.5 py-1.5 text-xs leading-snug sm:grid-cols-[150px_minmax(0,1fr)]" data-testid="blocco">
                    <span class="text-muted-foreground">Il blocco</span><span class="break-words">{{ conferma.blocco.frase }}</span>
                </div>
            </section>
        </template>
    </div>
</template>
