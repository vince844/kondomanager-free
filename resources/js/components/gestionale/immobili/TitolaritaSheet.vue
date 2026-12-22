<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Chi ha avuto questa unità»: lo storico della titolarità come frasi (§6.5 di
 * `docs/pertinenze_vendita_locazione.md`, livello 2).
 *
 * Righe raggruppate per tipo di diritto — proprietà, usufrutto, locazione — e scritte come le
 * leggerebbe una visura catastale storica: «dal 3 marzo 2019 al 30 aprile 2026 · 7 anni». Le frasi
 * arrivano già composte dal server (`StoricoTitolarita`): qui non si formatta una data. Niente
 * colonna «attivo», niente id, niente `data_inizio` in intestazione: il dettaglio tecnico sta in un
 * accordion che si apre solo se richiesto.
 *
 * Il trigger è il pulsante `History` di `AnagraficheList.vue`, lo stesso di `BudgetHistoryPopover`.
 *
 * Tappa 7 della 1.12.0-beta.14 (decisione 705): i passaggi registrati insieme (più persone che escono con lo stesso atto) sono una scheda sola, con il badge
 * «2 passaggi insieme», le parti con le quote, una riga per persona con il suo conguaglio e il suo «Annulla il conguaglio»; il passaggio si annulla tutto insieme,
 * con una finestra e un motivo solo («Annulla i passaggi»). Il server manda `insieme.passaggi` (§1.9 di `tappa7_progetto.md`); un passaggio da solo resta com'era.
 */
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from '@/components/ui/accordion';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import BadgeRuolo from '@/components/gestionale/immobili/BadgeRuolo.vue';
import FraseConImporti from '@/components/gestionale/immobili/FraseConImporti.vue';
import { History, FileSignature, ShieldCheck, Scale, LoaderCircle, Landmark, X } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import type { StoricoTitolaritaDati, RigaStorico, PassaggioRegistrato, PassaggioDellInsieme } from '@/types/gestionale/passaggi';
import { sommaQuoteCentesimi } from '@/types/gestionale/passaggi';
import { percentuale } from '@/lib/gestionale/passaggi/percentuale';
import { etichettaRuolo } from '@/lib/gestionale/ruoli-immobile';
import type { Flash } from '@/types/flash';

const props = defineProps<{
  open: boolean;
  storico: StoricoTitolaritaDati;
  unita: string;
  /** Per la rotta della copia autentica (S6): senza, la sezione dei passaggi è in sola lettura. */
  condominioId?: number;
  immobileId?: number;
  /** In sola lettura: la scheda «Anagrafiche» dell'unità, dove i passaggi si annullano. */
  urlAnagrafiche?: string;
}>();
defineEmits(['update:open']);

/**
 * Coda 1247: l'esito di ciò che si fa dal cassetto si legge nel cassetto. Il messaggio della pagina gli sta dietro, e un successo si chiude da solo dopo sei
 * secondi: annullato un passaggio non si vedeva niente. Resta finché non lo si chiude, o finché non si riapre il cassetto.
 */
const esito = ref<Flash | null>(null);
function mostraEsito(pagina: unknown) {
  esito.value = (pagina as { props?: { flash?: { message?: Flash | null } } } | undefined)?.props?.flash?.message ?? null;
}
watch(() => props.open, () => { esito.value = null; });
const COLORI_ESITO: Record<Flash['type'], string> = {
  success: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
  warning: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200',
  error: 'border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-200',
  info: 'border-slate-200 bg-slate-50 text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
};

const { generateRoute } = usePermission();

// --- Passaggi registrati (S6, voce 7) ---------------------------------------------------------------
const passaggi = computed<PassaggioRegistrato[]>(() => props.storico.subentri ?? []);

const TITOLI_PASSAGGIO: Record<string, string> = {
  vendita: 'Vendita o donazione',
  inizio_locazione: 'Inizio locazione',
  fine_locazione: 'Fine locazione',
  usufrutto: 'Usufrutto',
  successione: 'Successione',
};

/**
 * Il nome del passaggio, per la sezione dei passaggi e per le righe che ha toccato (testi T7 della beta.38). La riserva
 * dice anche la donazione, come il tipo di base: la donazione della nuda proprietà è il caso più frequente (testi T8).
 */
function titoloPassaggio(p: Pick<PassaggioRegistrato, 'tipo_passaggio' | 'sottotipo'> & { accrescimento?: boolean }): string {
  if (p.tipo_passaggio === 'vendita' && p.sottotipo === 'riserva_usufrutto') return 'Vendita o donazione con riserva d\'usufrutto';
  // 1.11.0-beta.44: il legato e l'accrescimento si dicono per esteso.
  if (p.tipo_passaggio === 'successione') return p.sottotipo === 'legato' ? 'Successione per legato' : 'Successione';
  if (p.tipo_passaggio === 'usufrutto' && p.sottotipo === 'estinzione' && p.accrescimento) return 'Usufrutto · estinzione con accrescimento';
  const base = TITOLI_PASSAGGIO[p.tipo_passaggio] ?? p.tipo_passaggio;
  return p.sottotipo ? `${base} · ${p.sottotipo}` : base;
}

function partiPassaggio(p: PassaggioRegistrato): string {
  // Un insieme: tutte le persone che escono con la loro quota, e chi entra con la quota che ha dopo l'atto (`quota_entrante`, rilievo 3 dello scettico della
  // tappa 7: il terzo fratello che aveva già il 33,33 % ha il 100 %, non la somma delle parti); la somma solo se il server non la manda.
  if (p.insieme?.passaggi.length) {
    const uscenti = p.insieme.passaggi.map((q) => `${q.uscente ?? 'chi esce'} (${percentuale(q.quota)})`);
    const elenco = uscenti.length <= 1 ? uscenti.join('') : `${uscenti.slice(0, -1).join(', ')} e ${uscenti[uscenti.length - 1]}`;
    const quotaEntrante = p.insieme.quota_entrante ?? sommaQuoteCentesimi(p.insieme.passaggi.map((q) => q.quota)) / 100;

    return p.entrante ? `${elenco} → ${p.entrante} (${percentuale(quotaEntrante)})` : elenco;
  }
  if (p.uscente && p.entrante) return `${p.uscente} → ${p.entrante}`;
  return p.uscente ?? p.entrante ?? '';
}

