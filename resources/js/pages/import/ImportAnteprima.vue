<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S4 — La conferma: che cosa sto per scrivere.
 *
 * 1. **Prima ciò che è da decidere, poi ciò che entra.** Le domande stanno in una card sola, in tre cassetti (ciò che esiste già, i nomi
 *    doppi, i saldi senza unità): finché ne resta una «Importa» è spento. Le cose decise vanno in fondo al loro cassetto, e si può
 *    sempre cambiare idea.
 * 2. **Le card in alto filtrano**, come nella verifica, senza chiamare il server: ogni richiesta rileggerebbe da capo tutti i file.
 * 3. **Di ciò che entra, chi possiede cosa viene per primo**: un'unità senza titolare non riceve rate e non entra in nessun riparto, e qui
 *    lo si vede prima di scrivere.
 * 4. **I saldi portano la riga della quadratura**: il totale non l'abbiamo chiesto, l'abbiamo letto nel file appena caricato.
 */
import { computed, nextTick, ref, type Component } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { AlertTriangle, Building2, CalendarDays, ChevronDown, CircleAlert, CircleCheck, CircleHelp, Minus, Table2, User, Users, Wallet } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import BarraImportazione from '@/components/import/BarraImportazione.vue';
import CassettoImportazione, { type StatoCassetto } from '@/components/import/CassettoImportazione.vue';
import ChiPossiedeCosa from '@/components/import/ChiPossiedeCosa.vue';
import RigaDecisione from '@/components/import/RigaDecisione.vue';
import SaldiDaAssegnare, { type SaldoDaAssegnare } from '@/components/import/SaldiDaAssegnare.vue';
import SaldiDiApertura, { type Saldi } from '@/components/import/SaldiDiApertura.vue';
import StradaImportazione from '@/components/import/StradaImportazione.vue';
import TestaImportazione from '@/components/import/TestaImportazione.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, TESTA_RIQUADRO } from '@/components/impostazioni/caselle/classi';
import type { TonoBadge } from '@/lib/cardElenco';
import type { Flash } from '@/types/flash';

type Collisione = {
    chiave_decisione: string; cosa: string; nome: string;
    esistente: string; motivo: string; scelte: string[];
    /**
     * Il condominio che c'è già, e chi importa non ha «Modifica condomini»: la scelta non si offre (la conferma la rifiuterebbe). La
     * persona che c'è già, e chi importa non ha «Modifica anagrafiche»: resta solo «Lascia com'è» (`scelte` lo dice).
     */
    senza_permesso?: boolean;
};
type NomeDoppio = { chiave: string; nome: string; pezzi: string[] };

const props = defineProps<{
    lotto: { uuid: string; stato: string };
    anteprima: {
        condominio: null | {
            nome: string; codice_fiscale: string | null; indirizzo: string;
            esercizio: null | { etichetta: string; dal: string; al: string; solare: boolean; straordinario?: boolean; senza_nome?: boolean };
        };
        collisioni: { totale: number; voci: Collisione[] };
        titolarita: {
            totale: number; unita_coinvolte: number; unita_senza_titolare: string[];
            elenco: { unita: string; persona: string; ruolo: string; nota: string | null }[];
        };
        persone: {
            totale: number; senza_codice_fiscale: number;
            da_dividere: NomeDoppio[];
            /** I nomi già divisi: nel file non ci sono più, e qui restano per poter tornare indietro. */
            divisi?: NomeDoppio[];
        };
        unita: { totale: number; elenco: { chiave: string; nome: string }[] };
        tabelle: { nome: string; partecipanti: number; somma: number; parziale: boolean; parti_uguali: boolean }[];
        saldi: null | Saldi;
        totale_record: number;
    };
    decisioni: Record<string, string>;
    confermabile: boolean;
    /**
     * Coda 759 (1) e (2), decisione 707 (2): perché i saldi non entrerebbero (`motivi`, con la strada per correggerlo), se si può
     * importare il resto senza (`possibile`: i saldi sono l'unica cosa che ferma la conferma) e che cosa non entra in quel caso.
     */
    senza_saldi: {
        possibile: boolean;
        motivi: { codice: string; motivo: string; strada: string }[];
        non_entra: { cosa: string; dettaglio: string }[];
    };
    /** Coda 646, decisione 707 (4): gli esercizi che resteranno aperti dopo la conferma, quando sono più d'uno. */
    esercizi_aperti: null | { nomi: string[]; piu_recente: string; titolo: string; testo: string };
    /** I saldi il cui numero corrisponde a più unità: l'amministratore sceglie l'unità di ognuno (il consiglio è solo indicato). */
    saldi_da_assegnare?: SaldoDaAssegnare[];
}>();

const page = usePage<{ flash: { message?: Flash } }>();
// «Decisione registrata» non si ripete in cima: la scelta si vede sulla sua riga, e l'avviso sposterebbe la pagina sotto il dito.
const flashMessage = computed(() => (page.props.flash.message?.type === 'success' ? undefined : page.props.flash.message));

