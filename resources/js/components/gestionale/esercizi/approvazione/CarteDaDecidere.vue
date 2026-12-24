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
 * - **«Due importi»** ha due campi: la parte dell'inquilino, che si scrive con la virgola («50,00»), e quella del proprietario, che si calcola e non si scrive. Su un credito
 *   le due cifre si scrivono e si leggono senza il meno, e le parole dicono in quale saldo vanno (Coda 1220).
 * - **«Rate mai emesse»:** «Nel conguaglio» è una scheda con il radio; «Emettile adesso» una scheda con il pulsante «Emetti le rate…», che chiede alla pagina di aprire la finestra.
 * - **Le unità della stessa persona** (Coda 1057, decisioni 1383 e 1385): una riga per persona con «Per unità» e «Compensa», la casella «Usa il credito … per …» fra
 *   gestioni, le cifre della divisione quando il credito si divide fra più debiti, e la frase di che cosa succede nel nuovo anno. La carta è «Facoltativa»: ferma
 *   «Avanti» solo se le cifre scritte a mano non tornano.
 * - Le scelte stanno nella pagina (`scelte`): qui si cambiano e basta; il pulsante «Avanti» resta spento finché non sono tutte fatte.
 */
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Check, Send } from 'lucide-vue-next';
import MoneyInput from '@/components/MoneyInput.vue';
import SchedaDellaScelta from '@/components/gestionale/esercizi/approvazione/SchedaDellaScelta.vue';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import {
    chiaveDellAcconto, chiaveDellInquilino, cifreDelCompenso, dueImporti, eUnImporto, fraseDelleRate, gruppiDelCompenso, haLaScelta, modoDelCompenso, paroleDellInquilino, proprietariDi, risultanoPortate, scegliIlCompenso, scrittoAMano,
    type Carta, type PersonaDaCompensare, type RataMaiEmessa, type Scelte, type SceltaDellAcconto, type SceltaDellInquilino,
} from '@/lib/gestionale/esercizi/approvazione';
import { annoDetto } from '@/lib/gestionale/esercizi/nomeDellEsercizio';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { PULSANTE_CHIARO } from '@/components/impostazioni/caselle/classi';

