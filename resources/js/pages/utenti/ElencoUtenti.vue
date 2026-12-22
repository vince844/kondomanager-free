<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco degli utenti nella grafica nuova (decisioni 949 e 950): le tre card dei numeri, la barra con la ricerca, i
 * ruoli, «Filtri» e l'ordine, le card degli utenti e la paginazione, come l'elenco dei fornitori.
 *
 * Tutto lavora sul server, come prima: la ricerca per nome (`name`), i ruoli (`roles[]`), lo stato (`stato[]`), la
 * verifica (`verifica[]`) e i giorni della registrazione (`dal`, `al`), l'ordine (`sort`, `direction`), la pagina e le righe per pagina passano da
 * `useTabellaServer`, che riparte da ciò che c'è nell'indirizzo e cambia solo ciò che si tocca.
 *
 * ## Le card dei numeri (Coda 398)
 *
 * Contano l'archivio intero (`stats`), non le righe filtrate. Un clic **sostituisce** i filtri con quello della card:
 * «Email da verificare» chiede i non verificati, «Sospesi» lo stato sospeso, «Tutti» toglie ogni filtro; le righe per
 * pagina e l'ordine restano, e si torna alla prima pagina. La card accesa è quella che corrisponde ai filtri che il
 * server ha applicato.
 *
 * ## La barra segue il server
 *
 * I filtri mostrati nella barra si riallineano a quelli che il server rimanda dopo ogni richiesta (`filters`): dopo
 * il clic su una card il nome cercato prima sparisce, perché la card l'ha tolto. La ricerca scritta mentre una
 * richiesta è in corso non si perde: si riallinea solo se il server ha cambiato il nome per altre vie.
 *
 * ## Le azioni in blocco (decisione 952)
 *
 * La casella su ogni card e «Seleziona tutti» accanto alla ricerca, come negli altri elenchi dello studio: con qualcosa
 * di scelto la barra delle azioni prende il posto dei filtri. «Sospendi» e «Invia l'accesso» chiedono conferma, con il
 * numero di chi la riceve; «Riattiva» no, come nella card. Il server dice quanti sì e quanti no.
 *
 * Col portale dei condòmini spento (`portale`, da `PortaleCondomini::perLaPagina()`) l'email del primo accesso parte solo a
 * chi ha il pannello (`UtentiInBloccoController::accesso`): la conferma conta solo loro e dice prima, con le parole della
 * risposta del server, perché gli altri restano fuori. Se non parte a nessuno, il pulsante della conferma è spento e c'è
 * «Chiudi» (D4 della tappa 16 della 1.13.0-beta.5).
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { Check, ChevronDown, Search, UserPlus, Users, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FiltroDalAl from '@/components/FiltroDalAl.vue';
import MenuFiltriAGruppi, { type GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import AzioniInBloccoUtenti from '@/components/utenti/AzioniInBloccoUtenti.vue';
import CardUtente, { type UtenteElenco } from '@/components/utenti/CardUtente.vue';
import FinestraPermessi from '@/components/utenti/FinestraPermessi.vue';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import UtentiLayout from '@/layouts/utenti/Layout.vue';
import { giornoItaliano } from '@/lib/giorno';
import { accessoColPortaleSpento, haPannello, utentiPerAzione } from '@/lib/utenti/utentiInBlocco';
import type { Flash } from '@/types/flash';
import type { StatisticheUtenti } from '@/types/users';

type Elenco = string | string[] | null | undefined;

const props = withDefaults(
    defineProps<{
        users: UtenteElenco[];
        meta: MetaPaginazioneElenco;
        stats: StatisticheUtenti;
        filters?: { name?: string | null; roles?: Elenco; stato?: Elenco; verifica?: Elenco; dal?: string | null; al?: string | null };
        ruoliDisponibili?: Array<{ value: string; label: string }>;
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        /** Il portale dei condòmini: spento, «Invia l'accesso» parte solo a chi ha il pannello. */
        portale?: StatoDelPortale | null;
    }>(),
    { filters: () => ({}), ruoliDisponibili: () => [], sort: null, direction: null, portale: null },
);

const { hasPermission } = usePermission();
const puoCreare = computed(() => hasPermission([Permission.CREATE_USERS]));

// Filtri, pagine e ordinamento chiedono al server solo l'elenco e i numeri delle card: il resto della pagina non cambia (12/12/2026).
const SOLO_ELENCO = ['users', 'meta', 'filters', 'sort', 'direction', 'stats'];
const { inCorso, caricamentoVisibile, vai, filtra, suPaginazione, filtroMostrato, precaricaFiltro } = useTabellaServer(() => route('utenti.index'), {
    only: SOLO_ELENCO,
});

function comeElenco(grezzo: Elenco): string[] {
    if (Array.isArray(grezzo)) return grezzo.map((v) => String(v)).filter(Boolean);
    if (grezzo !== null && grezzo !== undefined && String(grezzo) !== '') return [String(grezzo)];
    return [];
}

const filtriDelServer = computed(() => ({
    name: typeof props.filters?.name === 'string' ? props.filters.name.trim() : '',
    roles: comeElenco(props.filters?.roles),
    stato: comeElenco(props.filters?.stato),
    verifica: comeElenco(props.filters?.verifica),
    dal: props.filters?.dal ?? '',
    al: props.filters?.al ?? '',
}));

// ── Le tre card dei numeri ───────────────────────────────────────────────────────────────────────────────────────
type ChiaveCard = 'tutti' | 'da_verificare' | 'sospesi';

const solo = (elenco: string[], valore: string) => elenco.length === 1 && elenco[0] === valore;

/** I filtri che accendono le card: quelli appena chiesti finché il server non risponde, così la card si accende al clic. */
const filtriMostrati = computed(() => ({
    name: String(filtroMostrato('name', filtriDelServer.value.name) ?? '').trim(),
    roles: comeElenco(filtroMostrato('roles', filtriDelServer.value.roles) as Elenco),
    stato: comeElenco(filtroMostrato('stato', filtriDelServer.value.stato) as Elenco),
    verifica: comeElenco(filtroMostrato('verifica', filtriDelServer.value.verifica) as Elenco),
    dal: String(filtroMostrato('dal', filtriDelServer.value.dal) ?? ''),
    al: String(filtroMostrato('al', filtriDelServer.value.al) ?? ''),
}));

const cardAttiva = computed<ChiaveCard | null>(() => {
    const { name, roles, stato, verifica, dal, al } = filtriMostrati.value;
    const nessunAltro = name === '' && roles.length === 0 && dal === '' && al === '';

    if (nessunAltro && stato.length === 0 && verifica.length === 0) return 'tutti';
    if (nessunAltro && stato.length === 0 && solo(verifica, 'non_verificato')) return 'da_verificare';
    if (nessunAltro && verifica.length === 0 && solo(stato, 'sospeso')) return 'sospesi';

    return null;
});

const cardRiepilogo = computed(() => [
    { chiave: 'tutti' as const, etichetta: 'Tutti', pallino: 'bg-foreground', numero: props.stats?.totale ?? 0, predefinita: true },
    { chiave: 'da_verificare' as const, etichetta: 'Email da verificare', pallino: 'bg-amber-500', numero: props.stats?.da_verificare ?? 0, predefinita: false },
    { chiave: 'sospesi' as const, etichetta: 'Sospesi', pallino: 'bg-red-500', numero: props.stats?.sospesi ?? 0, predefinita: false },
]);

const FILTRI_DELLA_CARD: Record<ChiaveCard, { stato: string[] | null; verifica: string[] | null }> = {
    tutti: { stato: null, verifica: null },
    da_verificare: { stato: null, verifica: ['non_verificato'] },
    sospesi: { stato: ['sospeso'], verifica: null },
};

/** La card che un clic accende: la stessa card accesa torna a «Tutti». */
const cardDopo = (chiave: ChiaveCard): ChiaveCard => (cardAttiva.value === chiave ? 'tutti' : chiave);
const filtriDellaCard = (chiave: ChiaveCard) => ({ name: null, roles: null, dal: null, al: null, ...FILTRI_DELLA_CARD[chiave] });

function scegliCard(chiave: ChiaveCard): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    filtra(filtriDellaCard(prossima));
}

/** Passando sopra una card (o toccandola) la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaCard(chiave: ChiaveCard): void {
    const prossima = cardDopo(chiave);
    if (prossima === cardAttiva.value) return;
    precaricaFiltro(filtriDellaCard(prossima));
}

// ── Ricerca per nome ─────────────────────────────────────────────────────────────────────────────────────────────
const ricerca = ref(filtriDelServer.value.name);
const ultimaRicercaInviata = ref(filtriDelServer.value.name);

watchDebounced(
    ricerca,
    (nuovo) => {
        const pulito = nuovo.trim();
        if (pulito === ultimaRicercaInviata.value) return;
        ultimaRicercaInviata.value = pulito;
        filtra({ name: pulito || null });
    },
    { debounce: 300 },
);

function azzeraRicerca(): void {
    ricerca.value = '';
    if (ultimaRicercaInviata.value !== '') {
        ultimaRicercaInviata.value = '';
        filtra({ name: null });
    }
}

// ── I ruoli ──────────────────────────────────────────────────────────────────────────────────────────────────────
const ruoliScelti = ref<string[]>(filtriDelServer.value.roles);
const filtroRuoliAperto = ref(false);

const etichettaRuoli = computed(() => {
    if (ruoliScelti.value.length === 0) return 'Tutti i ruoli';
    if (ruoliScelti.value.length === 1) return nomeRuolo(ruoliScelti.value[0]);
    return `${ruoliScelti.value.length} ruoli`;
});

function nomeRuolo(valore: string): string {
    return props.ruoliDisponibili.find((r) => r.value === valore)?.label ?? valore;
}

function alternaRuolo(valore: string): void {
    ruoliScelti.value = ruoliScelti.value.includes(valore) ? ruoliScelti.value.filter((r) => r !== valore) : [...ruoliScelti.value, valore];
    filtra({ roles: ruoliScelti.value.length > 0 ? ruoliScelti.value : null });
}

// ── «Filtri»: lo stato e la verifica ─────────────────────────────────────────────────────────────────────────────
const gruppiFiltri: GruppoFiltri[] = [
    {
        chiave: 'stato',
        titolo: 'Stato',
        voci: [
            { valore: 'stato:attivo', etichetta: 'Attivi' },
            { valore: 'stato:sospeso', etichetta: 'Sospesi' },
        ],
    },
    {
        chiave: 'verifica',
        titolo: 'Email',
        voci: [
            { valore: 'verifica:verificato', etichetta: 'Verificata' },
            { valore: 'verifica:non_verificato', etichetta: 'Da verificare' },
        ],
    },
];

const vociDaiFiltri = (stato: string[], verifica: string[]) => [...stato.map((v) => `stato:${v}`), ...verifica.map((v) => `verifica:${v}`)];

const vociScelte = ref<string[]>(vociDaiFiltri(filtriDelServer.value.stato, filtriDelServer.value.verifica));

const valoriDel = (voci: string[], gruppo: string) => voci.filter((v) => v.startsWith(`${gruppo}:`)).map((v) => v.slice(gruppo.length + 1));

function cambiaFiltri(voci: string[]): void {
    vociScelte.value = voci;
    const stato = valoriDel(voci, 'stato');
    const verifica = valoriDel(voci, 'verifica');
    filtra({ stato: stato.length > 0 ? stato : null, verifica: verifica.length > 0 ? verifica : null });
}

function etichettaVoce(valore: string): string {
    for (const gruppo of gruppiFiltri) {
        const voce = gruppo.voci.find((v) => v.valore === valore);
        if (voce) return `${gruppo.titolo}: ${voce.etichetta.toLowerCase()}`;
    }
    return valore;
}

function togliVoce(valore: string): void {
    cambiaFiltri(vociScelte.value.filter((v) => v !== valore));
}

// ── In fondo a «Filtri»: i giorni della registrazione, compresi tutti e due ────────────────────────────────────────────
const giorni = ref({ dal: filtriDelServer.value.dal, al: filtriDelServer.value.al });
const giorniAccesi = computed(() => (['dal', 'al'] as const).filter((quale) => giorni.value[quale] !== ''));

function cambiaGiorni(date: { dal: string; al: string }): void {
    giorni.value = date;
    filtra({ dal: date.dal || null, al: date.al || null });
}

const etichettaGiorno = (quale: 'dal' | 'al') => `Registrazione: ${quale} ${giornoItaliano(giorni.value[quale])}`;

// ── La barra si riallinea a ciò che il server ha applicato ──────────────────────────────────────────────────────
watch(filtriDelServer, (filtri) => {
    ruoliScelti.value = filtri.roles;
    vociScelte.value = vociDaiFiltri(filtri.stato, filtri.verifica);
    giorni.value = { dal: filtri.dal, al: filtri.al };
    if (filtri.name !== ultimaRicercaInviata.value) {
        ultimaRicercaInviata.value = filtri.name;
        ricerca.value = filtri.name;
    }
});

// ── Etichette, azzera, ordine, paginazione ───────────────────────────────────────────────────────────────────────
const haChip = computed(() => ruoliScelti.value.length > 0 || vociScelte.value.length > 0 || giorniAccesi.value.length > 0);
const haFiltriAttivi = computed(() => haChip.value || ricerca.value.trim() !== '');

function azzeraTuttiIFiltri(): void {
    ricerca.value = '';
    ultimaRicercaInviata.value = '';
    ruoliScelti.value = [];
    vociScelte.value = [];
    giorni.value = { dal: '', al: '' };
    filtra({ name: null, roles: null, stato: null, verifica: null, dal: null, al: null });
}

const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'name:asc', label: 'Nome (A–Z)' },
    { value: 'name:desc', label: 'Nome (Z–A)' },
    { value: 'last_login_at:desc', label: 'Ultimo accesso, il più recente' },
    { value: 'last_login_at:asc', label: 'Ultimo accesso, il più vecchio' },
    { value: 'created_at:desc', label: 'Registrazione, la più recente' },
    { value: 'created_at:asc', label: 'Registrazione, la più vecchia' },
    { value: 'anagrafica:asc', label: 'Anagrafica (A–Z)' },
    { value: 'suspended_at:desc', label: 'Prima i sospesi' },
];

const ordineCorrente = computed(() => {
    const valore = props.sort ? `${props.sort}:${props.direction === 'desc' ? 'desc' : 'asc'}` : 'name:asc';
    return opzioniOrdine.some((o) => o.value === valore) ? valore : 'name:asc';
});

function cambiaOrdine(valore: string | null): void {
    const [colonna, verso] = (valore ?? 'name:asc').split(':');
    vai({ sort: colonna || 'name', direction: verso === 'desc' ? 'desc' : 'asc', page: 1 });
}

function cambiaPagina(pagina: number): void {
    suPaginazione(pagina, props.meta.per_page, props.meta.per_page);
}

function cambiaRighe(righe: number): void {
    suPaginazione(1, righe, props.meta.per_page);
}

const etichettaConteggio = computed(() => {
    const totale = props.meta?.total ?? props.users.length;
    return totale === 1 ? '1 utente' : `${totale} utenti`;
});

// ── Permessi, invio dell'accesso, eliminazione ───────────────────────────────────────────────────────────────────
const finestraPermessiAperta = ref(false);
const utenteDeiPermessi = ref<UtenteElenco | null>(null);

function apriPermessi(utente: UtenteElenco): void {
    utenteDeiPermessi.value = utente;
    finestraPermessiAperta.value = true;
}

const ruoliDi = (utente: UtenteElenco | null) =>
    (utente?.roles ?? []).map((r) => {
        const nome = typeof r === 'string' ? r : r.name;
        return nome.charAt(0).toUpperCase() + nome.slice(1);
    });

const reinvito = useConfermaEliminazione<UtenteElenco>();
const eliminazione = useConfermaEliminazione<UtenteElenco>();

function confermaReinvito(): void {
    reinvito.conferma((utente) => {
        router.post(
            route('utenti.reinvite', { email: utente.email }),
            { email: utente.email },
            { preserveScroll: true, onFinish: () => reinvito.conclusa() },
        );
    });
}

function confermaEliminazione(): void {
    eliminazione.conferma((utente) => {
        router.delete(route('utenti.destroy', utente.id), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

// ── Le azioni in blocco (decisione 952) ──────────────────────────────────────────────────────────────────────────────
// Ricaricano l'elenco, le card dei numeri (i sospesi cambiano) e il messaggio; la selezione resta, per un'altra azione.
const PROPS_DOPO_AZIONE = ['users', 'stats', 'meta', 'flash'];

// Il messaggio dell'ultima azione si mostra qui, sopra l'elenco, e non in cima al layout delle schede.
const paginaInertia = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => paginaInertia.props.flash?.message);
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(() => props.users);

const urlEsporta = computed(() => route('utenti.esporta-in-blocco', { ids: scelti.value }));

const utenti = (n: number) => (n === 1 ? '1 utente' : `${n} utenti`);

// L'azione scelta e la finestra aperta sono due cose: il pulsante della conferma (`AlertDialogAction`) chiude la finestra
// **prima** di confermare, e quando chiuderla cancellava l'azione «Invia l'accesso» mandava «Sospendi» (04/12/2026,
// trovato alla prova degli inviti, decisione 994).
const confermaInBlocco = ref<'sospendi' | 'accesso' | null>(null);
const confermaInBloccoAperta = ref(false);

function chiediInBlocco(azione: 'sospendi' | 'accesso'): void {
    confermaInBlocco.value = azione;
    confermaInBloccoAperta.value = true;
}

const portaleSpento = computed(() => props.portale?.acceso === false);

/**
 * «Invia di nuovo l’accesso» dalla card col portale dei condòmini spento: a chi non ha il pannello l'invito non parte (`UserReinviteController`).
 * La finestra lo dice prima, con la riga del server, e non lo chiede, come «Invia l’accesso» in blocco e «Rinnova» (decisione 1551 (6), Coda 1160).
 */
const reinvitoSpento = computed(() => {
    const utente = reinvito.daEliminare.value;

    return portaleSpento.value && utente !== null && !haPannello(utente);
});
const accessoSpento = computed(() => accessoColPortaleSpento(scelte.value));

const quantiDaSospendere = computed(() => utentiPerAzione(scelte.value, 'sospendi').length);
// Col portale spento non si conta chi l'email non la riceve: parte solo a chi ha il pannello, come conta il server.
const quantiDaInvitare = computed(() =>
    portaleSpento.value ? accessoSpento.value.partono.length : utentiPerAzione(scelte.value, 'accesso').length,
);
/** Chi fra gli scelti resta fuori perché il portale è spento: non ha il pannello. A portale acceso nessuno. */
const fuoriPerIlPortale = computed(() => (portaleSpento.value ? accessoSpento.value.perIlPortale.length : 0));

/** Chi fra gli scelti resta fuori per le altre ragioni: già sospeso, già entrato, il proprio account o un account fuori portata. */
const restanoFuori = computed(() => {
    const dentro = confermaInBlocco.value === 'accesso' ? quantiDaInvitare.value + fuoriPerIlPortale.value : quantiDaSospendere.value;
    return scelte.value.length - dentro;
});

/**
 * La frase di chi resta fuori per il portale spento, con le parole della risposta del server (`users.in_blocco.portale_spento`).
 * Quando restano fuori tutti gli scelti, la frase del portale e basta.
 */
const frasePortaleSpento = computed(() => {
    const p = fuoriPerIlPortale.value;
    if (p === 0) return '';
    const perche = `portale dei condòmini è spento e l’invito ${p === 1 ? 'a un condòmino' : 'ai condòmini'} non parte. Per mandarlo accendi il portale in Impostazioni generali.`;
    if (p === scelte.value.length) return `Il ${perche}`;
    return `${p === 1 ? 'Uno dei selezionati resta fuori' : `${p} dei selezionati restano fuori`}: il ${perche}`;
});

const testoConferma = computed(() => {
    if (confermaInBlocco.value === 'accesso') {
        const n = quantiDaInvitare.value;
        const altri = restanoFuori.value;
        // Dopo la frase del portale, gli altri sono «un altro» e «altri N».
        const chiAltri =
            fuoriPerIlPortale.value > 0
                ? altri === 1 ? 'Un altro resta fuori' : `Altri ${altri} restano fuori`
                : altri === 1 ? 'Uno dei selezionati resta fuori' : `${altri} dei selezionati restano fuori`;
        const frasi = [
            n > 0 ? `${n === 1 ? 'Riceve' : 'Ricevono'} l’email del primo accesso, con il link per scegliere la password: vale tre giorni.` : '',
            frasePortaleSpento.value,
            altri > 0 ? `${chiAltri}: chi è già entrato riceve l’accesso dalla sua card.` : '',
        ];

        return {
            // Se col portale spento non parte a nessuno, la finestra non lo chiede: lo dice, e la conferma resta spenta.
            titolo: n > 0 ? `Inviare l’accesso a ${utenti(n)}?` : 'L’email del primo accesso non parte',
            descrizione: frasi.filter(Boolean).join(' '),
            pulsante: n > 0 ? `Invia a ${utenti(n)}` : 'Invia',
            nessuno: n === 0,
        };
    }

    const n = quantiDaSospendere.value;
    return {
        titolo: `Sospendere ${utenti(n)}?`,
        descrizione:
            `Non ${n === 1 ? 'potrà' : 'potranno'} entrare finché non ${n === 1 ? 'lo riattivi' : 'li riattivi'}; i dati restano.` +
            (restanoFuori.value > 0
                ? restanoFuori.value === 1
                    ? ' Uno dei selezionati resta com’è: è già sospeso, è il tuo account, l’ultimo amministratore attivo o un account che non puoi gestire.'
                    : ` ${restanoFuori.value} dei selezionati restano come sono: già sospesi, il tuo account, l’ultimo amministratore attivo o account che non puoi gestire.`
                : ''),
        pulsante: `Sospendi ${utenti(n)}`,
        nessuno: false,
    };
});

function inviaInBlocco(rotta: string, allaFine?: () => void): void {
    invia(route(rotta), {}, { only: PROPS_DOPO_AZIONE, tag: 'utenti-elenco', allaFine });
}

function chiudiConferma(): void {
    confermaInBloccoAperta.value = false;
}

function confermaAzioneInBlocco(): void {
    const rotta = confermaInBlocco.value === 'accesso' ? 'utenti.accesso-in-blocco' : 'utenti.sospendi-in-blocco';
    inviaInBlocco(rotta, chiudiConferma);
}
</script>

<template>
    <Head :title="trans('users.header.list_users_head')" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <UtentiLayout titolo="Utenti">
            <template #azioni>
                <Link
                    v-if="puoCreare"
                    :href="route('utenti.create')"
                    data-azione="nuovo-utente"
                    class="inline-flex h-[30px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:flex-none dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                >
                    <UserPlus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Nuovo utente</span>
                </Link>
            </template>

            <!-- Le tre card dei numeri (Coda 398) -->
            <div data-card-riepilogo="utenti" role="group" aria-label="Filtri rapidi degli utenti" class="grid grid-cols-3 gap-2.5 sm:gap-3">
                <button
                    v-for="card in cardRiepilogo"
                    :key="card.chiave"
                    type="button"
                    :data-card="card.chiave"
                    :aria-pressed="cardAttiva === card.chiave ? 'true' : 'false'"
                    class="flex cursor-pointer items-start justify-between gap-2 rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 sm:px-4 sm:py-3"
                    :class="cardAttiva === card.chiave ? 'border-foreground ring-1 ring-foreground' : 'border-border'"
                    @click="scegliCard(card.chiave)"
                    @pointerenter="preparaCard(card.chiave)"
                    @focus="preparaCard(card.chiave)"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-xs leading-snug font-medium text-muted-foreground">
                            <span class="size-2 shrink-0 rounded-full" :class="card.pallino" aria-hidden="true" />
                            <span>{{ card.etichetta }}</span>
                        </div>
                        <div
                            class="mt-1 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                            :class="card.numero === 0 && !card.predefinita ? 'text-muted-foreground' : 'text-foreground'"
                            data-numero
                        >
                            {{ card.numero }}
                        </div>
                    </div>
                    <span
                        v-if="cardAttiva === card.chiave && !card.predefinita"
                        class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950"
                        aria-hidden="true"
                    >
                        <X class="size-3" />
                    </span>
                </button>
            </div>

            <!-- La barra: ricerca, ruoli, «Filtri», conteggio e ordine -->
            <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <!-- La selezione (decisione 952): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="users.length" @tutti="tutti" @nessuno="nessuno">
                    <AzioniInBloccoUtenti
                        :scelte="scelte"
                        :url-esporta="urlEsporta"
                        :in-corso="azioneInCorso"
                        @sospendi="chiediInBlocco('sospendi')"
                        @riattiva="inviaInBlocco('utenti.riattiva-in-blocco')"
                        @accesso="chiediInBlocco('accesso')"
                    />
                </BarraSceltaElenco>
                <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                            <CasellaTuttiElenco :scelti="scelti.length" :righe="users.length" @tutti="tutti" @nessuno="nessuno" />
                            <div class="relative min-w-0 flex-1">
                                <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                                <input
                                    v-model="ricerca"
                                    type="text"
                                    autocomplete="off"
                                    data-campo="cerca-utenti"
                                    placeholder="Cerca per nome…"
                                    aria-label="Cerca gli utenti per nome"
                                    class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <button
                                    v-if="ricerca"
                                    type="button"
                                    data-azione="azzera-ricerca"
                                    title="Azzera ricerca"
                                    aria-label="Azzera ricerca"
                                    class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    @click="azzeraRicerca"
                                >
                                    <X class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <!-- «Tutti i ruoli» -->
                        <Popover v-model:open="filtroRuoliAperto">
                            <PopoverTrigger as-child>
                                <button
                                    type="button"
                                    data-filtro-ruoli
                                    aria-label="Filtra per ruolo"
                                    :aria-expanded="filtroRuoliAperto ? 'true' : 'false'"
                                    class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[170px]"
                                    :class="filtroRuoliAperto ? 'border-foreground' : 'border-border hover:border-border/80'"
                                >
                                    <span
                                        class="min-w-0 truncate"
                                        :class="ruoliScelti.length > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                                    >
                                        {{ etichettaRuoli }}
                                    </span>
                                    <ChevronDown
                                        class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                                        :class="filtroRuoliAperto ? 'rotate-180' : ''"
                                        aria-hidden="true"
                                    />
                                </button>
                            </PopoverTrigger>
                            <PopoverContent align="start" class="w-64 p-0">
                                <div class="max-h-56 overflow-y-auto p-1">
                                    <p v-if="ruoliDisponibili.length === 0" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
                                        Nessun ruolo.
                                    </p>
                                    <button
                                        v-for="ruolo in ruoliDisponibili"
                                        :key="ruolo.value"
                                        type="button"
                                        :data-opzione-ruolo="ruolo.value"
                                        class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                        @click="alternaRuolo(ruolo.value)"
                                    >
                                        <span
                                            class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                                            :class="
                                                ruoliScelti.includes(ruolo.value)
                                                    ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                                    : 'border-border bg-card'
                                            "
                                        >
                                            <Check v-if="ruoliScelti.includes(ruolo.value)" class="size-3" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-foreground">{{ ruolo.label }}</span>
                                    </button>
                                </div>
                            </PopoverContent>
                        </Popover>

                        <MenuFiltriAGruppi
                            :gruppi="gruppiFiltri"
                            :model-value="vociScelte"
                            :altri-accesi="giorniAccesi.length"
                            aria-label="Altri filtri degli utenti"
                            @update:model-value="cambiaFiltri"
                            @pulisci="cambiaGiorni({ dal: '', al: '' })"
                        >
                            <template #dopo>
                                <FiltroDalAl titolo="Data di registrazione" :dal="giorni.dal" :al="giorni.al" @date="cambiaGiorni" />
                            </template>
                        </MenuFiltriAGruppi>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                        <span data-conteggio-utenti class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                        <div class="w-[215px] max-w-full shrink-0">
                            <MenuFiltroSelect
                                :model-value="ordineCorrente"
                                :options="opzioniOrdine"
                                placeholder="Ordina elenco"
                                aria-label="Ordina l'elenco degli utenti"
                                :searchable="false"
                                :clearable="false"
                                compatto
                                @update:model-value="cambiaOrdine"
                            />
                        </div>
                    </div>
                </div>

                <!-- Le etichette dei filtri accesi -->
                <div v-if="haChip" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
                    <BadgeElenco
                        v-for="valore in ruoliScelti"
                        :key="`ruolo-${valore}`"
                        :data-chip-ruolo="valore"
                        class="border-border bg-muted/60 text-foreground"
                    >
                        <span>{{ nomeRuolo(valore) }}</span>
                        <button
                            type="button"
                            class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                            :aria-label="`Togli filtro ${nomeRuolo(valore)}`"
                            @click="alternaRuolo(valore)"
                        >
                            <X class="size-3" aria-hidden="true" />
                        </button>
                    </BadgeElenco>
                    <BadgeElenco
                        v-for="voce in vociScelte"
                        :key="`filtro-${voce}`"
                        :data-chip-voce="voce"
                        class="border-border bg-muted/60 text-foreground"
                    >
                        <span>{{ etichettaVoce(voce) }}</span>
                        <button
                            type="button"
                            class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                            :aria-label="`Togli filtro ${etichettaVoce(voce)}`"
                            @click="togliVoce(voce)"
                        >
                            <X class="size-3" aria-hidden="true" />
                        </button>
                    </BadgeElenco>
                    <BadgeElenco
                        v-for="quale in giorniAccesi"
                        :key="`giorno-${quale}`"
                        :data-chip-data="quale"
                        class="border-border bg-muted/60 text-foreground"
                    >
                        <span class="tabular-nums">{{ etichettaGiorno(quale) }}</span>
                        <button
                            type="button"
                            class="cursor-pointer rounded text-muted-foreground hover:text-foreground"
                            :aria-label="`Togli filtro ${etichettaGiorno(quale)}`"
                            @click="cambiaGiorni({ ...giorni, [quale]: '' })"
                        >
                            <X class="size-3" aria-hidden="true" />
                        </button>
                    </BadgeElenco>
                    <button
                        type="button"
                        data-azione="azzera-filtri"
                        class="cursor-pointer px-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                        @click="azzeraTuttiIFiltri"
                    >
                        Azzera filtri
                    </button>
                </div>
            </div>

            <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- Le card degli utenti, oppure lo stato vuoto; mentre il server risponde, l'icona del caricamento -->
            <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                <div v-if="users.length > 0" class="space-y-3">
                    <CardUtente
                        v-for="utente in users"
                        :key="utente.id"
                        :utente="utente"
                        sceglibile
                        :scelto="scelto(utente)"
                        @scegli="alterna"
                        @permessi="apriPermessi"
                        @reinvita="reinvito.chiedi"
                        @elimina="eliminazione.chiedi"
                    />
                </div>

                <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                    <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                        <Search v-if="haFiltriAttivi || cardAttiva !== 'tutti'" class="size-5" aria-hidden="true" />
                        <Users v-else class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-sm font-semibold text-foreground">
                        {{ haFiltriAttivi || cardAttiva !== 'tutti' ? 'Nessun utente con questi filtri' : 'Nessun utente ancora creato' }}
                    </h2>
                    <p v-if="haFiltriAttivi || cardAttiva !== 'tutti'" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                        Prova a cambiare il nome cercato oppure togli i filtri dalla barra qui sopra.
                    </p>
                    <p v-else-if="puoCreare" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                        Usa il pulsante «Nuovo utente» in alto per creare il primo.
                    </p>
                </div>
            </ElencoInCaricamento>

            <BarraPaginazioneElenco :meta="meta" aria-label="Paginazione degli utenti" @cambia-pagina="cambiaPagina" @cambia-righe="cambiaRighe" />
        </UtentiLayout>

        <FinestraPermessi
            v-model:open="finestraPermessiAperta"
            :titolo="utenteDeiPermessi ? `I permessi di ${utenteDeiPermessi.name}` : 'I permessi'"
            sottotitolo="Quelli del ruolo e quelli dati in più a questo utente."
            :permessi="utenteDeiPermessi?.permissions ?? []"
            :etichette="ruoliDi(utenteDeiPermessi)"
        />

        <ConfirmDialog
            :model-value="reinvito.confermaAperta.value"
            :title="reinvitoSpento ? `L’invito a ${reinvito.daEliminare.value?.name} non parte` : trans('users.dialogs.invite_user_title')"
            :description="reinvitoSpento ? (portale?.riga ?? '') : trans('users.dialogs.invite_user_description')"
            confirm-text="Invia"
            :cancel-text="reinvitoSpento ? 'Chiudi' : 'Annulla'"
            :loading="reinvito.inCorso.value"
            :disabled="reinvitoSpento"
            @update:model-value="reinvito.suCambioApertura"
            @confirm="confermaReinvito"
        />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.name}»?` : 'Eliminare l’utente?'"
            :description="trans('users.dialogs.delete_user_description')"
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <ConfirmDialog
            v-model="confermaInBloccoAperta"
            :title="testoConferma.titolo"
            :description="testoConferma.descrizione"
            :confirm-text="testoConferma.pulsante"
            :cancel-text="testoConferma.nessuno ? 'Chiudi' : 'Annulla'"
            :variant="confermaInBlocco === 'sospendi' ? 'destructive' : 'default'"
            :loading="azioneInCorso"
            :disabled="testoConferma.nessuno"
            @confirm="confermaAzioneInBlocco"
        />
    </AppLayout>
</template>