const mostraGuida = ref(false);
const numero = (n: number, uno: string, piu: string) => `${n} ${n === 1 ? uno : piu}`;

// ── Le decisioni ───────────────────────────────────────────────────────────────────────────────────────────────────────────────

/** Le scelte appena fatte, che il server non ha ancora restituito: si vedono subito. */
const inViaggio = ref<Record<string, string>>({});
const aspettano: { chiave: string; scelta: string }[] = [];
let occupato = false;

/**
 * Una scelta alla volta: il server riscrive l'elenco intero delle decisioni, e due richieste insieme ne perderebbero una. Chi decide in
 * fretta non aspetta: la scelta si vede subito, e parte appena finisce quella prima.
 */
function decidi(chiave: string, scelta: string) {
    inViaggio.value = { ...inViaggio.value, [chiave]: scelta };
    aspettano.push({ chiave, scelta });
    mandaLaProssima();
}

function mandaLaProssima() {
    const prossima = occupato ? undefined : aspettano.shift();
    if (!prossima) return;
    occupato = true;
    router.put(route('import.decisione', props.lotto.uuid), prossima, {
        preserveScroll: true,
        onFinish: () => {
            occupato = false;
            if (!aspettano.some((a) => a.chiave === prossima.chiave)) {
                inViaggio.value = Object.fromEntries(Object.entries(inViaggio.value).filter(([k]) => k !== prossima.chiave));
            }
            mandaLaProssima();
        },
    });
}

const presa = (chiave: string): string | undefined => inViaggio.value[chiave] ?? props.decisioni[chiave];

type Cosa = {
    chiave: string;
    tipo: string;
    icona?: Component;
    nome: string;
    perche?: string;
    scelte: { valore: string; testo: string }[];
    decisa?: string;
    /** La voce che c'è già in archivio, per le note sotto la riga. */
    voce?: Collisione;
    nota?: string;
};

// Il condominio che c'è già, senza il permesso di scriverci dentro: non è una decisione che resta, è una porta chiusa.
const chiusa = (c: Collisione) => !!c.senza_permesso && c.cosa === 'condominio';
const senzaPermesso = computed(() => props.anteprima.collisioni.voci.find(chiusa) ?? null);

const ICONE: Record<string, Component> = { condominio: Building2, esercizio: CalendarDays, persona: User };
// L'esercizio si riconosce dal periodo, non dal nome: dire «lo stesso nome» sarebbe falso proprio dove si decide se fidarsi.
const MOTIVI: Record<string, string> = { codice_fiscale: 'lo stesso codice fiscale', periodo: 'lo stesso periodo', nome: 'lo stesso nome' };

// «Lascia com'è» va bene per una persona, non per un esercizio: lì non si conserva un dato, si **riusa** il contenitore.
function testoScelta(scelta: string, cosa: string): string {
    if (scelta === 'unisci') return 'Unisci';
    return cosa === 'esercizio' ? "Usa quello che c'è già" : "Lascia com'è";
}

const esistenti = computed<Cosa[]>(() => props.anteprima.collisioni.voci.map((c) => {
    const d = presa(c.chiave_decisione);
    const motivo = MOTIVI[c.motivo] ?? MOTIVI.nome;

    return {
        chiave: c.chiave_decisione, tipo: c.cosa, icona: ICONE[c.cosa], nome: c.nome, voce: c,
        perche: c.esistente === c.nome ? `c'è già in archivio, con ${motivo}` : `in archivio c'è già «${c.esistente}», con ${motivo}`,
        scelte: chiusa(c) ? [] : c.scelte.map((s) => ({ valore: s, testo: testoScelta(s, c.cosa) })),
        // «Unisci» su una persona senza il permesso di modificarla non vale (la conferma la rifiuterebbe): la voce resta aperta.
        decisa: d && !chiusa(c) && c.scelte.includes(d) ? d : undefined,
    };
}));

// In ordine alfabetico: divisi e da dividere arrivano in due elenchi, e cambiando idea la riga salterebbe di posto.
const nomiDoppi = computed(() => [...(props.anteprima.persone.divisi ?? []), ...props.anteprima.persone.da_dividere].sort((a, b) => a.nome.localeCompare(b.nome, 'it')));
const doppi = computed<Cosa[]>(() => nomiDoppi.value.map((d) => ({
    chiave: 'soggetto:' + d.chiave, tipo: 'nome doppio', nome: d.nome, nota: `Dividendo nascono ${d.pezzi.join(' e ')}.`,
    scelte: [{ valore: 'dividi', testo: 'Dividi in due' }, { valore: 'lascia', testo: "Lascia com'è" }],
    decisa: presa('soggetto:' + d.chiave),
})));

const saldiDaAssegnare = computed(() => (props.saldi_da_assegnare ?? []).map((s) => ({ ...s, scelta: inViaggio.value[s.chiave] ?? s.scelta })));
const saldiSenzaUnita = computed(() => saldiDaAssegnare.value.filter((s) => !s.scelta));

