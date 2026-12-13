<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il passo «Da decidere» di «Approva il 2026» (1.13.0-beta.3, tappa 5, ritocchi): una carta per ogni scelta che il clic non può fare da solo.
 *
 * - **Ogni carta** ha il titolo corto con il badge «Da scegliere» o «Scelto», «Come funziona» (apre la guida sulla scheda «Le scelte», alla sezione di quella
 *   carta), la riga del caso con le cifre, e le scelte come schede con il radio nero e la frase di ciò che fanno, scritta con i nomi e le cifre veri.
 * - **«Due importi»** ha due campi: la parte dell'inquilino, che si scrive con la virgola («50,00»), e quella del proprietario, che si calcola e non si scrive.
 * - **«Rate mai emesse»:** «Nel conguaglio» è una scheda con il radio; «Emettile adesso» una scheda con il pulsante «Emetti le rate…», che chiede alla pagina di aprire la finestra.
 * - Le scelte stanno nella pagina (`scelte`): qui si cambiano e basta; il pulsante «Avanti» resta spento finché non sono tutte fatte.
 */
import { Link, router } from '@inertiajs/vue3';
import { Check, Send } from 'lucide-vue-next';
import MoneyInput from '@/components/MoneyInput.vue';
import SchedaDellaScelta from '@/components/gestionale/esercizi/approvazione/SchedaDellaScelta.vue';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import {
    chiaveDellAcconto, chiaveDellInquilino, dueImporti, fraseDelleRate, haLaScelta, paroleDellInquilino, proprietariDi, type Carta, type RataMaiEmessa, type Scelte, type SceltaDellAcconto, type SceltaDellInquilino,
} from '@/lib/gestionale/esercizi/approvazione';