const props = defineProps<{
    carte: Carta[];
    scelte: Scelte;
    /** Dove si emettono le rate mai emesse, se il server non ne manda l'elenco; e dove si riallineano i fondi. */
    emissione: string;
    riallineaFondi: string;
    /** L'anno del nuovo esercizio e quello che si chiude. */
    nuovo: string;
    vecchio: string;
    /** «2027», «2026/2027»: l'anno nell'etichetta di una rata portata. */
    nuovoAnni?: string;
    condominioId: number;
}>();
/** `emetti` chiede alla pagina di aprire la finestra delle rate mai emesse: sta alla pagina, perché la carta sparisce appena l'ultima rata è emessa. */
const emit = defineEmits<{ (e: 'guida', sezione: string): void; (e: 'emetti', rate: RataMaiEmessa[]): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const VIOLA = 'bg-violet-50 text-violet-800 dark:bg-violet-950/50 dark:text-violet-300';
const COLLEGAMENTO = 'text-xs font-medium whitespace-nowrap text-foreground underline underline-offset-2 hover:text-muted-foreground';
const AVVISO = 'flex items-start gap-1.5 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
const SCHEDE = 'grid gap-2 sm:grid-cols-2';
const CAMPO = 'h-[30px] w-full rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] tabular-nums text-foreground dark:border-neutral-700 dark:bg-neutral-800';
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

/** I saldi scritti a mano (Coda 1227): chi ha scritto i conguagli di tutti prima di approvare sceglie una volta sola, dalla prima carta. */
const saldiAMano = computed(() => props.carte.filter((c): c is Extract<Carta, { chiave: 'saldo' }> => c.chiave === 'saldo'));
const tuttiGiaConguaglio = () => { for (const c of saldiAMano.value) props.scelte.saldi[c.saldo_id] = 'gia'; };

const riallinea = () => router.post(props.riallineaFondi, {}, { preserveScroll: true, preserveState: true });
const scegliInquilino = (c: Extract<Carta, { chiave: 'inquilino' }>, valore: SceltaDellInquilino) => {
    const k = chiaveDellInquilino(c);
    props.scelte.inquilini[k] = { ...(props.scelte.inquilini[k] ?? { importo: '', nota: '' }), scelta: valore };
};

/** «Due importi»: le due cifre, con il segno della parte; e se la cifra scritta è più della parte, che la carta lo dica sotto il campo (Coda 1220). */
const divisa = (c: Extract<Carta, { chiave: 'inquilino' }>) => dueImporti(c.parte, props.scelte.inquilini[chiaveDellInquilino(c)]?.importo ?? '');
const troppo = (c: Extract<Carta, { chiave: 'inquilino' }>) => eUnImporto(props.scelte.inquilini[chiaveDellInquilino(c)]?.importo) && divisa(c) === null;

/* Le unità della stessa persona (Coda 1057) */
type CartaDelCompenso = Extract<Carta, { chiave: 'compensa' }>;
const modo = (p: PersonaDaCompensare) => modoDelCompenso(p, props.scelte);
/** «Compensa tutti» accende «Compensa» per chi si compensa nella stessa gestione; chi ha già la casella la tiene. La casella non si accende mai da qui (1385). */
const dopoTutti = ref(false);
const compensaTutti = (c: CartaDelCompenso) => {
    for (const p of c.persone) if (p.ha_stessa && modo(p) === 'unita') scegliIlCompenso(props.scelte, p, 'compensa');
    dopoTutti.value = true;
};
const tuttiPerUnita = (c: CartaDelCompenso) => { for (const p of c.persone) scegliIlCompenso(props.scelte, p, 'unita'); };
/** La casella sceglie anche «Compensa»; spenta, resta «Compensa» se la persona ha unità nella stessa gestione. */
const casella = (p: PersonaDaCompensare, accesa: boolean) => scegliIlCompenso(props.scelte, p, accesa ? 'anche_fra_gestioni' : p.ha_stessa ? 'compensa' : 'unita');
const BADGE_DEL_MODO = (p: PersonaDaCompensare): Array<{ testo: string; classi: string }> => {
    const m = modo(p);
    if (m === 'unita') return [{ testo: 'Per unità', classi: GRIGIO }];
    if (m === 'compensa') return [{ testo: 'Compensa', classi: VERDE }];

    return [...(p.ha_stessa ? [{ testo: 'Compensa', classi: VERDE }] : []), { testo: 'Fra gestioni', classi: VIOLA }];
};

/** Le cifre della divisione: «50,00» nel campo; la prima che si cambia copia la proposta, e poi si cambia quella. */
const inEuro = (centesimi: number) => (centesimi / 100).toFixed(2).replace('.', ',');
const cifraDelCampo = (p: PersonaDaCompensare, chiaveRiga: string): string => {
    const scritte = props.scelte.compensa[p.anagrafica_id]?.importi;

    return scritte?.[chiaveRiga] ?? inEuro(p.proposte.compensa?.importi[chiaveRiga] ?? 0);
};
function scriviLaCifra(p: PersonaDaCompensare, chiaveRiga: string, valore: string | number) {
    const testo = String(valore ?? '');
    // Il campo riscrive la cifra quando si apre: se non cambia, la proposta resta la proposta.
    if (centesimiDaImporto(testo) === centesimiDaImporto(cifraDelCampo(p, chiaveRiga)) && testo !== '') return;
    const proposta = p.proposte.compensa?.importi ?? {};
    const x = props.scelte.compensa[p.anagrafica_id] ?? { scelta: 'compensa' as const, importi: null };
    const importi = x.importi ?? Object.fromEntries(Object.entries(proposta).map(([k, v]) => [k, inEuro(v)]));
    props.scelte.compensa[p.anagrafica_id] = { scelta: 'compensa', importi: { ...importi, [chiaveRiga]: testo } };
}
const rigaDelCampo = (p: PersonaDaCompensare, chiaveRiga: string) => p.righe.find((r) => r.chiave === chiaveRiga);
/** La frase sotto la scelta: quella del server per la proposta; con le cifre scritte a mano, quella che il server rimanda dopo averle lette. */
function testoDelCompenso(p: PersonaDaCompensare): { testo: string; errore: boolean; attesa: boolean } {
    const m = modo(p);
    if (m === 'unita') return { testo: p.proposte.unita.testo, errore: false, attesa: false };
    const sbagliato = gruppiDelCompenso(p, props.scelte).find((g) => !g.torna);
    if (sbagliato) return { testo: `${sbagliato.frase} Nessuna unità può prendere più del suo debito.`, errore: true, attesa: false };
    if (!scrittoAMano(p, props.scelte)) return { testo: p.proposte[m]?.testo ?? p.testo, errore: false, attesa: false };
    const cifre = cifreDelCompenso(p, props.scelte);
    const letto = p.scelta === m && p.come_scritto && !!p.importi && Object.entries(p.importi).every(([k, v]) => cifre[k] === v);

    return { testo: p.testo, errore: false, attesa: !letto };
}
const minimoAMano = (somma: number, totale: number) => (somma > totale ? `${euro(somma - totale)} di troppo` : `mancano ${euro(totale - somma)}`);
</script>

<template>
    <div class="py-1.5" data-testid="passo-decidere">
        <p v-if="carte.length === 0" class="px-4 py-2 text-[13px] text-muted-foreground">Non c'è niente da decidere.</p>
        <section v-for="(c, i) in carte" :key="chiave(c)" :data-carta="c.chiave" class="space-y-2.5 px-4 py-3" :class="i > 0 ? 'border-t border-border' : ''">
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5">
                <h3 class="min-w-0 flex-1 basis-56 text-[13px] leading-snug font-semibold break-words text-foreground" data-testid="frase-della-carta">{{ titolo(c) }}</h3>
                <span class="flex shrink-0 items-center gap-2">
                    <button type="button" :class="COLLEGAMENTO" class="text-muted-foreground" data-azione="come-funziona" @click="emit('guida', c.chiave)">Come funziona</button>
                    <span v-if="c.chiave === 'compensa'" :class="[BADGE, GRIGIO]" data-testid="badge-della-carta">Facoltativa</span>
                    <span v-else :class="[BADGE, haLaScelta(c, scelte) ? VERDE : AMBRA]" data-testid="badge-della-carta">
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
                        :nota="`${c.persone === 1 ? '1 persona' : `${c.persone} persone`}, ${euro(c.netto)} netti, ${annoDetto(nuovo, 'nel')}. Resta scritto che il verbale non lo diceva`" @scegli="scelte.riparto = 'riporta'" />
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
                    <label class="grid content-start gap-1 text-xs text-muted-foreground">{{ c.parte < 0 ? `Nel saldo di ${c.nome}` : `A ${c.nome}, dal condominio` }}
                        <MoneyInput v-model="scelte.inquilini[chiaveDellInquilino(c)].importo" :money-options="OPZIONI_DEL_CAMPO" :class="CAMPO" placeholder="0,00" data-testid="importo-dell-inquilino" />
                        <span v-if="troppo(c)" class="text-rose-600" data-testid="errore-importo">Da € 0,00 a {{ euro(Math.abs(c.parte)) }}, {{ c.parte < 0 ? 'il suo credito' : 'la sua parte' }}.</span>
                    </label>
                    <div class="grid content-start gap-1 text-xs text-muted-foreground">{{ c.parte < 0 ? `Nel saldo di ${proprietariDi(c)}, ma spetta a ${c.nome}` : `A ${proprietariDi(c)}, che se lo fa rimborsare` }}
                        <p class="flex h-[30px] items-center gap-1.5 rounded-lg border border-dashed border-neutral-300 bg-muted/50 px-2.5 text-[13px] tabular-nums text-foreground dark:border-border" data-testid="importo-del-proprietario">
                            <template v-if="divisa(c)">
                                {{ euro(Math.abs(divisa(c)!.proprietario)) }}
                                <span class="text-xs text-muted-foreground">= {{ euro(Math.abs(c.parte)) }} − {{ euro(Math.abs(divisa(c)!.inquilino)) }}</span>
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
                        :frase="`I ${euro(c.importo)} vanno nei saldi ${annoDetto(nuovo, 'del')}, persona per persona. ${c.rate?.length ? fraseDelleRate(c.rate, vecchio) : 'La rata'} ${risultanoPortate(c.rate?.length || 1, nuovoAnni ?? nuovo)} e non ${(c.rate?.length || 1) === 1 ? 'si emette' : 'si emettono'} più.`"
                        @scegli="scelte.rate_mai_emesse = 'nel_conguaglio'" />
                    <div class="flex min-w-0 items-start gap-2.5 rounded-lg border border-neutral-300 bg-card p-3 text-left text-[13px] leading-snug dark:border-border" data-scelta="emettile_adesso">
                        <span class="w-4 shrink-0" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-foreground">Emettile adesso</span>
                            <span class="mt-0.5 block text-xs break-words text-foreground">{{ (c.rate?.length ?? 2) === 1
                                ? `Emetti la rata ${annoDetto(nuovo, 'nel')}, alla data che scegli. Tiene la sua scadenza ${annoDetto(vecchio, 'del')}, diventa una rata da pagare, e la ritrovi al passo «Rate non pagate».`
                                : `Emetti le rate ${annoDetto(nuovo, 'nel')}, alla data che scegli. Tengono le loro scadenze ${annoDetto(vecchio, 'del')}, diventano rate da pagare, e le ritrovi al passo «Rate non pagate».` }}</span>
                            <span class="mt-2 block">
                                <button v-if="c.rate?.length" type="button" :class="PULSANTE_CHIARO" data-azione="emetti-adesso" @click="emit('emetti', c.rate ?? [])"><Send class="size-3.5 shrink-0" aria-hidden="true" />Emetti le rate…</button>
                                <Link v-else :href="emissione" prefetch :class="COLLEGAMENTO" data-azione="emetti-adesso">Emettile adesso</Link>
                            </span>
                        </span>
                    </div>
                </div>
            </template>

            <!-- Una gestione che il nuovo esercizio non ha (1301); con una strada sola la scheda è già scelta e il caso dice perché (1082) -->
            <template v-else-if="c.chiave === 'gestione'">
                <div v-if="c.possibili.length" :class="SCHEDE">
                    <SchedaDellaScelta v-if="c.possibili.includes('ordinaria')" valore="ordinaria" :gruppo="`gestione-${c.gestione_id}`" :nome="`Sull'ordinaria «${c.ordinaria?.nome}»`" :attiva="scelte.gestioni[c.gestione_id] === 'ordinaria' || c.possibili.length === 1"
                        frase="Si somma ai saldi dell'ordinaria: ognuno ha un saldo solo, chiesto con le rate dell'ordinaria." @scegli="scelte.gestioni[c.gestione_id] = 'ordinaria'" />
                    <SchedaDellaScelta v-if="c.possibili.includes('sua')" valore="sua" :gruppo="`gestione-${c.gestione_id}`" nome="Su una gestione sua" :attiva="scelte.gestioni[c.gestione_id] === 'sua' || c.possibili.length === 1"
                        :frase="`«${c.nome}» continua ${annoDetto(nuovo, 'nel')}, con i suoi saldi. Li chiedi con un piano rate suo.`" @scegli="scelte.gestioni[c.gestione_id] = 'sua'" />
                </div>
            </template>

            <!-- Un accordo di rientro (1302) -->
            <template v-else-if="c.chiave === 'accordo'">
                <!-- Le date e la cifra dell'accordo le dice già il caso, in testa alla carta: qui solo le due schede. -->
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="restano" :gruppo="`accordo-${c.accordo_id}`" nome="Restano sull'accordo" :attiva="scelte.accordi[c.accordo_id] === 'restano'"
                        :frase="`Le rate restano con le date concordate, e il saldo ${annoDetto(nuovo, 'del')} non le conta.`" @scegli="scelte.accordi[c.accordo_id] = 'restano'" />
                    <SchedaDellaScelta valore="nel_saldo" :gruppo="`accordo-${c.accordo_id}`" nome="Nel saldo, e l'accordo si chiude" :attiva="scelte.accordi[c.accordo_id] === 'nel_saldo'"
                        :frase="`Ciò che manca va nel saldo ${annoDetto(nuovo, 'del')}, e l'accordo si chiude con la nota «${c.nota}».`" @scegli="scelte.accordi[c.accordo_id] = 'nel_saldo'" />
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
                            <label v-for="x in SCELTE_DELL_ACCONTO" :key="x.valore" class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 has-[:checked]:border-neutral-950 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 dark:has-[:checked]:border-white"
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

            <!-- Le unità della stessa persona (Coda 1057): una riga per persona, «Per unità» di serie -->
            <template v-else-if="c.chiave === 'compensa'">
                <div class="grid gap-0.5 text-[13px] leading-snug break-words text-foreground" data-testid="compensa-le-scelte">
                    <p><span class="font-semibold">Per unità:</span> ogni unità tiene il suo saldo. Il credito si usa nelle rate di quell'unità, o all'incasso.</p>
                    <p v-if="c.persone.some((p) => p.ha_stessa)"><span class="font-semibold">Compensa:</span> il credito paga l'altra unità della stessa persona, nella stessa gestione. Resta scritto nel saldo, nella stampa del riporto e nel giornale.</p>
                    <p v-if="c.persone.some((p) => p.ha_fra)"><span class="font-semibold">Fra gestioni:</span> una casella in più, spenta, persona per persona: il credito di una gestione paga il debito di un'altra. Prima si paga il debito della stessa gestione.</p>
                </div>
                <div v-if="c.con_tutti" class="flex flex-wrap items-center gap-2" data-testid="compensa-per-tutti">
                    <button type="button" :class="PULSANTE_CHIARO" data-azione="compensa-tutti" @click="compensaTutti(c)">Compensa tutti</button>
                    <button type="button" :class="PULSANTE_CHIARO" data-azione="tutti-per-unita" @click="tuttiPerUnita(c)">Tutti per unità</button>
                    <span v-if="c.tutti" class="text-xs text-muted-foreground">{{ c.tutti }}</span>
                </div>
                <ul class="divide-y divide-border rounded-lg border border-neutral-300 dark:border-border" data-testid="compensa-persone">
                    <li v-for="p in c.persone" :key="p.anagrafica_id" class="flex flex-wrap items-start justify-between gap-x-3.5 gap-y-2 px-3 py-2.5" :data-persona="p.anagrafica_id" :data-modo="modo(p)">
                        <span class="min-w-0 flex-[1_1_260px] text-[13px] leading-snug">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-semibold break-words text-foreground">{{ p.nome }}</span>
                                <span v-for="b in BADGE_DEL_MODO(p)" :key="b.testo" :class="[BADGE, b.classi]" data-testid="badge-del-compenso">{{ b.testo }}</span>
                            </span>
                            <span class="mt-0.5 block text-xs break-words text-muted-foreground" data-testid="riassunto-del-compenso">{{ p.riassunto }}</span>
                        </span>
                        <span v-if="p.ha_stessa" class="flex shrink-0 flex-wrap gap-1.5" role="radiogroup" :aria-label="`Le unità di ${p.nome}`">
                            <label v-for="x in [{ valore: 'unita', nome: 'Per unità' }, { valore: 'compensa', nome: 'Compensa' }]" :key="x.valore"
                                class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 has-[:checked]:border-neutral-950 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 dark:has-[:checked]:border-white"
                                :data-scelta="x.valore">
                                <input type="radio" :name="`compensa-${p.anagrafica_id}`" :value="x.valore" :checked="x.valore === 'unita' ? modo(p) === 'unita' : modo(p) !== 'unita'"
                                    class="shrink-0 accent-neutral-950 dark:accent-white" @change="scegliIlCompenso(scelte, p, x.valore === 'unita' ? 'unita' : 'compensa')" />
                                {{ x.nome }}
                            </label>
                        </span>
                        <label v-if="p.ha_fra && p.casella" class="flex basis-full cursor-pointer items-start gap-2 text-xs font-semibold text-foreground" data-testid="casella-fra-gestioni">
                            <input type="checkbox" :checked="modo(p) === 'anche_fra_gestioni'" class="mt-0.5 size-3.5 shrink-0 accent-neutral-950 dark:accent-white"
                                @change="casella(p, ($event.target as HTMLInputElement).checked)" />
                            <span>{{ p.casella }}<span class="block font-normal text-muted-foreground">{{ modo(p) === 'anche_fra_gestioni' ? 'Fra gestioni.' : dopoTutti && c.con_tutti ? 'Fra gestioni. «Compensa tutti» non la accende.' : 'Fra gestioni. Spenta di serie.' }}</span></span>
                        </label>
                        <p v-if="p.frase_1135 && p.ha_fra" class="basis-full rounded-md border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-testid="frase-1135">{{ p.frase_1135 }}</p>
                        <template v-for="(g, gi) in gruppiDelCompenso(p, scelte)" :key="gi">
                            <div v-if="g.campi" class="basis-full overflow-hidden rounded-md border border-border" data-testid="divisione-del-credito">
                                <div v-for="k in g.chiavi" :key="k" class="flex items-center justify-between gap-2.5 border-b border-border px-2.5 py-1.5 text-xs" :data-riga="k">
                                    <span class="min-w-0 break-words text-foreground">{{ rigaDelCampo(p, k)?.unita }}<template v-if="!p.una_gestione"> · {{ rigaDelCampo(p, k)?.gestione }}</template>
                                        <span class="text-muted-foreground"> · debito {{ euro(rigaDelCampo(p, k)?.importo ?? 0) }}<template v-if="g.torna"> · {{ annoDetto(nuovo, 'nel') }} {{ euro((rigaDelCampo(p, k)?.importo ?? 0) - (cifreDelCompenso(p, scelte)[k] ?? 0)) }}</template></span>
                                    </span>
                                    <MoneyInput :model-value="cifraDelCampo(p, k)" :money-options="OPZIONI_DEL_CAMPO" placeholder="0,00" data-testid="cifra-del-compenso"
                                        :class="[CAMPO, 'w-28 shrink-0 text-right', !g.torna ? 'border-rose-400 bg-rose-50 dark:border-rose-800 dark:bg-rose-950/40' : '']"
                                        @update:model-value="(v: string | number) => scriviLaCifra(p, k, v)" />
                                </div>
                                <div class="flex items-center justify-between gap-2.5 bg-muted/50 px-2.5 py-1.5 text-xs font-semibold" data-testid="totale-della-divisione">
                                    <span :class="g.torna ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">Totale {{ euro(g.somma) }} su {{ euro(g.totale) }}</span>
                                    <span v-if="g.somma !== g.totale" class="font-normal text-rose-700 dark:text-rose-300">{{ minimoAMano(g.somma, g.totale) }}</span>
                                    <span v-else-if="!g.torna" class="font-normal text-rose-700 dark:text-rose-300">più del debito</span>
                                    <span v-else class="font-normal text-muted-foreground">{{ scrittoAMano(p, scelte) ? 'come hai scritto tu' : 'in proporzione ai debiti' }}</span>
                                </div>
                            </div>
                        </template>
                        <p class="basis-full rounded-md border border-border bg-muted/50 px-2.5 py-1.5 text-xs leading-snug break-words"
                            :class="[testoDelCompenso(p).errore ? 'text-rose-800 dark:text-rose-200' : 'text-foreground', testoDelCompenso(p).attesa ? 'opacity-60' : '']"
                            :aria-busy="testoDelCompenso(p).attesa" data-testid="dopo-del-compenso">{{ testoDelCompenso(p).testo }}</p>
                    </li>
                </ul>
                <p v-if="c.non_compaiono" class="text-xs text-muted-foreground" data-testid="non-compaiono">{{ c.non_compaiono }}</p>
            </template>

            <!-- Un saldo scritto a mano (1262): è già il conguaglio (Coda 1227), è un'altra cosa, o si toglie -->
            <template v-else-if="c.chiave === 'saldo'">
                <div v-if="saldiAMano.length >= 2 && c.saldo_id === saldiAMano[0].saldo_id" class="flex flex-wrap items-center gap-2" data-testid="saldi-per-tutti">
                    <button type="button" :class="PULSANTE_CHIARO" data-azione="tutti-gia-conguaglio" @click="tuttiGiaConguaglio">È già il conguaglio per tutti</button>
                    <span class="text-xs text-muted-foreground">Sono {{ saldiAMano.length }} saldi scritti a mano: poi puoi cambiare una carta alla volta.</span>
                </div>
                <div :class="SCHEDE">
                    <SchedaDellaScelta valore="gia" :gruppo="`saldo-${c.saldo_id}`" nome="È già questo conguaglio" :attiva="scelte.saldi[c.saldo_id] === 'gia'"
                        :frase="c.frase_gia ?? (c.differenza === 0 ? 'Resta, e del conguaglio non si aggiunge niente: le due cifre sono uguali.' : `Resta, e del conguaglio si aggiunge solo la differenza: ${euro(c.differenza)}.`)"
                        nota="Se l'hai scritto prima di approvare, per esempio per emettere le prime rate." @scegli="scelte.saldi[c.saldo_id] = 'gia'" />
                    <SchedaDellaScelta valore="tieni" :gruppo="`saldo-${c.saldo_id}`" nome="Tieni il saldo scritto" :attiva="scelte.saldi[c.saldo_id] === 'tieni'"
                        :frase="c.frase_tieni ?? (c.agli_eredi ? 'Resta, e il conguaglio va anche agli eredi: le due cifre si sommano.' : 'Resta, e il riporto si aggiunge come riga in più: la persona ha due righe.')" nota="Se è un'altra cosa: un acconto, o un debito di prima." @scegli="scelte.saldi[c.saldo_id] = 'tieni'" />
                    <SchedaDellaScelta valore="sostituisci" :gruppo="`saldo-${c.saldo_id}`" nome="Sostituiscilo con il riporto" :attiva="scelte.saldi[c.saldo_id] === 'sostituisci'"
                        :spenta="!c.si_sostituisce" :frase="c.si_sostituisce ? 'Il saldo scritto si toglie, e resta il riporto.' : `Non si può: ${c.perche}.`" @scegli="scelte.saldi[c.saldo_id] = 'sostituisci'" />
                </div>
            </template>
        </section>
    </div>
</template>