const aperta = (c: Cosa) => !c.decisa && c.scelte.length > 0;
const restano = computed(() => [...esistenti.value, ...doppi.value].filter(aperta).length + saldiSenzaUnita.value.length);
const tutte = computed(() => [...esistenti.value, ...doppi.value].filter((c) => c.scelte.length).length + saldiDaAssegnare.value.length);

// ── Le card, che filtrano ──────────────────────────────────────────────────────────────────────────────────────────────────────

type Filtro = 'da-decidere' | 'unita' | 'persone' | 'tabelle' | 'saldi';
type Gruppo = 'esistenti' | 'doppi' | 'saldi-da-assegnare';
type Sezione = 'titolarita' | 'tabelle' | 'saldi';
const MOSTRA: Record<Filtro, (Gruppo | Sezione)[]> = {
    'da-decidere': ['esistenti', 'doppi', 'saldi-da-assegnare'],
    unita: ['titolarita'],
    persone: ['esistenti', 'doppi', 'titolarita'],
    tabelle: ['tabelle'],
    saldi: ['saldi-da-assegnare', 'saldi'],
};
const dallIndirizzo = new URLSearchParams(page.url.split('?')[1] ?? '').get('mostra') as Filtro | null;
const filtro = ref<Filtro | null>(dallIndirizzo && Object.keys(MOSTRA).includes(dallIndirizzo) ? dallIndirizzo : null);
const siVede = (parte: Gruppo | Sezione) => !filtro.value || MOSTRA[filtro.value].includes(parte);

/** Il filtro sta nell'indirizzo, ma non chiama il server. */
function filtra(quale: string) {
    filtro.value = quale === filtro.value ? null : (quale as Filtro);
    toccati.value = {};
    router.replace({
        url: page.url.split('?')[0] + (filtro.value ? `?mostra=${filtro.value}` : ''),
        preserveScroll: true,
        preserveState: true,
    });
}

const ROSSO = 'text-rose-700 dark:text-rose-400';
const card = computed<CardNumero[]>(() => {
    const a = props.anteprima;
    const nonQuadra = !!a.saldi?.verificabile && !a.saldi.quadra;
    const voce = (chiave: Filtro, etichetta: string, quanti: number, icona: Component, altro: Partial<CardNumero> = {}): CardNumero =>
        ({ chiave, etichetta, numero: quanti, icona, attiva: filtro.value === chiave, coloreNota: 'text-muted-foreground', ...altro });

    return [
        voce('da-decidere', 'Da decidere', restano.value, CircleHelp, { colore: 'text-amber-700 dark:text-amber-400' }),
        voce('unita', 'Unità', a.unita.totale, Building2),
        voce('persone', 'Persone', a.persone.totale, Users, { nota: a.persone.senza_codice_fiscale ? `${a.persone.senza_codice_fiscale} senza codice fiscale` : undefined }),
        voce('tabelle', 'Tabelle millesimali', a.tabelle.length, Table2),
        voce('saldi', 'Saldi di apertura', a.saldi?.righe ?? 0, Wallet, {
            nota: a.saldi ? badgeSaldi.value.testo : undefined,
            ...(nonQuadra ? { colore: ROSSO, coloreNota: ROSSO } : {}),
        }),
    ];
});

// ── I cassetti ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────

/** I cassetti toccati a mano. Gli altri sono chiusi, finché una card non filtra o non c'è una porta chiusa da leggere. */
const toccati = ref<Record<string, boolean>>({});
const aperto = (nome: string) => toccati.value[nome] ?? (filtro.value !== null || (nome === 'esistenti' && senzaPermesso.value !== null));
const apriOChiudi = (nome: string) => (toccati.value = { ...toccati.value, [nome]: !aperto(nome) });

/** «Già decise»: chiuse finché c'è altro da decidere, aperte quando nel cassetto non resta che leggerle. */
const vediDecise = ref<Record<string, boolean>>({});

// Le richieste che decidono tante cose insieme. Le sceglie il server, con la stessa regola di qui.
const UNISCI_STESSO_CODICE_FISCALE = 'tutti:stesso-codice-fiscale';
const DIVIDI_I_NOMI_DOPPI = 'tutti:nomi-doppi';
const USA_I_CONSIGLI = 'saldi:consigli';

type Insieme = { testo: string; chiave: string; scelta: string };
/**
 * Solo le persone con lo stesso codice fiscale: sul solo nome ci si sbaglia, e quelli si guardano uno per uno. Il condominio no (decisione 1445 (3)):
 * «Unisci» gli riscrive nome e indirizzo con quelli del file, e si decide sulla sua riga.
 */
const stessoCodice = (righe: Cosa[]) => righe.filter((c) => aperta(c) && c.tipo === 'persona' && c.voce?.motivo === 'codice_fiscale' && c.voce.scelte.includes('unisci'));