/** Il conguaglio di una persona dentro un insieme, in una frase: «Conguaglio di Cecilia Angeli: € 20,49 a suo credito, a debito di Luca Toscani». */
function fraseConguaglioDi(p: PassaggioRegistrato, q: PassaggioDellInsieme): string {
  const c = q.conguaglio;
  const nome = q.uscente ?? 'chi esce';
  const entra = p.entrante ?? 'chi entra';
  if (c.stato === 'proposto') return `Conguaglio di ${nome}: ${c.importo_formattato} ${c.importo < 0 ? `a suo debito, a credito di ${entra}` : `a suo credito, a debito di ${entra}`}`;
  if (c.stato === 'rinunciato') return `Conguaglio di ${nome}: regolato fra le parti${c.nota ? ` («${c.nota}»)` : ''}`;
  if (c.stato === 'non_scritto') return `Conguaglio di ${nome}: nessuna riga in saldi, la posizione resta com'era${c.nota ? ` («${c.nota}»)` : ''}`;
  if (c.stato === 'annullato') return `Conguaglio di ${nome}: annullato${c.annullato_il ? ` il ${c.annullato_il}` : ''}${c.nota_annullamento ? ` («${c.nota_annullamento}»)` : ''}`;

  return `Nessun conguaglio per ${nome}`;
}

/** Il comando «Annulla il conguaglio» di una persona: solo se le righe ci sono e nessun piano le ha assorbite. */
const puoAnnullareIlConguaglio = (q: PassaggioDellInsieme) => q.conguaglio.stato === 'proposto' && !q.conguaglio.applicato && q.conguaglio.annullabile !== false && !!props.condominioId && !!props.immobileId;

const CONGUAGLIO: Record<PassaggioRegistrato['conguaglio']['stato'], string> = {
  proposto: 'Conguaglio scritto nei saldi',
  rinunciato: 'Conguaglio: l\'amministratore ha rinunciato',
  // Decisione 72 (1.11.0-beta.48): nella successione il conguaglio si sceglie, e «non scritto» non dichiara un accordo.
  non_scritto: 'Conguaglio non scritto',
  annullato: 'Conguaglio annullato',
  nessuno: 'Nessun conguaglio',
};

// Annullare il conguaglio (S6, voce 8): le sue righe insieme, con una nota che resta sul passaggio.
const annullaAperto = ref<number | null>(null);
const formAnnulla = useForm({ nota_annullamento_conguaglio: '' });

function annullaConguaglio(p: { id: number }) {
  if (!props.condominioId || !props.immobileId) return;
  formAnnulla.delete(
    route(generateRoute('gestionale.immobili.passaggi.annulla-conguaglio'), { condominio: props.condominioId, immobile: props.immobileId, subentro: p.id }),
    { preserveScroll: true, onSuccess: (pagina) => { annullaAperto.value = null; formAnnulla.reset(); mostraEsito(pagina); } },
  );
}

// Annullare il passaggio (1.11.0-beta.37, decisione 27): l'ultimo dell'unità, a rate intatte, con una nota che resta
// nello storico. Il server dice se si può e perché no (`annullabile`): qui non si ricalcola niente. Se non si può, il
// perché si legge con un clic, invece di un comando che sparisce senza spiegazioni (lezione della beta.35).
const annullaPassaggioAperto = ref<number | null>(null);
const motivoAperto = ref<number | null>(null);
const formAnnullaPassaggio = useForm({ nota_annullamento: '' });
// L'insieme si annulla tutto insieme, in una finestra, con un motivo solo: la richiesta è quella di sempre, con l'id del primo passaggio.
const insiemeDaAnnullare = ref<PassaggioRegistrato | null>(null);
function apriAnnullaInsieme(p: PassaggioRegistrato) {
  formAnnullaPassaggio.reset();
  formAnnullaPassaggio.clearErrors();
  insiemeDaAnnullare.value = p;
}
function annullaInsieme() {
  const p = insiemeDaAnnullare.value;
  if (!p) return;
  annullaPassaggio(p, () => { insiemeDaAnnullare.value = null; });
}

function annullaPassaggio(p: PassaggioRegistrato, dopoIlSuccesso?: () => void) {
  if (!props.condominioId || !props.immobileId) return;
  formAnnullaPassaggio.delete(
    route(generateRoute('gestionale.immobili.passaggi.annulla'), { condominio: props.condominioId, immobile: props.immobileId, subentro: p.id }),
    {
      preserveScroll: true,
      onSuccess: (pagina) => { annullaPassaggioAperto.value = null; formAnnullaPassaggio.reset(); dopoIlSuccesso?.(); mostraEsito(pagina); },
      // Rifiutato perché lo stato è cambiato dopo l'apertura della pagina: lo storico ricaricato dice ora «non
      // consentito», e il modulo col suo errore sparisce. Il perché si apre da solo, invece di un modulo che svanisce.
      // Nell'insieme la finestra resta aperta, con il messaggio del server («La parte di Marta Acciaioli: …»).
      onError: (errori) => { if ((errori as Record<string, string>).passaggio && !p.insieme) motivoAperto.value = p.id; },
    },
  );
}

// La copia autentica arriva dopo il rogito: un campo data per passaggio, e il vademecum si ricalcola.
const copiaAperta = ref<number | null>(null);
const formCopia = useForm({ copia_autentica_il: '' });

function registraCopia(p: PassaggioRegistrato) {
  if (!props.condominioId || !props.immobileId) return;
  formCopia.patch(
    route(generateRoute('gestionale.immobili.passaggi.copia-autentica'), { condominio: props.condominioId, immobile: props.immobileId, subentro: p.id }),
    { preserveScroll: true, onSuccess: (pagina) => { copiaAperta.value = null; formCopia.reset(); mostraEsito(pagina); } },
  );
}

// Coda 786: la testa conta i passaggi, non le schede. Un insieme è una scheda sola ma tanti passaggi quante sono le persone che escono
// (`insieme.passaggi`), e la registrazione lo ha detto così: «2 passaggi registrati insieme».
function contaPassaggi(righe: PassaggioRegistrato[]): { passaggi: number; insieme: number } {
  const insieme = righe.reduce((n, p) => n + (p.insieme?.passaggi.length ?? 0), 0);
  return { passaggi: righe.reduce((n, p) => n + (p.insieme?.passaggi.length || 1), 0), insieme };
}