const props = defineProps<{
    carte: Carta[];
    scelte: Scelte;
    /** Dove si emettono le rate mai emesse, se il server non ne manda l'elenco; e dove si riallineano i fondi. */
    emissione: string;
    riallineaFondi: string;
    /** L'anno del nuovo esercizio e quello che si chiude. */
    nuovo: string;
    vecchio: string;
    condominioId: number;
}>();
/** `emetti` chiede alla pagina di aprire la finestra delle rate mai emesse: sta alla pagina, perché la carta sparisce appena l'ultima rata è emessa. */
const emit = defineEmits<{ (e: 'guida', sezione: string): void; (e: 'emetti', rate: RataMaiEmessa[]): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
const COLLEGAMENTO = 'text-xs font-medium whitespace-nowrap text-foreground underline underline-offset-2 hover:text-muted-foreground';
const AVVISO = 'flex items-start gap-1.5 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
const SCHEDE = 'grid gap-2 sm:grid-cols-2';
const CAMPO = 'h-[30px] w-full rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] tabular-nums text-foreground dark:border-border';
/** Il campo scrive «50,00», non «0.00»: la virgola dei decimali e il punto delle migliaia, due cifre, vuoto finché non si scrive. */
const OPZIONI_DEL_CAMPO = { prefix: '', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: true, masked: true, disableNegative: true };

const chiave = (c: Carta): string => {
    switch (c.chiave) {
        case 'inquilino': return `inquilino-${chiaveDellInquilino(c)}`;
        case 'gestione': return `gestione-${c.gestione_id}`;
        case 'accordo': return `accordo-${c.accordo_id}`;
        case 'saldo': return `saldo-${c.saldo_id}`;
        default: return c.chiave;
    }
};
/** Il titolo corto della carta; senza quello che il server manda, la frase di prima. */
const titolo = (c: Carta): string => c.titolo ?? c.frase;
/** La riga sotto il titolo: il caso con le cifre; con un titolo e senza il caso, la frase di prima. */
const corpo = (c: Carta): string | null => c.caso ?? (c.titolo ? c.frase : null);

/** Gli acconti rimasti (Coda 1078): una scelta per riga, o la stessa per tutte con i due pulsanti in testa (da due righe in su). */
const SCELTE_DELL_ACCONTO: Array<{ valore: SceltaDellAcconto; nome: string }> = [{ valore: 'conguaglio', nome: 'Nel conguaglio' }, { valore: 'acconto', nome: 'Resta un acconto' }];
const scegliAcconto = (a: { gestione_id: number; anagrafica_id: number }, valore: SceltaDellAcconto) => { props.scelte.acconti[chiaveDellAcconto(a)] = valore; };
const tuttiGliAcconti = (c: Extract<Carta, { chiave: 'acconti' }>, valore: SceltaDellAcconto) => { for (const a of c.persone) scegliAcconto(a, valore); };

const riallinea = () => router.post(props.riallineaFondi, {}, { preserveScroll: true, preserveState: true });
const scegliInquilino = (c: Extract<Carta, { chiave: 'inquilino' }>, valore: SceltaDellInquilino) => {
    const k = chiaveDellInquilino(c);
    props.scelte.inquilini[k] = { ...(props.scelte.inquilini[k] ?? { importo: '', nota: '' }), scelta: valore };
};
</script>

<template>
    <div class="py-1.5" data-testid="passo-decidere">
        <p v-if="carte.length === 0" class="px-4 py-2 text-[13px] text-muted-foreground">Non c'è niente da decidere.</p>
        <section v-for="(c, i) in carte" :key="chiave(c)" :data-carta="c.chiave" class="space-y-2.5 px-4 py-3" :class="i > 0 ? 'border-t border-border' : ''">
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5">
                <h3 class="min-w-0 flex-1 basis-56 text-[13px] leading-snug font-semibold break-words text-foreground" data-testid="frase-della-carta">{{ titolo(c) }}</h3>
                <span class="flex shrink-0 items-center gap-2">
                    <button type="button" :class="COLLEGAMENTO" class="text-muted-foreground" data-azione="come-funziona" @click="emit('guida', c.chiave)">Come funziona</button>
                    <span :class="[BADGE, haLaScelta(c, scelte) ? VERDE : AMBRA]" data-testid="badge-della-carta">
                        <Check v-if="haLaScelta(c, scelte)" class="mr-0.5 size-3" aria-hidden="true" />{{ haLaScelta(c, scelte) ? 'Scelto' : 'Da scegliere' }}
                    </span>
                </span>
            </div>
            <p v-if="corpo(c)" class="text-[13px] leading-snug break-words text-foreground" data-testid="caso-della-carta">{{ corpo(c) }}</p>

            <!-- Il riparto di cui il verbale non parla (1313): due schede con la riga che spiega -->
            <template v-if="c.chiave === 'riparto'">
                <p :class="AVVISO" data-testid="avviso-art-63">{{ c.avviso }}</p>
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="riporta" gruppo="riparto" nome="Riporta il conguaglio" :attiva="scelte.riparto === 'riporta'"
                        :nota="`${c.persone === 1 ? '1 persona' : `${c.persone} persone`}, ${euro(c.netto)} netti, nel ${nuovo}. Resta scritto che il verbale non lo diceva`" @scegli="scelte.riparto = 'riporta'" />
                    <SchedaDellaScelta valore="aspetta" gruppo="riparto" nome="Aspetta il riparto" :attiva="scelte.riparto === 'aspetta'"
                        nota="Come con il riparto «no»: i conguagli restano proposte, e li riporti dopo" @scegli="scelte.riparto = 'aspetta'" />
                </div>
            </template>

            <!-- I fondi da riallineare: si fa da «Giroconti», e qui un pulsante -->
            <template v-else-if="c.chiave === 'fondi'">
                <button type="button" :class="PULSANTE_CHIARO" data-azione="riallinea-fondi" @click="riallinea">Riallinea i fondi</button>
            </template>

            <!-- Un inquilino senza rate: quattro schede con la frase di ciò che fanno, e per «Due importi» le due cifre -->
            <template v-else-if="c.chiave === 'inquilino'">
                <div :class="SCHEDE">
                    <SchedaDellaScelta v-for="(etichetta, valore) in c.scelte" :key="valore" :valore="String(valore)" :gruppo="`inquilino-${chiaveDellInquilino(c)}`" :nome="etichetta"
                        :attiva="scelte.inquilini[chiaveDellInquilino(c)]?.scelta === valore"
                        :frase="paroleDellInquilino(c, nuovo, euro)[valore as SceltaDellInquilino]?.cosa" :nota="paroleDellInquilino(c, nuovo, euro)[valore as SceltaDellInquilino]?.nota"
                        @scegli="scegliInquilino(c, valore as SceltaDellInquilino)" />
                </div>
                <div v-if="scelte.inquilini[chiaveDellInquilino(c)]?.scelta === 'due_importi'" class="grid max-w-[520px] gap-2.5 sm:grid-cols-2" data-testid="due-importi">
                    <label class="grid gap-1 text-xs text-muted-foreground">A {{ c.nome }}, dal condominio
                        <MoneyInput v-model="scelte.inquilini[chiaveDellInquilino(c)].importo" :money-options="OPZIONI_DEL_CAMPO" :class="CAMPO" placeholder="0,00" data-testid="importo-dell-inquilino" />
                    </label>
                    <div class="grid gap-1 text-xs text-muted-foreground">A {{ proprietariDi(c) }}, che se lo fa rimborsare
                        <p class="flex h-[30px] items-center gap-1.5 rounded-lg border border-dashed border-neutral-300 bg-muted/50 px-2.5 text-[13px] tabular-nums text-foreground dark:border-border" data-testid="importo-del-proprietario">
                            <template v-if="dueImporti(c.parte, scelte.inquilini[chiaveDellInquilino(c)].importo)">
                                {{ euro(dueImporti(c.parte, scelte.inquilini[chiaveDellInquilino(c)].importo)!.proprietario) }}
                                <span class="text-xs text-muted-foreground">= {{ euro(c.parte) }} − {{ euro(dueImporti(c.parte, scelte.inquilini[chiaveDellInquilino(c)].importo)!.inquilino) }}</span>
                            </template>
                            <template v-else>—</template>
                        </p>
                    </div>
                </div>
            </template>

            <!-- Le rate mai emesse: «Nel conguaglio» è una scheda con il radio, «Emettile adesso» una scheda con il pulsante -->
            <template v-else-if="c.chiave === 'rate_mai_emesse'">
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="nel_conguaglio" gruppo="rate-mai-emesse" nome="Nel conguaglio" :attiva="scelte.rate_mai_emesse === 'nel_conguaglio'"
                        :frase="`I ${euro(c.importo)} vanno nei saldi del ${nuovo}, persona per persona. ${c.rate?.length ? fraseDelleRate(c.rate, vecchio) : 'La rata'} risulta «portata nel ${nuovo}» e non si emette più.`"
                        @scegli="scelte.rate_mai_emesse = 'nel_conguaglio'" />
                    <div class="flex min-w-0 items-start gap-2.5 rounded-lg border border-neutral-300 bg-card p-3 text-left text-[13px] leading-snug dark:border-border" data-scelta="emettile_adesso">
                        <span class="w-4 shrink-0" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-foreground">Emettile adesso</span>
                            <span class="mt-0.5 block text-xs break-words text-foreground">{{ (c.rate?.length ?? 2) === 1
                                ? `Emetti la rata nel ${nuovo}, alla data che scegli. Tiene la sua scadenza del ${vecchio}, diventa una rata da pagare, e la ritrovi al passo «Rate non pagate».`
                                : `Emetti le rate nel ${nuovo}, alla data che scegli. Tengono le loro scadenze del ${vecchio}, diventano rate da pagare, e le ritrovi al passo «Rate non pagate».` }}</span>
                            <span class="mt-2 block">
                                <button v-if="c.rate?.length" type="button" :class="PULSANTE_CHIARO" data-azione="emetti-adesso" @click="emit('emetti', c.rate ?? [])"><Send class="size-3.5 shrink-0" aria-hidden="true" />Emetti le rate…</button>
                                <Link v-else :href="emissione" prefetch :class="COLLEGAMENTO" data-azione="emetti-adesso">Emettile adesso</Link>
                            </span>
                        </span>
                    </div>
                </div>
            </template>

            <!-- Una gestione che il nuovo esercizio non ha (1301) -->
            <template v-else-if="c.chiave === 'gestione'">
                <div :class="SCHEDE">
                    <SchedaDellaScelta v-if="c.possibili.includes('ordinaria')" valore="ordinaria" :gruppo="`gestione-${c.gestione_id}`" :nome="`Sull'ordinaria «${c.ordinaria?.nome}»`" :attiva="scelte.gestioni[c.gestione_id] === 'ordinaria'"
                        frase="Si somma ai saldi dell'ordinaria: ognuno ha un saldo solo, chiesto con le rate dell'ordinaria." @scegli="scelte.gestioni[c.gestione_id] = 'ordinaria'" />
                    <SchedaDellaScelta v-if="c.possibili.includes('sua')" valore="sua" :gruppo="`gestione-${c.gestione_id}`" nome="Su una gestione sua" :attiva="scelte.gestioni[c.gestione_id] === 'sua'"
                        :frase="`«${c.nome}» continua nel ${nuovo}, con i suoi saldi. Li chiedi con un piano rate suo.`" @scegli="scelte.gestioni[c.gestione_id] = 'sua'" />
                </div>
            </template>

            <!-- Un accordo di rientro (1302) -->
            <template v-else-if="c.chiave === 'accordo'">
                <!-- Le date e la cifra dell'accordo le dice già il caso, in testa alla carta: qui solo le due schede. -->
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="restano" :gruppo="`accordo-${c.accordo_id}`" nome="Restano sull'accordo" :attiva="scelte.accordi[c.accordo_id] === 'restano'"
                        :frase="`Le rate restano con le date concordate, e il saldo del ${nuovo} non le conta.`" @scegli="scelte.accordi[c.accordo_id] = 'restano'" />
                    <SchedaDellaScelta valore="nel_saldo" :gruppo="`accordo-${c.accordo_id}`" nome="Nel saldo, e l'accordo si chiude" :attiva="scelte.accordi[c.accordo_id] === 'nel_saldo'"
                        :frase="`Ciò che manca va nel saldo del ${nuovo}, e l'accordo si chiude con la nota «Rate portate nel ${nuovo} con la chiusura del ${vecchio}».`" @scegli="scelte.accordi[c.accordo_id] = 'nel_saldo'" />
                </div>
            </template>

            <!-- Gli acconti rimasti in una gestione che finisce (Coda 1078): le due scelte spiegate, e una riga per persona con i suoi due radio -->
            <template v-else-if="c.chiave === 'acconti'">
                <!-- Le due scelte si spiegano in due righe e non in due schede: le schede della pagina si cliccano, queste no (la scelta è per persona) -->
                <div class="grid gap-1 text-[13px] leading-snug break-words text-foreground" data-testid="acconti-le-due-scelte">
                    <p><span class="font-semibold">Nel conguaglio:</span> {{ c.nel_conguaglio }}</p>
                    <p><span class="font-semibold">Resta un acconto:</span> {{ c.resta_un_acconto }}</p>
                </div>
                <div v-if="c.persone.length >= 2" class="flex flex-wrap items-center gap-2" data-testid="acconti-per-tutti">
                    <button type="button" :class="PULSANTE_CHIARO" data-azione="tutti-nel-conguaglio" @click="tuttiGliAcconti(c, 'conguaglio')">Tutti nel conguaglio</button>
                    <button type="button" :class="PULSANTE_CHIARO" data-azione="tutti-come-acconto" :disabled="!c.ordinaria" @click="tuttiGliAcconti(c, 'acconto')">Tutti come acconto</button>
                </div>
                <ul class="divide-y divide-border rounded-lg border border-neutral-300 dark:border-border" data-testid="acconti-persone">
                    <li v-for="a in c.persone" :key="chiaveDellAcconto(a)" class="flex flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between" :data-acconto="chiaveDellAcconto(a)">
                        <span class="min-w-0 flex-1 text-[13px] leading-snug">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-semibold break-words text-foreground">{{ a.nome }}</span>
                                <span :class="[BADGE, scelte.acconti[chiaveDellAcconto(a)] !== undefined ? VERDE : AMBRA]" data-testid="badge-dell-acconto">
                                    <Check v-if="scelte.acconti[chiaveDellAcconto(a)] !== undefined" class="mr-0.5 size-3" aria-hidden="true" />{{ scelte.acconti[chiaveDellAcconto(a)] !== undefined ? 'Scelto' : 'Da scegliere' }}
                                </span>
                            </span>
                            <span class="mt-0.5 block text-xs break-words text-muted-foreground" data-testid="frase-dell-acconto">{{ a.frase }}</span>
                        </span>
                        <span class="flex shrink-0 flex-wrap gap-2" role="radiogroup" :aria-label="`Che cosa diventa l'acconto di ${a.nome}`">
                            <label v-for="x in SCELTE_DELL_ACCONTO" :key="x.valore" class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 has-[:checked]:border-neutral-950 dark:border-border dark:has-[:checked]:border-white"
                                :class="x.valore === 'acconto' && !c.ordinaria ? 'cursor-not-allowed opacity-50' : ''"
                                :data-scelta="x.valore">
                                <input type="radio" :name="`acconto-${chiaveDellAcconto(a)}`" :value="x.valore" :checked="scelte.acconti[chiaveDellAcconto(a)] === x.valore"
                                    :disabled="x.valore === 'acconto' && !c.ordinaria" class="shrink-0 accent-neutral-950 dark:accent-white" @change="scegliAcconto(a, x.valore)" />
                                {{ x.nome }}
                            </label>
                        </span>
                    </li>
                </ul>
            </template>

            <!-- Un saldo scritto a mano (1262) -->
            <template v-else-if="c.chiave === 'saldo'">
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="tieni" :gruppo="`saldo-${c.saldo_id}`" nome="Tieni il saldo scritto" :attiva="scelte.saldi[c.saldo_id] === 'tieni'"
                        frase="Resta, e il riporto si aggiunge come riga in più: la persona ha due righe." @scegli="scelte.saldi[c.saldo_id] = 'tieni'" />
                    <SchedaDellaScelta valore="sostituisci" :gruppo="`saldo-${c.saldo_id}`" nome="Sostituiscilo con il riporto" :attiva="scelte.saldi[c.saldo_id] === 'sostituisci'"
                        frase="Il saldo scritto si toglie, e resta il riporto." @scegli="scelte.saldi[c.saldo_id] = 'sostituisci'" />
                </div>
            </template>
        </section>
    </div>
</template>