const gruppi = computed(() => {
    const visti = filtro.value === 'persone' ? esistenti.value.filter((c) => c.tipo === 'persona') : esistenti.value;
    const persone = visti.filter((c) => c.tipo === 'persona').length;
    const cosa = [...visti.filter((c) => c.tipo !== 'persona').map((c) => c.tipo), ...(persone ? [numero(persone, 'persona', 'persone')] : [])].join(', ');
    const uguali = stessoCodice(visti).length;
    const interi = doppi.value.filter(aperta).length;
    const consigli = saldiSenzaUnita.value.filter((s) => s.consigliata).length;

    // Il pulsante tocca solo le persone: c'è anche con il filtro delle persone.
    const unisci: Insieme | null = uguali > 1
        ? { testo: `Unisci i ${uguali} con lo stesso codice fiscale`, chiave: UNISCI_STESSO_CODICE_FISCALE, scelta: 'unisci' } : null;

    const elenco: { nome: Gruppo; titolo: string; prima: string; spiega: string; righe: Cosa[]; restano: number; totale: number; insieme: Insieme | null }[] = [
        {
            nome: 'esistenti', righe: visti, restano: visti.filter(aperta).length, totale: visti.length,
            titolo: visti.length === 1 ? 'Una cosa esiste già in archivio' : `${visti.length} cose esistono già in archivio`,
            prima: cosa.charAt(0).toUpperCase() + cosa.slice(1),
            spiega: "«Unisci» aggiorna quello che hai con i dati del file. «Lascia com'è» tiene il tuo e ci collega unità, tabelle e saldi.",
            insieme: unisci,
        },
        {
            nome: 'doppi', righe: doppi.value, restano: interi, totale: doppi.value.length,
            titolo: doppi.value.length === 1 ? 'Un nome doppio' : `${doppi.value.length} nomi doppi`,
            prima: 'Due persone in un campo solo',
            spiega: 'Se le due persone esistono già in archivio, te lo chiedo dopo.',
            insieme: interi > 1 ? { testo: 'Dividili tutti', chiave: DIVIDI_I_NOMI_DOPPI, scelta: 'dividi' } : null,
        },
        {
            nome: 'saldi-da-assegnare', righe: [], restano: saldiSenzaUnita.value.length, totale: saldiDaAssegnare.value.length,
            titolo: saldiSenzaUnita.value.length
                ? numero(saldiDaAssegnare.value.length, "saldo: scegli l'unità", "saldi: scegli l'unità")
                : numero(saldiDaAssegnare.value.length, 'saldo con la sua unità', 'saldi con la loro unità'),
            prima: 'Lo stesso numero è di più unità',
            spiega: "Il riparto porta solo il numero dell'unità, e con quel numero ce ne sono più d'una. Dove la persona del saldo compare in una sola, te la consiglio.",
            insieme: consigli ? { testo: `Usa i consigli (${consigli})`, chiave: USA_I_CONSIGLI, scelta: 'usa' } : null,
        },
    ];

    return elenco.filter((g) => g.totale && siVede(g.nome)).map((g) => {
        const chiuso = g.nome === 'esistenti' && senzaPermesso.value !== null;
        const decise = g.righe.filter((c) => c.decisa);

        return {
            ...g,
            stato: (chiuso ? 'errori' : g.restano ? 'decidere' : 'pronto') as StatoCassetto,
            conto: g.restano ? `${g.restano} da decidere` : chiuso ? 'serve un permesso' : 'vedi le scelte',
            badge: chiuso ? 'da sistemare' : g.restano ? 'da decidere' : 'deciso',
            tono: (chiuso ? 'rosso' : g.restano ? 'ambra' : 'verde') as TonoBadge,
            daDecidere: g.righe.filter((c) => !c.decisa),
            decise,
            quanteDecise: g.nome === 'saldi-da-assegnare' ? g.totale - g.restano : decise.length,
            vediDecise: vediDecise.value[g.nome] ?? !g.restano,
        };
    });
});

/** La riga decisa va in fondo al cassetto: chi usa la tastiera passa alla prossima, invece di tornare in cima alla pagina. */
async function scegli(gruppo: Gruppo, c: Cosa, valore: string) {
    const eraAperta = aperta(c);
    decidi(c.chiave, valore);
    if (!eraAperta) return;
    await nextTick();
    document.querySelector<HTMLElement>(`[data-gruppo="${gruppo}"] [data-decisione][data-decisa=""] button`)?.focus({ preventScroll: true });
}

// ── Che cosa entra ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

const badgeSaldi = computed((): { testo: string; tono: TonoBadge } => {
    const s = props.anteprima.saldi;
    if (!s?.verificabile) return { testo: 'niente da quadrare', tono: 'neutro' };

    return s.quadra ? { testo: 'quadrano', tono: 'verde' } : { testo: 'non quadrano', tono: 'rosso' };
});

// La scelta dell'unità dei saldi non si corregge nel file: sta fra le cose da decidere, non fra i motivi.
const DA_SCEGLIERE = 'saldi.unita_da_scegliere';
const motiviDelFile = computed(() => props.senza_saldi.motivi.filter((m) => m.codice !== DA_SCEGLIERE));