const sottotitolo = computed(() => {
  const tutti = props.storico.subentri ?? [];
  const inVigore = contaPassaggi(tutti.filter((p) => !p.annullato));
  const annullatiConta = contaPassaggi(tutti.filter((p) => p.annullato));
  const registrati = inVigore.passaggi;
  const annullati = annullatiConta.passaggi;
  const chiusi = props.storico.periodi_chiusi ?? props.storico.passaggi;
  // Un annullato resta in elenco qui sotto: il sottotitolo non può dire «nessun passaggio registrato» sopra di lui.
  // Un insieme annullato si conta per i suoi passaggi: «2 annullati insieme», e con altri annullati da soli «3 annullati, 2 insieme».
  const eAnnullati = annullati === 0 ? ''
    : annullatiConta.insieme === 0 ? (annullati === 1 ? ' Uno annullato, qui sotto.' : ` ${annullati} annullati, qui sotto.`)
      : annullatiConta.insieme === annullati ? ` ${annullati} annullati insieme, qui sotto.`
        : ` ${annullati} annullati, ${annullatiConta.insieme} insieme, qui sotto.`;
  if (registrati === 0 && annullati > 0) return chiusi === 0 ? `Nessun passaggio in vigore.${eAnnullati}` : `${chiusi === 1 ? 'C\'è un periodo chiuso' : `Ci sono ${chiusi} periodi chiusi`} e nessun passaggio in vigore.${eAnnullati}`;
  if (registrati === 0 && chiusi === 0) return 'Nessun passaggio registrato: i titolari di oggi sono i primi che il programma conosce.';
  if (registrati === 0) return `${chiusi === 1 ? 'C\'è un periodo chiuso' : `Ci sono ${chiusi} periodi chiusi`} e nessun passaggio registrato con «Registra passaggio».`;
  const registratiInParole = inVigore.insieme === 0 ? (registrati === 1 ? 'Un passaggio registrato.' : `${registrati} passaggi registrati.`)
    : inVigore.insieme === registrati ? `${registrati} passaggi registrati insieme.`
      : `${registrati} passaggi registrati, ${inVigore.insieme} insieme.`;
  return registratiInParole + eAnnullati;
});

/** «2026-12-14» → «14/12/2026», per il dettaglio tecnico: le frasi arrivano già scritte dal server. */
const inItaliano = (giorno?: string | null) => (giorno ? giorno.slice(0, 10).split('-').reverse().join('/') : '—');
/** Coda 1248: la copia autentica con una data prima dell'atto (non del giorno in cui vale nei conti): di solito è un errore, e si dice mentre la si scrive. */
const giornoDellAtto = (p: PassaggioRegistrato) => (p.data_atto ?? p.decorrenza ?? '').slice(0, 10);
const copiaPrimaDellAtto = (p: PassaggioRegistrato) => formCopia.copia_autentica_il !== '' && formCopia.copia_autentica_il < giornoDellAtto(p);

/** La frase del vademecum dice già il giorno della copia autentica: allora la riga sotto non lo ripete. */
const copiaGiaDetta = (p: PassaggioRegistrato) => !p.annullato && p.obbligati.some((f) => f.startsWith('Copia autentica del titolo ricevuta'));

/** «1 giorno», «258 giorni»: i giorni in cui, con la quota a 0 %, nessuno paga per l'unità. */
function giorniScoperti(r: RigaStorico): string {
  const n = r.giorni_scoperti ?? 0;
  return n === 1 ? '1 giorno' : `${n} giorni`;
}