const sezioni = computed(() => {
    const { titolarita: t, unita, tabelle, saldi } = props.anteprima;
    const senza = t.unita_senza_titolare.length;
    const elenco: { nome: Sezione; c_e: boolean; titolo: string; stato: StatoCassetto; conto: string; badge?: string; tono?: TonoBadge }[] = [
        {
            nome: 'titolarita', c_e: t.totale > 0 || unita.totale > 0, titolo: 'Chi possiede cosa', stato: senza ? 'avviso' : 'pronto',
            conto: t.totale ? `${t.totale} titolarità su ${t.unita_coinvolte} unità` : `${unita.totale} unità`,
            badge: senza ? `${senza} senza nessuno` : 'tutte assegnate', tono: senza ? 'ambra' : 'verde',
        },
        { nome: 'tabelle', c_e: tabelle.length > 0, titolo: 'Tabelle millesimali', stato: 'pronto', conto: numero(tabelle.length, 'tabella', 'tabelle') },
        {
            // Senza filtro i saldi stanno a destra, con i conti in vista: nell'elenco solo quando la loro card è accesa.
            nome: 'saldi', c_e: saldi !== null && filtro.value !== null, titolo: 'Saldi di apertura', stato: motiviDelFile.value.length ? 'errori' : 'pronto',
            conto: saldi ? `${numero(saldi.righe, 'saldo', 'saldi')}, ${saldi.somma_righe} in tutto` : '', badge: badgeSaldi.value.testo, tono: badgeSaldi.value.tono,
        },
    ];

    return elenco.filter((s) => s.c_e && siVede(s.nome));
});

const nonNeiFile = computed(() => {
    const a = props.anteprima;

    return [
        ...(a.unita.totale ? [] : ['Unità immobiliari']), ...(a.titolarita.totale ? [] : ['Chi possiede cosa']),
        ...(a.tabelle.length ? [] : ['Tabelle millesimali']), ...(a.saldi ? [] : ['Saldi di apertura']),
    ];
});

const saldiADestra = computed(() => props.anteprima.saldi !== null && !filtro.value);

// «Dove entra»: uno straordinario non è un anno, quindi niente «non solare»; senza un nome scritto il nome sono le date, che stanno già sotto
// (Coda 1103, scettico della tappa).
const nomeEsercizio = computed(() => {
    const e = props.anteprima.condominio?.esercizio;
    if (!e) return '';
    if (!e.straordinario) return `Esercizio ${e.etichetta}`;

    return e.senza_nome ? 'Esercizio straordinario' : `Esercizio straordinario ${e.etichetta}`;
});
const nonSolare = computed(() => {
    const e = props.anteprima.condominio?.esercizio;

    return !!e && !e.solare && !e.straordinario;
});

// ── La conferma ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

// Parte una volta sola: mentre la richiesta è in corso i due pulsanti sono spenti. Un doppio clic mandava due conferme, e la seconda, su
// un'importazione appena entrata, la riportava a metà (il server ora la rimanda all'esito; qui non si manda nemmeno). E aspettano che
// l'ultima scelta sia arrivata: una conferma partita prima importerebbe con quella vecchia.
const inviando = ref(false);
const fermo = computed(() => inviando.value || Object.keys(inViaggio.value).length > 0);
const finestra = ref(false);

function conferma(senzaSaldi: boolean) {
    finestra.value = false;
    if (fermo.value) return;
    router.post(route('import.conferma', props.lotto.uuid), senzaSaldi ? { senza_saldi: true } : {}, {
        onStart: () => { inviando.value = true; },
        onFinish: () => { inviando.value = false; },
    });
}

const puoConfermare = computed(() => props.confermabile && restano.value === 0 && !senzaPermesso.value);
// «Importa senza i saldi» aspetta le altre decisioni, come il pulsante principale; non l'unità dei saldi, che non entrano.
const puoSenzaSaldi = computed(() => props.senza_saldi.possibile && restano.value === saldiSenzaUnita.value.length && !senzaPermesso.value);

const barra = computed(() => {
    const ambra = { icona: CircleHelp, tinta: 'text-amber-700 dark:text-amber-300' };
    const rosso = { icona: CircleAlert, tinta: 'text-rose-700 dark:text-rose-300' };

    if (senzaPermesso.value) {
        return {
            ...rosso, titolo: `Per importare dentro «${senzaPermesso.value.esistente}» serve il permesso «Modifica condomini».`,
            sotto: "Chiedilo a chi amministra lo studio, oppure chiedigli di fare lui l'importazione.",
        };
    }
    if (restano.value) {
        return {
            ...ambra, titolo: restano.value === 1 ? 'Resta una cosa da decidere.' : `Restano ${restano.value} cose da decidere.`,
            sotto: puoSenzaSaldi.value ? 'Sono solo saldi: puoi anche importare il resto senza.' : motiviDelFile.value.length ? 'E i saldi non entrano: il perché è in «Saldi di apertura».' : '',
        };
    }
    if (motiviDelFile.value.length) {
        return { ...rosso, titolo: 'I saldi non entrano.', sotto: props.senza_saldi.possibile ? 'Correggi i file e ricaricali, oppure importa il resto senza i saldi.' : 'Correggi i file e ricaricali.' };
    }
    if (!props.confermabile && !fermo.value) {
        return { ...rosso, titolo: 'Restano errori da correggere.', sotto: 'Li trovi nella verifica dei file.' };
    }

    return {
        icona: CircleCheck, tinta: 'text-emerald-600 dark:text-emerald-400', titolo: tutte.value ? 'Tutto deciso: puoi importare.' : 'Tutto pronto: puoi importare.',
        sotto: 'Dopo puoi ancora annullare, finché nessuna operazione usa questi dati.',
    };
});
</script>

<template>
    <Head title="Cosa sto per scrivere" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <TestaImportazione titolo="Cosa sto per scrivere" indietro @guida="mostraGuida = true" />
            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <section :class="RIQUADRO"><StradaImportazione :passo="3" :uuid="props.lotto.uuid" /></section>

            <CardNumeriElenco :card="card" nome="conferma" aria-label="Mostra solo" @scegli="filtra" />

            <div class="grid items-start gap-5" :class="props.anteprima.condominio || saldiADestra ? 'lg:grid-cols-[minmax(0,1fr)_340px]' : ''">
                <div class="min-w-0 space-y-5">
                    <!-- Le domande, in cassetti: finché ne resta una «Importa» è spento. -->
                    <section v-if="gruppi.length" :class="[RIQUADRO, 'divide-y divide-border']" data-testid="da-decidere">
                        <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">{{ restano || senzaPermesso ? 'Da decidere' : 'Deciso' }}</h2></div>
                        <CassettoImportazione
                            v-for="g in gruppi"
                            :key="g.nome"
                            :nome="g.nome"
                            :data-gruppo="g.nome"
                            :stato="g.stato"
                            :titolo="g.titolo"
                            :prima="g.prima"
                            :conto="g.conto"
                            :badge="g.badge"
                            :tono="g.tono"
                            :aperto="aperto(g.nome)"
                            @apri="apriOChiudi(g.nome)"
                        >
                            <div class="flex flex-col gap-2 pb-2.5 text-xs leading-snug text-muted-foreground sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                                <p class="min-w-0">{{ g.spiega }}</p>
                                <button v-if="g.insieme" type="button" :class="[PULSANTE_CHIARO, 'self-start']" data-insieme @click="decidi(g.insieme.chiave, g.insieme.scelta)">
                                    {{ g.insieme.testo }}
                                </button>
                            </div>

                            <div v-if="g.nome === 'saldi-da-assegnare' ? g.restano : g.daDecidere.length" class="mb-2.5 divide-y divide-border rounded-lg border border-border last:mb-0">
                                <SaldiDaAssegnare v-if="g.nome === 'saldi-da-assegnare'" :saldi="saldiSenzaUnita" @scegli="decidi" />
                                <RigaDecisione
                                    v-for="c in g.daDecidere"
                                    :key="c.chiave"
                                    :nome="c.nome"
                                    :perche="c.perche"
                                    :scelte="c.scelte"
                                    :icona="c.icona"
                                    :tipo="c.tipo"
                                    @scegli="(v) => scegli(g.nome, c, v)"
                                >
                                    <p v-if="c.nota" class="mt-0.5 text-xs text-muted-foreground">{{ c.nota }}</p>
                                    <template v-if="c.voce">
                                        <p v-if="chiusa(c.voce)" class="mt-0.5 text-xs text-rose-700 dark:text-rose-300" data-senza-permesso>
                                            Per importare dentro «{{ c.voce.esistente }}» serve il permesso «Modifica condomini»: chiedilo a chi amministra lo
                                            studio, oppure chiedigli di fare lui l'importazione.
                                        </p>
                                        <!-- La persona che c'è già, senza «Modifica anagrafiche»: «Lascia com'è» resta, e porta in fondo. -->
                                        <p v-else-if="c.voce.senza_permesso" class="mt-0.5 text-xs text-muted-foreground" data-senza-permesso-persona>
                                            Per aggiornare «{{ c.voce.esistente }}» con i dati del file («Unisci») serve il permesso «Modifica anagrafiche»: chiedilo
                                            a chi amministra lo studio. Senza, scegli «Lascia com'è»: la scheda resta com'è e le unità vengono collegate lo stesso.
                                        </p>
                                        <p v-else-if="c.voce.motivo === 'nome'" class="mt-0.5 text-xs text-amber-800 dark:text-amber-300" data-sul-solo-nome>
                                            Sul solo nome ci si sbaglia: due «Rossi Mario» esistono davvero. Controlla prima di unire.
                                        </p>
                                    </template>
                                </RigaDecisione>
                            </div>

                            <!-- Le cose già decise, in fondo: si rileggono, e si può cambiare idea. -->
                            <template v-if="g.quanteDecise">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-sm text-xs font-medium text-foreground underline-offset-2 hover:underline"
                                    :aria-expanded="g.vediDecise ? 'true' : 'false'"
                                    data-gia-decise
                                    @click="vediDecise = { ...vediDecise, [g.nome]: !g.vediDecise }"
                                >
                                    Già decise: {{ g.quanteDecise }}
                                    <ChevronDown class="size-3.5 text-muted-foreground transition-transform" :class="{ 'rotate-180': g.vediDecise }" aria-hidden="true" />
                                </button>
                                <div v-if="g.vediDecise" class="mt-1.5 divide-y divide-border rounded-lg border border-border bg-muted/30" data-decise>
                                    <SaldiDaAssegnare v-if="g.nome === 'saldi-da-assegnare'" :saldi="saldiDaAssegnare.filter((s) => s.scelta)" @scegli="decidi" />
                                    <RigaDecisione
                                        v-for="c in g.decise"
                                        :key="c.chiave"
                                        :nome="c.nome"
                                        :perche="c.perche"
                                        :scelte="c.scelte"
                                        :decisa="c.decisa"
                                        :icona="c.icona"
                                        :tipo="c.tipo"
                                        @scegli="(v) => scegli(g.nome, c, v)"
                                    >
                                        <p v-if="c.nota" class="mt-0.5 text-xs text-muted-foreground">{{ c.nota }}</p>
                                    </RigaDecisione>
                                </div>
                            </template>
                        </CassettoImportazione>
                    </section>

                    <!-- Che cosa entra, una riga per cosa -->
                    <section v-if="sezioni.length || (nonNeiFile.length && !filtro)" :class="[RIQUADRO, 'divide-y divide-border']" data-testid="cosa-entra">
                        <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">Cosa entra</h2></div>
                        <CassettoImportazione
                            v-for="s in sezioni"
                            :key="s.nome"
                            :nome="s.nome"
                            :data-sezione="s.nome"
                            :stato="s.stato"
                            :titolo="s.titolo"
                            :conto="s.conto"
                            :badge="s.badge"
                            :tono="s.tono"
                            :aperto="aperto(s.nome)"
                            @apri="apriOChiudi(s.nome)"
                        >
                            <ChiPossiedeCosa v-if="s.nome === 'titolarita'" :titolarita="props.anteprima.titolarita" :unita="props.anteprima.unita.elenco" />
                            <template v-else-if="s.nome === 'tabelle'">
                                <ul class="divide-y divide-border rounded-lg border border-border">
                                    <li v-for="t in props.anteprima.tabelle" :key="t.nome" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3.5 py-2 text-[13px]">
                                        <span class="min-w-0 flex-1 font-medium break-words text-foreground">{{ t.nome }}</span>
                                        <span class="text-xs text-muted-foreground tabular-nums">{{ t.partecipanti }} unità · {{ t.somma }}</span>
                                        <BadgeElenco v-if="t.parziale" tono="neutro">parziale</BadgeElenco>
                                        <BadgeElenco v-if="t.parti_uguali" tono="neutro">parti uguali</BadgeElenco>
                                    </li>
                                </ul>
                                <p v-if="props.anteprima.tabelle.some((t) => t.parziale || t.parti_uguali)" class="mt-2 text-xs text-muted-foreground">
                                    «Parziale» e «parti uguali» sono modi normali di ripartire, non errori.
                                </p>
                            </template>
                            <SaldiDiApertura v-else-if="props.anteprima.saldi" :saldi="props.anteprima.saldi" :motivi="motiviDelFile" :senza-possibile="props.senza_saldi.possibile" />
                        </CassettoImportazione>

                        <div v-if="nonNeiFile.length && !filtro" class="flex items-center gap-3 px-4 py-3 md:px-5" data-testid="non-nei-file">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"><Minus class="size-4" aria-hidden="true" /></span>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-[13px] font-semibold text-muted-foreground">Non nei file</h3>
                                <p class="mt-0.5 text-xs leading-snug text-muted-foreground">{{ nonNeiFile.join(', ') }}</p>
                            </div>
                        </div>
                    </section>

                    <p v-if="filtro && !gruppi.length && !sezioni.length" :class="[RIQUADRO, 'px-4 py-6 text-center text-[13px] text-muted-foreground']" data-testid="niente">
                        {{ filtro === 'da-decidere' ? 'Niente da decidere.' : 'Nei tuoi file non c\'è.' }}
                    </p>
                </div>

                <div v-if="props.anteprima.condominio || saldiADestra" class="min-w-0 space-y-5">
                    <!-- Dove entra: è qui che si controlla di stare importando il condominio giusto. -->
                    <section v-if="props.anteprima.condominio" :class="RIQUADRO" data-testid="dove-entra">
                        <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">Dove entra</h2></div>
                        <div class="flex items-start gap-2.5 border-t border-border px-4 py-2.5 md:px-5">
                            <Building2 class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <div class="min-w-0">
                                <p class="text-[13px] font-medium break-words text-foreground">{{ props.anteprima.condominio.nome }}</p>
                                <p v-if="props.anteprima.condominio.indirizzo" class="text-xs break-words text-muted-foreground">{{ props.anteprima.condominio.indirizzo }}</p>
                            </div>
                        </div>
                        <div v-if="props.anteprima.condominio.esercizio" class="flex items-start gap-2.5 border-t border-border px-4 py-2.5 md:px-5">
                            <CalendarDays class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <div class="min-w-0">
                                <p class="text-[13px] font-medium break-words text-foreground" data-testid="nome-esercizio">{{ nomeEsercizio }}</p>
                                <p class="text-xs text-muted-foreground tabular-nums" data-testid="date-esercizio">
                                    dal {{ props.anteprima.condominio.esercizio.dal }} al {{ props.anteprima.condominio.esercizio.al }}{{ nonSolare ? ', non solare' : '' }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <section v-if="props.anteprima.saldi && saldiADestra" :class="RIQUADRO" data-testid="saldi">
                        <div :class="TESTA_RIQUADRO">
                            <h2 class="text-sm font-semibold text-foreground">Saldi di apertura</h2>
                            <BadgeElenco :tono="badgeSaldi.tono">{{ badgeSaldi.testo }}</BadgeElenco>
                        </div>
                        <div class="border-t border-border px-4 py-3 md:px-5">
                            <SaldiDiApertura :saldi="props.anteprima.saldi" :motivi="motiviDelFile" :senza-possibile="props.senza_saldi.possibile" />
                        </div>
                    </section>
                </div>
            </div>

            <!--
                Coda 646, decisione 707 (4): dopo la conferma resteranno aperti due esercizi. Un avviso giallo che non blocca, sopra il
                pulsante: dove vanno incassi, pagamenti e saldi da qui in poi, e dove vanno le rate.
            -->
            <div
                v-if="props.esercizi_aperti"
                class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] leading-snug text-amber-900 md:px-5 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                data-esercizi-aperti
            >
                <AlertTriangle class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                <p class="min-w-0 break-words"><strong class="font-semibold">{{ props.esercizi_aperti.titolo }}</strong> {{ props.esercizi_aperti.testo }}</p>
            </div>

            <BarraImportazione>
                <div class="flex min-w-0 flex-1 items-center gap-3 text-xs leading-snug" data-piede>
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40"><component :is="barra.icona" class="size-4" :class="barra.tinta" aria-hidden="true" /></span>
                    <div class="min-w-0 flex-1 space-y-0.5 text-muted-foreground">
                        <p class="text-[13px] font-semibold break-words text-foreground" role="status" data-titolo-barra>{{ barra.titolo }}</p>
                        <p v-if="barra.sotto">{{ barra.sotto }}</p>
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 tabular-nums">
                            <template v-if="restano">
                                <span class="inline-flex items-center gap-2 whitespace-nowrap" data-decise-su>
                                    <span class="h-1.5 w-24 shrink-0 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                                        <span class="block h-full rounded-full bg-neutral-950 transition-all dark:bg-white" :style="{ width: ((tutte - restano) / tutte) * 100 + '%' }" />
                                    </span>
                                    {{ tutte - restano }} {{ tutte - restano === 1 ? 'decisa' : 'decise' }} su {{ tutte }}
                                </span>
                                <span class="hidden lg:inline" aria-hidden="true">·</span>
                            </template>
                            <span>Niente è ancora entrato in archivio.</span>
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <Link v-if="motiviDelFile.length" :href="route('import.index')" :class="PULSANTE_CHIARO">Ricarica i file</Link>
                    <Link v-else :href="route('import.verifica', props.lotto.uuid)" :class="PULSANTE_CHIARO">Indietro</Link>
                    <button
                        v-if="props.senza_saldi.possibile"
                        type="button"
                        :class="PULSANTE_CHIARO"
                        :disabled="!puoSenzaSaldi || fermo"
                        data-azione="importa-senza-saldi"
                        @click="finestra = true"
                    >
                        Importa senza i saldi
                    </button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="!puoConfermare || fermo" data-azione="importa" @click="conferma(false)">Importa</button>
                </div>
            </BarraImportazione>
        </div>

        <!-- «Importa senza i saldi» (decisione 707 (2)): prima di farlo si legge che cosa non entra, e chi scrive i saldi dopo. -->
        <ConfirmDialog v-model="finestra" title="Importare senza i saldi?" confirm-text="Importa senza i saldi" @confirm="conferma(true)">
            <span class="block text-foreground">Entra tutto il resto. Non entrano:</span>
            <span v-for="n in props.senza_saldi.non_entra" :key="n.cosa" class="mt-1 block text-foreground" data-non-entra>• {{ n.cosa }}: {{ n.dettaglio }}</span>
            <span class="mt-2 block">I saldi li scrivi tu, dopo, dalla pagina «Saldi iniziali» del condominio, prima di emettere il primo piano rate.</span>
        </ConfirmDialog>

        <ImportGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