/** «●———» in corso, «●——●» chiuso, «○———» non ancora iniziato. */
function tratto(r: RigaStorico): string {
  if (r.futuro) return '○———';
  return r.in_corso || !r.data_fine ? '●———' : '●——●';
}
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-xl overflow-y-auto w-full sm:w-[560px] p-0">
      <div class="px-6 py-8">
        <SheetHeader class="mb-6">
          <div class="flex items-center gap-3 mb-2">
            <div class="p-2 bg-slate-100 text-slate-700 rounded-lg dark:bg-slate-800 dark:text-slate-300">
              <History class="w-5 h-5" />
            </div>
            <SheetTitle class="text-xl font-extrabold tracking-tight">Chi ha avuto questa unità</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-slate-600 dark:text-slate-400">
            {{ unita }} · {{ sottotitolo }}
          </SheetDescription>
        </SheetHeader>

        <div v-if="esito" role="status" data-testid="esito-storico" class="sticky top-3 z-10 mb-6 flex items-start gap-3 rounded-lg border px-3 py-2.5 text-[13px] leading-snug shadow-sm" :class="COLORI_ESITO[esito.type] ?? COLORI_ESITO.info">
          <p class="min-w-0 flex-1"><FraseConImporti :testo="esito.message" /></p>
          <button type="button" aria-label="Chiudi il messaggio" class="-mr-1 rounded p-0.5 opacity-70 hover:opacity-100" @click="esito = null"><X class="h-4 w-4" /></button>
        </div>

        <!-- Un contenitore solo: su un'unità rimasta senza titolari (un inizio locazione annullato) il passaggio annullato
             deve vedersi lo stesso, perché lo storico è l'unico posto dove si vede (giro di verifica della beta.37, L-R2). -->
        <div class="space-y-7">
          <p v-if="!storico.gruppi.length" class="text-sm text-slate-500 italic">
            Nessun titolare registrato su questa unità.
          </p>
          <p v-if="!condominioId && urlAnagrafiche && passaggi.length" data-testid="strada-anagrafiche" class="text-[13px] text-slate-600 dark:text-slate-400">
            Per annullare un passaggio o registrare la copia autentica apri la scheda <Link :href="urlAnagrafiche" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">«Anagrafiche»</Link>.
          </p>
          <p v-for="b in storico.giorni_senza_titolare ?? []" :key="b.dal" data-testid="giorni-senza-titolare" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[13px] leading-snug text-amber-900 dark:border-amber-800/50 dark:bg-amber-900/10 dark:text-amber-200">{{ b.frase }}</p>
          <!-- Passaggi registrati (S6): uno per passaggio, col vademecum «chi resta obbligato» ricalcolato dai fatti -->
          <section v-if="passaggi.length">
            <h3 class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-3">Passaggi registrati</h3>
            <ol class="space-y-4">
              <li v-for="p in passaggi" :key="p.id" class="rounded-lg border border-slate-200 dark:border-slate-700 p-4 space-y-3" :class="p.annullato ? 'opacity-60 bg-white dark:bg-slate-900' : 'bg-slate-50/60 dark:bg-slate-800/40'">
                <p v-if="p.annullato" class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                  Annullato il {{ p.annullato_il }}<template v-if="p.annullato_da"> da {{ p.annullato_da }}</template><template v-if="p.nota_annullamento">: «{{ p.nota_annullamento }}»</template>.
                </p>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                  <p class="text-sm">
                    <span class="font-semibold text-slate-900 dark:text-slate-100">{{ titoloPassaggio(p) }}</span>
                    <span class="text-slate-500 dark:text-slate-400"> · {{ p.decorrenza_a_parole }}</span>{{ ' ' }}
                    <span v-if="p.insieme" data-testid="badge-insieme" class="ml-0.5 inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:border-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-300">{{ p.insieme.passaggi.length }} passaggi insieme</span>
                  </p>
                  <span class="text-[11px] text-slate-400">registrato il {{ p.registrato_il }}</span>
                </div>
                <p v-if="p.frase_atto" data-testid="frase-atto" class="text-[12px] text-slate-600 dark:text-slate-400">{{ p.frase_atto }}</p>
                <p class="text-[13px] text-slate-700 dark:text-slate-300">
                  {{ partiPassaggio(p) }}<template v-if="p.estremi_titolo"> · {{ p.estremi_titolo }}</template>
                  <template v-if="p.documento_url"> · <a :href="p.documento_url" class="text-indigo-600 dark:text-indigo-400 hover:underline">titolo (PDF)</a></template>
                </p>
                <p v-if="p.pertinenze.length" class="text-[11px] text-slate-500 dark:text-slate-400">Insieme a: {{ p.pertinenze.join(', ') }}.</p>
                <!-- Le note scritte registrando il passaggio: testo di un utente, mai come pagina. -->
                <div v-if="p.nota || p.nota_cancello" class="space-y-0.5 text-[12px] text-slate-700 dark:text-slate-300 break-words">
                  <p v-if="p.nota" data-testid="nota-passaggio"><span class="font-semibold">Nota:</span> «{{ p.nota }}»</p>
                  <p v-if="p.nota_cancello" data-testid="nota-cancello"><span class="font-semibold">Perché è stato registrato così:</span> «{{ p.nota_cancello }}»</p>
                </div>

                <div v-if="!p.annullato" class="text-[11px] text-slate-600 dark:text-slate-400 space-y-1.5">
                  <!-- Coda 245: con «Non scriverlo» alla fine di una locazione, dopo «nessuna riga in saldi» le cifre che le parti si regolano fra loro (`fra_le_parti`, dal registro). -->
                  <p v-if="!p.insieme" class="flex items-start gap-1.5">
                    <Scale class="w-3 h-3 mt-0.5 shrink-0" />
                    <span>
                      {{ CONGUAGLIO[p.conguaglio.stato] }}<!-- Alla fine senza un nuovo inquilino nessuno entra; la coppia è di chi paga al posto dell'inquilino. --><template v-if="p.conguaglio.stato === 'proposto' && p.tipo_passaggio === 'fine_locazione' && !p.entrante">: <template v-if="p.conguaglio.per_entrante?.length"><FraseConImporti :testo="p.conguaglio.per_entrante.join(', ')" /></template><template v-else><span class="whitespace-nowrap">{{ p.conguaglio.importo_formattato }}</span> <template v-if="p.conguaglio.importo < 0">a credito</template><template v-else>a debito</template> di chi paga al posto dell'inquilino</template>; a chi esce <template v-if="p.conguaglio.importo < 0">un debito</template><template v-else>un credito</template> di <span class="whitespace-nowrap">{{ p.conguaglio.importo_formattato }}</span><template v-if="p.conguaglio.applicato">, già assorbito in un piano</template>.</template>
                      <template v-else-if="p.conguaglio.stato === 'proposto' && (p.conguaglio.per_entrante?.length ?? 0) > 1">: <FraseConImporti :testo="p.conguaglio.per_entrante!.join(', ')" />; a chi esce <template v-if="p.conguaglio.importo < 0">un debito</template><template v-else>un credito</template> di <span class="whitespace-nowrap">{{ p.conguaglio.importo_formattato }}</span><template v-if="p.conguaglio.applicato">, già assorbito in un piano</template>.</template>
                      <template v-else-if="p.conguaglio.stato === 'proposto'">: <span class="whitespace-nowrap">{{ p.conguaglio.importo_formattato }}</span> <template v-if="p.conguaglio.importo < 0">a credito di chi entra, debito uguale a chi esce</template><template v-else>a chi entra, credito uguale a chi esce</template><template v-if="p.conguaglio.applicato">, già assorbito in un piano</template>.</template>
                      <template v-else-if="p.conguaglio.stato === 'rinunciato' && p.conguaglio.nota">: «{{ p.conguaglio.nota }}».</template>
                      <template v-else-if="p.conguaglio.stato === 'non_scritto'">: nessuna riga in saldi, la posizione resta com'era<template v-if="p.conguaglio.nota"> («{{ p.conguaglio.nota }}»)</template>. <template v-if="p.conguaglio.fra_le_parti"><FraseConImporti :testo="p.conguaglio.fra_le_parti" /></template></template>
                      <template v-else-if="p.conguaglio.stato === 'annullato'"> il {{ p.conguaglio.annullato_il }}<template v-if="p.conguaglio.nota_annullamento">: «{{ p.conguaglio.nota_annullamento }}»</template>.</template>
                    </span>
                  </p>
                  <!-- Tappa 7: un insieme ha una riga per persona, con il suo conguaglio e il suo «Annulla il conguaglio» (Cecilia e Luca possono aver regolato fra loro, Marta no). -->
                  <div v-if="p.insieme" class="space-y-2">
                    <div v-for="q in p.insieme.passaggi" :key="q.id" data-testid="conguaglio-persona" class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                      <p class="flex items-start gap-1.5 min-w-0">
                        <Scale class="w-3 h-3 mt-0.5 shrink-0" /><span><FraseConImporti :testo="fraseConguaglioDi(p, q)" /></span>
                      </p>
                      <button v-if="!p.annullato && puoAnnullareIlConguaglio(q) && annullaAperto !== q.id" type="button" @click="annullaAperto = q.id; formAnnulla.reset(); formAnnulla.clearErrors()" class="shrink-0 font-semibold text-rose-600 dark:text-rose-400 hover:underline">
                        Annulla il conguaglio…
                      </button>
                      <!-- Le fermate dopo «Scrivi» sono della persona: sotto il suo conguaglio, una volta sola (in cima alla voce il server non le ripete). -->
                      <p v-for="(f, i) in q.fermate ?? []" :key="`fermata-${q.id}-${i}`" class="flex w-full items-start gap-1.5">
                        <Scale class="w-3 h-3 mt-0.5 shrink-0" /><span><FraseConImporti :testo="f" /></span>
                      </p>
                      <form v-if="annullaAperto === q.id" class="w-full space-y-2 pl-[18px]" @submit.prevent="annullaConguaglio(q)">
                        <p class="text-slate-600 dark:text-slate-400">Toglie insieme le righe del conguaglio di {{ q.uscente ?? 'questa persona' }} dai saldi della gestione; le quote già emesse non cambiano, e gli altri passaggi dell'insieme restano com'è. La nota resta sul passaggio.</p>
                        <p v-for="(a, i) in q.conguaglio.avvisi ?? []" :key="`avviso-${q.id}-${i}`" class="text-amber-800 dark:text-amber-300"><FraseConImporti :testo="a" /></p>
                        <Input v-model="formAnnulla.nota_annullamento_conguaglio" placeholder="Come hanno regolato il conguaglio (almeno dieci caratteri)…" class="h-8 text-xs" required minlength="10" />
                        <div class="flex items-center gap-2">
                          <button type="submit" :disabled="formAnnulla.processing || formAnnulla.nota_annullamento_conguaglio.trim().length < 10" class="inline-flex h-8 items-center gap-1.5 rounded-md bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50">
                            <LoaderCircle v-if="formAnnulla.processing" class="w-3 h-3 animate-spin" /> Annulla il conguaglio
                          </button>
                          <button type="button" @click="annullaAperto = null" class="text-xs text-slate-500 hover:underline">Lascia com'è</button>
                        </div>
                        <p v-if="formAnnulla.errors.nota_annullamento_conguaglio || (formAnnulla.errors as Record<string, string>).conguaglio" class="text-xs text-red-600 dark:text-red-400">{{ formAnnulla.errors.nota_annullamento_conguaglio || (formAnnulla.errors as Record<string, string>).conguaglio }}</p>
                      </form>
                    </div>
                  </div>
                  <!-- 1.11.0-beta.44, decisione 65: l'arretrato del defunto, agli eredi o a suo nome. -->
                  <p v-if="p.arretrato?.frase" class="flex items-start gap-1.5">
                    <Scale class="w-3 h-3 mt-0.5 shrink-0" /><span><FraseConImporti :testo="p.arretrato.frase" /></span>
                  </p>
                  <!-- 1.11.0-beta.50, decisione 77 (3): la fermata dopo «Scrivi il conguaglio», e quanto ne resta dopo l'inizio di una locazione. -->
                  <p v-for="(f, i) in (p.insieme ? [] : p.fermate ?? [])" :key="`fermata-${i}`" class="flex items-start gap-1.5">
                    <Scale class="w-3 h-3 mt-0.5 shrink-0" /><span><FraseConImporti :testo="f" /></span>
                  </p>
                  <!-- Con l'arretrato agli eredi il conguaglio e l'arretrato fanno un conto solo: si correggono annullando il passaggio. Se una successione ha letto la
                       coppia, il server dice il perché e la strada (`motivo`): prima la successione, poi il conguaglio. -->
                  <p v-if="!p.insieme && p.conguaglio.stato === 'proposto' && p.conguaglio.annullabile === false" class="pl-[18px] text-slate-500 dark:text-slate-400">
                    <template v-if="p.conguaglio.motivo">{{ p.conguaglio.motivo }}</template>
                    <template v-else>Il conguaglio non si annulla da solo: con l'arretrato agli eredi, conguaglio e arretrato fanno un conto unico. Per cambiare la scelta annulla il passaggio e registralo di nuovo.</template>
                  </p>
                  <!-- Le righe si tolgono insieme, finché nessun piano le ha assorbite -->
                  <div v-else-if="!p.insieme && p.conguaglio.stato === 'proposto' && !p.conguaglio.applicato && condominioId && immobileId" class="pl-[18px]">
                    <button v-if="annullaAperto !== p.id" type="button" @click="annullaAperto = p.id; formAnnulla.reset(); formAnnulla.clearErrors()" class="font-semibold text-rose-600 dark:text-rose-400 hover:underline">
                      Le parti hanno regolato diversamente: annulla il conguaglio…
                    </button>
                    <form v-else class="space-y-2" @submit.prevent="annullaConguaglio(p)">
                      <p class="text-slate-600 dark:text-slate-400">Toglie insieme le righe del conguaglio dai saldi della gestione; le quote già emesse non cambiano. La nota resta sul passaggio.</p>
                      <!-- Decisione 83.2 (1.11.0-beta.50): un passaggio dopo si è fermato su questa coppia; annullata, la fermata non vale più. -->
                      <p v-for="(a, i) in p.conguaglio.avvisi ?? []" :key="`avviso-conguaglio-${i}`" class="text-amber-800 dark:text-amber-300"><FraseConImporti :testo="a" /></p>
                      <Input v-model="formAnnulla.nota_annullamento_conguaglio" placeholder="Come hanno regolato il conguaglio (almeno dieci caratteri)…" class="h-8 text-xs" required minlength="10" />
                      <div class="flex items-center gap-2">
                        <button type="submit" :disabled="formAnnulla.processing || formAnnulla.nota_annullamento_conguaglio.trim().length < 10" class="inline-flex h-8 items-center gap-1.5 rounded-md bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50">
                          <LoaderCircle v-if="formAnnulla.processing" class="w-3 h-3 animate-spin" /> Annulla il conguaglio
                        </button>
                        <button type="button" @click="annullaAperto = null" class="text-xs text-slate-500 hover:underline">Lascia com'è</button>
                      </div>
                      <p v-if="formAnnulla.errors.nota_annullamento_conguaglio || (formAnnulla.errors as Record<string, string>).conguaglio" class="text-[11px] text-red-600 dark:text-red-400">{{ formAnnulla.errors.nota_annullamento_conguaglio || (formAnnulla.errors as Record<string, string>).conguaglio }}</p>
                    </form>
                    <!-- Rilievo R3 della Fase 1-bis della .48: nella successione (e nel legato) «annulla il conguaglio» dichiara un accordo fra
                         le parti; se il conguaglio non andava scritto, la strada è l'altra (decisione 72). Decisione 77 (1.11.0-beta.50): lo
                         stesso alla fine di una locazione, che registrata di nuovo ha le due voci. -->
                    <p v-if="(p.tipo_passaggio === 'successione' || p.tipo_passaggio === 'fine_locazione') && !p.annullato" class="mt-1 text-slate-500 dark:text-slate-400">
                      Se invece il conguaglio non andava scritto, annulla il passaggio e registralo di nuovo con «Non scriverlo».
                    </p>
                  </div>
                  <!-- Decisioni 31.5–31.7: la scelta sull'ordinaria decide i conguagli dei passaggi dopo; resta visibile sempre. -->
                  <div v-if="p.ordinaria" class="flex items-start gap-1.5">
                    <Landmark class="w-3 h-3 mt-0.5 shrink-0" />
                    <div>
                      <p>Ordinaria: {{ p.ordinaria.testo }}</p>
                      <ul v-if="p.ordinaria.voci.length" class="mt-0.5 space-y-0.5">
                        <li v-for="(v, i) in p.ordinaria.voci" :key="i">{{ v }}.</li>
                      </ul>
                    </div>
                  </div>
                </div>

                <div v-if="!p.annullato" class="rounded-md border border-amber-200/70 dark:border-amber-900/40 bg-amber-50/70 dark:bg-amber-950/20 p-3">
                  <p class="text-[10px] font-bold uppercase tracking-widest text-amber-800 dark:text-amber-300 mb-1.5 flex items-center gap-1.5"><ShieldCheck class="w-3 h-3" /> Chi resta obbligato</p>
                  <ul class="space-y-1.5">
                    <li v-for="(f, i) in p.obbligati" :key="i" class="text-[12px] leading-relaxed text-amber-950 dark:text-amber-100"><FraseConImporti :testo="f" /></li>
                  </ul>
                </div>

                <div v-if="!p.annullato && p.copia_autentica_attesa && condominioId && immobileId" class="text-[12px]">
                  <button v-if="copiaAperta !== p.id" type="button" @click="copiaAperta = p.id; formCopia.reset(); formCopia.clearErrors()" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                    Ho ricevuto la copia autentica del titolo…
                  </button>
                  <form v-else class="flex flex-wrap items-center gap-2" @submit.prevent="registraCopia(p)">
                    <span class="text-slate-600 dark:text-slate-400">Ricevuta il</span>
                    <Input type="date" v-model="formCopia.copia_autentica_il" class="h-8 w-40 text-xs" required />
                    <button type="submit" :disabled="formCopia.processing || !formCopia.copia_autentica_il" class="inline-flex h-8 items-center gap-1.5 rounded-md bg-indigo-600 px-3 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                      <LoaderCircle v-if="formCopia.processing" class="w-3 h-3 animate-spin" /> Registra
                    </button>
                    <button type="button" @click="copiaAperta = null" class="text-xs text-slate-500 hover:underline">Annulla</button>
                    <p v-if="copiaPrimaDellAtto(p)" data-testid="copia-prima-dell-atto" class="w-full text-[11px] text-amber-700 dark:text-amber-400">È un giorno prima dell'atto ({{ inItaliano(giornoDellAtto(p)) }}): controlla la data.</p>
                    <p v-if="formCopia.errors.copia_autentica_il" class="w-full text-[11px] text-red-600 dark:text-red-400">{{ formCopia.errors.copia_autentica_il }}</p>
                  </form>
                </div>
                <p v-else-if="p.copia_autentica_a_parole && !copiaGiaDetta(p)" class="text-[11px] text-slate-500 dark:text-slate-400">Copia autentica del titolo ricevuta {{ p.copia_autentica_a_parole }}.</p>

                <!-- Annullare il passaggio (beta.37): solo quando il server dice che si può; altrimenti il perché. -->
                <div v-if="!p.annullato && condominioId && immobileId" class="text-[12px] border-t border-slate-200 dark:border-slate-700 pt-3">
                  <template v-if="p.annullabile.si && p.insieme">
                    <button type="button" data-testid="annulla-insieme" @click="apriAnnullaInsieme(p)" class="font-semibold text-rose-600 dark:text-rose-400 hover:underline">Annulla i passaggi</button>
                  </template>
                  <template v-else-if="p.annullabile.si">
                    <button v-if="annullaPassaggioAperto !== p.id" type="button" @click="annullaPassaggioAperto = p.id; formAnnullaPassaggio.reset(); formAnnullaPassaggio.clearErrors()" class="font-semibold text-rose-600 dark:text-rose-400 hover:underline">
                      Annulla il passaggio…
                    </button>
                    <form v-else class="space-y-2" @submit.prevent="annullaPassaggio(p)">
                      <ul class="space-y-1">
                        <li v-for="(e, i) in p.annullabile.effetti" :key="i" class="text-[11px] text-slate-600 dark:text-slate-400"><FraseConImporti :testo="e" /></li>
                        <li class="text-[11px] text-slate-600 dark:text-slate-400">Il passaggio resta nello storico, annullato, con la tua nota.</li>
                      </ul>
                      <ul v-if="p.annullabile.avvisi.length" class="space-y-1">
                        <li v-for="(a, i) in p.annullabile.avvisi" :key="i" class="text-[11px] text-amber-800 dark:text-amber-300"><FraseConImporti :testo="a" /></li>
                      </ul>
                      <Input v-model="formAnnullaPassaggio.nota_annullamento" placeholder="Perché lo annulli (almeno dieci caratteri)…" class="h-8 text-xs" required minlength="10" />
                      <div class="flex items-center gap-2">
                        <button type="submit" :disabled="formAnnullaPassaggio.processing || formAnnullaPassaggio.nota_annullamento.trim().length < 10" class="inline-flex h-8 items-center gap-1.5 rounded-md bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50">
                          <LoaderCircle v-if="formAnnullaPassaggio.processing" class="w-3 h-3 animate-spin" /> Annulla il passaggio
                        </button>
                        <button type="button" @click="annullaPassaggioAperto = null" class="text-xs text-slate-500 hover:underline">Lascia com'è</button>
                      </div>
                      <p v-if="formAnnullaPassaggio.errors.nota_annullamento || (formAnnullaPassaggio.errors as Record<string, string>).passaggio" class="text-[11px] text-red-600 dark:text-red-400">{{ formAnnullaPassaggio.errors.nota_annullamento || (formAnnullaPassaggio.errors as Record<string, string>).passaggio }}</p>
                    </form>
                  </template>
                  <template v-else-if="p.annullabile.motivo">
                    <button type="button" @click="motivoAperto = motivoAperto === p.id ? null : p.id" class="text-[11px] text-slate-500 dark:text-slate-400 hover:underline">
                      {{ p.insieme ? 'Annulla i passaggi' : 'Annulla il passaggio' }} — non consentito: perché?
                    </button>
                    <p v-if="motivoAperto === p.id" class="mt-1 text-[11px] text-slate-600 dark:text-slate-400"><FraseConImporti :testo="p.annullabile.motivo ?? ''" /></p>
                  </template>
                </div>
              </li>
            </ol>
          </section>

          <section v-for="g in storico.gruppi" :key="g.diritto">
            <h3 class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-3">{{ g.diritto }}</h3>
            <ol class="space-y-3">
              <li v-for="r in g.righe" :key="r.id" class="flex gap-3">
                <span
                  class="shrink-0 w-12 text-[13px] leading-6 select-none"
                  :class="r.in_corso ? 'text-emerald-600 dark:text-emerald-400' : r.futuro ? 'text-slate-300 dark:text-slate-600' : 'text-slate-400'"
                  aria-hidden="true"
                >{{ tratto(r) }}</span>
                <div class="min-w-0 flex-1">
                  <p class="text-sm leading-6">
                    <span class="font-semibold" :class="r.in_corso ? 'text-slate-900 dark:text-slate-100' : 'text-slate-600 dark:text-slate-400'">{{ r.anagrafica.nome ?? '—' }}</span>
                    <span class="text-slate-500 dark:text-slate-400 ml-1">{{ r.periodo }}</span>
                    <span v-if="r.durata && !r.futuro" class="text-slate-400"> · {{ r.durata }}</span>
                  </p>
                  <p class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    <BadgeRuolo :ruolo="r.tipologia" taglia="sm" />
                    <span v-if="Number(r.quota) !== 100">quota {{ Number(r.quota).toLocaleString('it-IT', { maximumFractionDigits: 2 }) }} %</span>
                    <span v-if="!r.attivo" class="italic">riga disattivata</span>
                  </p>
                  <!-- Una riga di proprietà a quota 0 lascia senza pagante i suoi giorni: lo dice il server (`giorni_scoperti`). Lo 0 può essere voluto (il regolamento
                       esonera il costruttore): il testo non lo corregge da solo, indica dove si cambia. -->
                  <div v-if="(r.giorni_scoperti ?? 0) > 0" data-testid="avviso-quota-zero" class="mt-1.5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[13px] leading-snug text-amber-900 dark:border-amber-800/50 dark:bg-amber-900/10 dark:text-amber-200">
                    Con la quota a 0 % in questo periodo nessuno paga per questa unità: {{ giorniScoperti(r) }}. Se lo 0 è voluto (il regolamento esonera il costruttore), lascialo; se è un errore, correggi la quota.
                    <div v-if="r.correggibile && r.url_correggi" class="mt-1.5">
                      <Link :href="r.url_correggi" data-testid="correggi-riga" class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-[13px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Correggi questa riga</Link>
                    </div>
                  </div>
                  <div v-else-if="r.correggibile && r.url_correggi" class="mt-1.5">
                    <Link :href="r.url_correggi" data-testid="correggi-riga" class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-[13px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Correggi questa riga</Link>
                  </div>
                  <p v-if="r.subentro" class="flex items-start gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 mt-1 leading-snug">
                    <FileSignature class="w-3 h-3 mt-0.5 shrink-0" />
                    <span>
                      {{ titoloPassaggio(r.subentro) }}<template v-if="r.subentro.estremi_titolo">, {{ r.subentro.estremi_titolo }}</template><template v-if="r.subentro.copia_autentica_il"> · copia autentica ricevuta {{ r.subentro.copia_autentica_il }}</template>
                      <template v-if="r.subentro.documento_url"> · <a :href="r.subentro.documento_url" class="text-indigo-600 dark:text-indigo-400 hover:underline">titolo (PDF)</a></template>
                      <!-- Decisione 72 (1.11.0-beta.48): il conguaglio non scritto della successione, anche senza nota. -->
                      <template v-if="r.subentro.conguaglio_non_scritto"> · conguaglio non scritto<template v-if="r.subentro.nota_conguaglio">: «{{ r.subentro.nota_conguaglio }}»</template></template>
                      <template v-else-if="r.subentro.nota_conguaglio"> · conguaglio regolato fra le parti: «{{ r.subentro.nota_conguaglio }}»</template>
                    </span>
                  </p>
                </div>
              </li>
            </ol>
            <!-- Che cosa cambia correggendo la quota: lo dice una volta per gruppo, dove c'è una riga a quota 0 che lascia dei giorni senza pagante. -->
            <details v-if="g.righe.some((r) => (r.giorni_scoperti ?? 0) > 0)" data-testid="che-cosa-cambia" class="mt-3 text-[13px] text-slate-600 dark:text-slate-400">
              <summary class="cursor-pointer text-indigo-600 dark:text-indigo-400">Che cosa cambia se correggi la quota</summary>
              <ul class="mt-1.5 list-disc space-y-1 pl-5">
                <li>Le rate già emesse non cambiano da sole.</li>
                <li>Un piano in bozza si ricalcola con la quota nuova.</li>
                <li>Un piano emesso: «Annulla emissione», bozza e «Ricalcola» (solo se non ha incassi).</li>
              </ul>
            </details>
          </section>

          <Accordion v-if="storico.righe.length" type="single" collapsible class="border-t border-dashed border-slate-200 dark:border-slate-700 pt-2">
            <AccordionItem value="tecnico" class="border-0">
              <AccordionTrigger class="text-[11px] font-semibold uppercase tracking-widest text-slate-400 hover:text-slate-600 py-2">
                Dettaglio tecnico
              </AccordionTrigger>
              <AccordionContent>
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                  <table class="w-full text-[11px]">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 uppercase tracking-wider">
                      <tr>
                        <th class="px-2 py-1.5 text-left">Riga</th>
                        <th class="px-2 py-1.5 text-left">Ruolo</th>
                        <th class="px-2 py-1.5 text-right">Quota</th>
                        <th class="px-2 py-1.5 text-left">Inizio</th>
                        <th class="px-2 py-1.5 text-left">Fine</th>
                        <th class="px-2 py-1.5 text-left">Attivo</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                      <tr v-for="r in storico.righe" :key="r.id" class="text-slate-700 dark:text-slate-300">
                        <td class="px-2 py-1.5 tabular-nums">{{ r.id }}</td>
                        <td class="px-2 py-1.5 first-letter:uppercase">{{ etichettaRuolo(r.tipologia) }}</td>
                        <td class="px-2 py-1.5 text-right tabular-nums">{{ percentuale(r.quota) }}</td>
                        <td class="px-2 py-1.5 tabular-nums">{{ inItaliano(r.data_inizio) }}</td>
                        <td class="px-2 py-1.5 tabular-nums">{{ inItaliano(r.data_fine) }}</td>
                        <td class="px-2 py-1.5">{{ r.attivo ? 'sì' : 'no' }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <p v-for="r in storico.righe.filter(x => x.note)" :key="'n' + r.id" class="text-[11px] text-slate-500 mt-2">
                  Riga {{ r.id }}: {{ r.note }}
                </p>
              </AccordionContent>
            </AccordionItem>
          </Accordion>
        </div>
      </div>
    </SheetContent>
  </Sheet>

  <!-- «Annulla i passaggi»: la finestra dell'insieme, allo standard delle finestre (ancorata in alto, il riepilogo fisso nel piede, il contenuto che scorre). -->
  <Dialog :open="insiemeDaAnnullare !== null" @update:open="(v: boolean) => { if (!v) insiemeDaAnnullare = null; }">
    <DialogContent class="top-[8vh] flex max-h-[84vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[520px]">
      <DialogHeader class="border-b border-slate-100 px-5 pt-4 pb-3 pr-12 text-left dark:border-slate-800">
        <DialogTitle>Annulla i {{ insiemeDaAnnullare?.insieme?.passaggi.length ?? 0 }} passaggi registrati insieme</DialogTitle>
        <DialogDescription v-if="insiemeDaAnnullare">{{ titoloPassaggio(insiemeDaAnnullare) }} · {{ unita }} · {{ insiemeDaAnnullare.decorrenza_a_parole }}.</DialogDescription>
      </DialogHeader>
      <form v-if="insiemeDaAnnullare" data-testid="form-annulla-insieme" class="flex min-h-0 flex-1 flex-col" @submit.prevent="annullaInsieme">
        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-3 text-[13px] text-slate-700 dark:text-slate-300">
          <ul class="list-disc space-y-1.5 pl-5">
            <li v-for="(e, i) in insiemeDaAnnullare.annullabile.effetti" :key="i"><FraseConImporti :testo="e" /></li>
            <li>Si annullano insieme, l'ultimo registrato per primo. Se uno non si può annullare, non se ne annulla nessuno, e il messaggio dice di chi e perché.</li>
            <li>Il conguaglio di ciascuna persona si annulla anche da solo, dalla sua riga.</li>
          </ul>
          <ul v-if="insiemeDaAnnullare.annullabile.avvisi.length" class="space-y-1">
            <li v-for="(a, i) in insiemeDaAnnullare.annullabile.avvisi" :key="i" class="text-amber-800 dark:text-amber-300"><FraseConImporti :testo="a" /></li>
          </ul>
          <div class="space-y-1.5">
            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Perché annulli (resta nello storico)</p>
            <Input v-model="formAnnullaPassaggio.nota_annullamento" placeholder="Perché annulli (almeno dieci caratteri)…" class="h-9 text-sm" required minlength="10" />
          </div>
          <p v-if="formAnnullaPassaggio.errors.nota_annullamento || (formAnnullaPassaggio.errors as Record<string, string>).passaggio" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-amber-900 dark:border-amber-800/50 dark:bg-amber-900/10 dark:text-amber-200">{{ formAnnullaPassaggio.errors.nota_annullamento || (formAnnullaPassaggio.errors as Record<string, string>).passaggio }}</p>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-700 dark:bg-slate-800/50">
          <span data-testid="riepilogo-annulla" class="text-[13px] text-slate-700 dark:text-slate-300">Si annullano <strong class="text-slate-900 dark:text-slate-100">{{ insiemeDaAnnullare.insieme?.passaggi.length ?? 0 }} passaggi</strong>.</span>
          <span class="flex items-center gap-2">
            <button type="button" @click="insiemeDaAnnullare = null" class="inline-flex h-9 items-center rounded-md border border-slate-200 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Chiudi</button>
            <button type="submit" :disabled="formAnnullaPassaggio.processing || formAnnullaPassaggio.nota_annullamento.trim().length < 10" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-slate-200">
              <LoaderCircle v-if="formAnnullaPassaggio.processing" class="w-3.5 h-3.5 animate-spin" /> Annulla i passaggi
            </button>
          </span>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
