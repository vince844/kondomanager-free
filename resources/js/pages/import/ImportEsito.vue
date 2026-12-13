<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S5 — Esito: il rapporto, e cosa conviene fare adesso.
 *
 * Due cose che il §13.3 e il §13.2 rendono obbligatorie:
 *
 * 1. **Il rapporto è il documento di consegna.** Dice cosa è entrato per livello, cosa è stato
 *    saltato e perché. È quello che l'amministratore mostra al suo successore.
 * 2. **L'annullamento dice sempre se è possibile e perché.** Un pulsante grigio senza
 *    spiegazione è un pulsante che genera una email di assistenza.
 */
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import { guideImport } from '@/pages/import/intestazione';
import BadgeStato from '@/components/import/BadgeStato.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import Alert from '@/components/Alert.vue';
import { CheckCircle2, CircleAlert, Info, FileDown } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';

interface RigaRapporto {
  livello: string;
  etichetta: string;
  creati: number;
  uniti: number;
  saltati: number;
  riuscito: boolean;
  gia_a_posto: boolean;
  /** Saltato perché il dato non c'era: è un'assenza dichiarata, non un guasto. */
  saltato: boolean;
  /** I saldi lasciati fuori con «Importa senza i saldi»: la riga porta il perché e il rimedio nei suoi prerequisiti. */
  per_scelta?: boolean;
  prerequisiti_mancanti: { codice: string; cosa_manca: string; rimedio: string }[];
  rilievi: { messaggio: string; rimedio: string | null; riga: number | null }[];
  avvisi: { codice?: string; messaggio: string; rimedio: string | null; riga: number | null }[];
}

const props = defineProps<{
  lotto: {
    uuid: string; stato: string; condominio: string | null;
    condominio_id: number | null; url_condominio: string | null;
    url_controlli: string | null; url_rapporto: string | null;
    /** Dove si crea il preventivo che l'importazione non porta. Null se non c'è un esercizio aperto. */
    url_piano_conti: string | null;
    riferimento: string; completato_at: string | null;
  };
  rapporto: {
    livelli?: RigaRapporto[];
    saldi?: { scarto: string | null; quadra: boolean } | null;
    generato_il?: string;
  };
  creati: number;
  /**
   * Il verdetto dell'annullamento, calcolato dal server **prima** del clic.
   *
   * `conteggi` è per livello e conta le entità che esistono davvero, non le righe del registro:
   * il registro sopravvive alle entità, quindi contarlo darebbe un numero vero e una cosa falsa.
   */
  annullamento: {
    possibile: boolean;
    motivo: string | null;
    aiuto: string | null;
    impedimenti: Record<string, number>;
    conteggi: Record<string, number>;
    condominio: string | null;
  };
}>();

// La conferma è **in linea**, come lo scarto nella hub: la domanda è breve e un modale per due
// parole è un ostacolo in più su una cosa che l'utente ha già deciso. Qui il booleano basta —
// a differenza della hub, che ha più lotti in pagina e deve tenere l'uuid di quello giusto.
const staAnnullando = ref(false);
const annulla = useForm({});

/**
 * Le etichette dei livelli, al singolare e al plurale.
 *
 * ⚠️ **Le due forme e non una.** La prima stesura aveva la sola forma plurale e a video usciva
 * «1 esercizi», su un elenco che un amministratore legge prima di cancellare qualcosa. Un numero
 * accanto a un plurale sbagliato fa sembrare l'elenco generato invece che scritto — ed è l'ultima
 * cosa che serve nel punto in cui si chiede di fidarsi di un conteggio.
 */
const NOMI_LIVELLO: Record<string, [singolare: string, plurale: string]> = {
  esercizi: ['esercizio', 'esercizi'],
  capitoli: ['capitolo di spesa', 'capitoli di spesa'],
  soggetti: ['persona', 'persone'],
  unita: ['unità', 'unità'],
  titolarita: ['legame persona-unità', 'legami persona-unità'],
  tabelle: ['tabella millesimale', 'tabelle millesimali'],
  saldi: ['saldo di apertura', 'saldi di apertura'],
};

const cosaSparisce = computed(() =>
  Object.entries(props.annullamento.conteggi)
    // Il condominio non entra nell'elenco: è il soggetto della frase, non uno degli addendi.
    .filter(([livello]) => livello !== 'condominio')
    .map(([livello, n]) => {
      const forme = NOMI_LIVELLO[livello];

      return `${n} ${forme ? forme[n === 1 ? 0 : 1] : livello}`;
    }),
);

const mostraGuida = ref(false);

// I messaggi del server: «Questa importazione è già entrata: la trovi qui.» dopo una seconda conferma (`ImportController::confermaUnaVolta()`).
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const headerBreadcrumbs = [{ title: 'Importa dati', href: route('import.index') }, { title: 'Esito' }];

const livelli = computed(() => props.rapporto.livelli ?? []);
const completato = computed(() => props.lotto.stato === 'completato');
const avvisi = computed(() => livelli.value.flatMap((l) => l.avvisi ?? []));
// Un livello **saltato** (il file non c'era, o i saldi lasciati fuori per scelta) non è quello a cui l'importazione si è fermata: a
// un'importazione completata la card «Si è fermata a…» non va. Quello che manca lo dice la riga sotto la tabella.
const bloccato = computed(() => livelli.value.find((l) => !l.riuscito && !l.saltato));

const nonEntrati = computed(() => livelli.value.filter((l) => l.saltato && l.prerequisiti_mancanti.length));

// ⚠️ **Un livello a zero non è un livello andato male, ed è la differenza che l'amministratore
// non può dedurre da solo.** «Capitoli di spesa · 0 · 0 · 0» lo lascia a chiedersi se ha saltato
// un foglio o sbagliato qualcosa. Non ha sbagliato niente: il modello compilabile a mano **non
// chiede** il preventivo di spesa, ed è una scelta dichiarata — quello lo decide lui, e c'è una
// schermata fatta apposta. La riga sotto la tabella lo dice, e dice anche da dove si passa.
const senzaDati = computed(() => livelli.value.filter(
  (l) => l.riuscito && l.gia_a_posto && !l.creati && !l.uniti && !l.saltati,
));

// Saldi che non sono entrati perché la posizione aveva già una cifra diversa (Coda 1040): il livello è passato, ma «era già a posto» o «completo»
// direbbero che è tutto dentro. L'avviso sotto porta le due cifre.
const CIFRE_DIVERSE = ['saldi.posto_gia_occupato', 'saldi.posto_occupato_nell_in_corso'];
const conCifreDiverse = (l: RigaRapporto) => (l.avvisi ?? []).some((a) => CIFRE_DIVERSE.includes(a.codice ?? ''));

const capitoliNonImportati = computed(() => senzaDati.value.some((l) => l.livello === 'capitoli'));

// ⚠️ **Il riquadro dello scarto ha quattro stati, non due, e per due di essi non diceva niente.**
//
// 1. quadra           → verde, lo scarto è € 0,00 e non c'è altro da dire;
// 2. NON quadra       → rosso. È lo stato che l'amministratore capisce di meno: i saldi **non
//                       sono entrati affatto** (`LivelloSaldi` si blocca prima di scrivere), ma
//                       il riquadro mostrava solo un numero rosso, e un numero non dice né cosa
//                       è successo né cosa fare;
// 3. non verificabile → il file non porta un totale: il controllo non è fallito, non c'è stato;
// 4. nessun saldo     → il riquadro non compare.
//
// Il difetto era che 2 e 3 si somigliavano a schermo e sono opposti: uno è «ho controllato ed è
// sbagliato, non ho scritto niente», l'altro è «non c'era niente da controllare, ho scritto tutto».
const saldiEntrati = computed(
  () => livelli.value.find((l) => l.livello === 'saldi')?.riuscito ?? false,
);

// La stessa griglia della verifica, con gli stessi numeri: la rima visiva fra le due schermate
// è metà dell'effetto — si riconosce di essere arrivati in fondo alla stessa procedura.
const sottotitoloEsito = computed(() => [
  props.lotto.condominio,
  props.lotto.completato_at,
  `${props.creati} record creati`,
  `lotto ${props.lotto.riferimento}`,
].filter(Boolean).join(' · '));

// Lo scarto è `null` quando il riparto non portava la riga del totale: non c'era nulla con
// cui confrontare la somma, quindi non è «sbagliato», è «mai verificato».
const quadraturaVerificabile = computed(() => props.rapporto.saldi?.scarto != null);

const conteggi = computed(() => livelli.value.reduce(
  (acc, l) => ({
    creati: acc.creati + l.creati,
    uniti: acc.uniti + l.uniti,
    saltati: acc.saltati + l.saltati,
  }),
  { creati: 0, uniti: 0, saltati: 0 },
));
</script>

<template>
  <Head title="Esito dell'importazione" />

  <AppLayout :breadcrumbs="[]">
    <div class="space-y-6 px-4 py-6">
      <PageHeaderGuide
        :page-title="completato ? 'Importazione completata' : 'Importazione interrotta'"
        :page-subtitle="sottotitoloEsito"
        :guides="guideImport"
        :breadcrumbs="headerBreadcrumbs"
        has-text-guide
        text-guide-title="Guida"
        @open-text-guide="mostraGuida = true"
      />

      <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

      <!-- Quando si è fermata, il perché viene prima di tutto -->
      <Card v-if="bloccato" class="border-amber-300 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/30">
        <CardHeader>
          <CardTitle class="text-base">Si è fermata a «{{ bloccato.etichetta }}»</CardTitle>
          <CardDescription>Quello che era già entrato resta: non è stato annullato niente.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-2 text-sm">
          <div v-for="(p, i) in bloccato.prerequisiti_mancanti" :key="'p' + i">
            <p class="font-medium">{{ p.cosa_manca }}</p>
            <p class="text-muted-foreground">{{ p.rimedio }}</p>
          </div>
          <div v-for="(r, i) in bloccato.rilievi" :key="'r' + i">
            <p class="font-medium">
              <template v-if="r.riga">Riga {{ r.riga }} — </template>{{ r.messaggio }}
            </p>
            <p v-if="r.rimedio" class="text-muted-foreground">{{ r.rimedio }}</p>
          </div>
        </CardContent>
      </Card>

      <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <!--
          ⚠️ **Le tre schede dei contatori portavano un numero e basta**, e accanto alla quarta —
          che spiega cosa fare — sembravano vuote: il confronto le faceva leggere come schede non
          finite. La soluzione non è rimpicciolirle: è che sotto quel numero c'era qualcosa da
          dire e non lo stavamo dicendo. «Uniti» e «saltati» non si distinguono da soli, e la
          differenza è precisamente la promessa dell'importatore — non tocco quello che c'è già.
        -->
        <Card :class="conteggi.creati ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-900/60 dark:bg-emerald-950/30' : ''">
          <CardContent class="pt-6">
            <p class="text-xs text-muted-foreground">Creati</p>
            <p class="mt-1 text-3xl font-semibold tabular-nums">{{ conteggi.creati }}</p>
            <p class="mt-1 text-xs leading-snug text-muted-foreground">
              Righe nuove, scritte adesso in archivio.
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardContent class="pt-6">
            <p class="text-xs text-muted-foreground">Uniti a esistenti</p>
            <p class="mt-1 text-3xl font-semibold tabular-nums">{{ conteggi.uniti }}</p>
            <p class="mt-1 text-xs leading-snug text-muted-foreground">
              C'erano già: li ho aggiornati con i dati del file, come hai scelto con «Unisci».
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardContent class="pt-6">
            <p class="text-xs text-muted-foreground">Saltati</p>
            <p class="mt-1 text-3xl font-semibold tabular-nums">{{ conteggi.saltati }}</p>
            <p class="mt-1 text-xs leading-snug text-muted-foreground">
              Identici a quello che c'era: non ho toccato niente.
            </p>
          </CardContent>
        </Card>

        <!-- Il numero che in anteprima toglieva la paura, ritrovato a cose fatte -->
        <Card
          v-if="props.rapporto.saldi"
          :class="quadraturaVerificabile
            ? (props.rapporto.saldi.quadra
              ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-900/60 dark:bg-emerald-950/30'
              : 'border-destructive/50')
            : 'border-amber-300 bg-amber-50/60 dark:border-amber-900/60 dark:bg-amber-950/20'"
        >
          <CardContent class="pt-6">
            <p class="text-xs text-muted-foreground">Scarto sui saldi</p>
            <!--
              Tre stati, non due: `quadra` è falso sia quando lo scarto non è zero sia quando
              non è mai stato calcolato. Con due soli rami il riquadro usciva rosso — cioè
              «verificato e sbagliato» — su un file che semplicemente non portava il totale.
            -->
            <template v-if="quadraturaVerificabile">
              <p class="mt-1 text-2xl font-semibold tabular-nums">
                {{ props.rapporto.saldi.scarto }}
              </p>
              <p v-if="!props.rapporto.saldi.quadra" class="mt-1 text-xs leading-snug text-muted-foreground">
                <strong class="text-foreground">I saldi non sono entrati</strong>: la somma delle
                righe non corrisponde al totale scritto nel file, e un pregresso sbagliato si
                trascina in ogni riparto. Riesporta il riparto completo — senza filtri e senza
                righe cancellate a mano — e ricaricalo: il resto è già in archivio e non si perde.
              </p>
              <p v-else-if="saldiEntrati" class="mt-1 text-xs leading-snug text-muted-foreground">
                La somma delle righe corrisponde al totale scritto nel tuo file. Non devi
                ricontrollare niente.
              </p>
            </template>
            <!--
              ⚠️ «Non verificabile» da solo è un verdetto senza seguito: dice che non abbiamo
              controllato e lascia l'amministratore a chiedersi se deve fare qualcosa. Deve fare
              qualcosa, ed è una cosa sola e precisa — confrontare il totale con l'ultimo
              rendiconto approvato **prima** di emettere il primo piano rate, perché dopo quel
              momento un saldo sbagliato si trascina in ogni riparto.
            -->
            <template v-else>
              <p class="mt-1 text-base font-semibold">Da confrontare tu</p>
              <p class="mt-1 text-xs leading-snug text-muted-foreground">
                Il file non porta un totale di controllo. Apri
                <strong>Saldi</strong> e confronta il totale con l'ultimo rendiconto approvato:
                falla adesso, prima del primo piano rate.
              </p>
            </template>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader class="flex-row items-center justify-between space-y-0">
          <CardTitle class="text-base">Cosa ho importato</CardTitle>
          <!-- Il rapporto è il documento di consegna: senza un file da allegare vive dentro
               questa pagina e basta, e chi deve darne conto non ha niente in mano. -->
          <a v-if="props.lotto.url_rapporto" :href="props.lotto.url_rapporto" target="_blank">
            <Button variant="outline" size="sm">
              <FileDown class="mr-1 h-3.5 w-3.5" /> Scarica il rapporto (PDF)
            </Button>
          </a>
        </CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Livello</TableHead>
                <TableHead class="text-right">Creati</TableHead>
                <TableHead class="text-right">Uniti</TableHead>
                <TableHead class="text-right">Saltati</TableHead>
                <TableHead>Esito</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="l in livelli" :key="l.livello">
                <TableCell>{{ l.etichetta }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ l.creati }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ l.uniti }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ l.saltati }}</TableCell>
                <TableCell>
                  <!--
                    ⚠️ **«Era già a posto» su un livello che non aveva niente da importare è una
                    frase che non si capisce.** Chi compila il modello a mano non porta i capitoli
                    di spesa — è una scelta dichiarata, il preventivo lo decide lui dopo — e si
                    trovava la riga «Capitoli di spesa · 0 · 0 · 0 · era già a posto», che sembra
                    dire che il piano dei conti c'era già.

                    Le due cose sono diverse e vanno dette diverse: «l'avevi già» (qualcosa nei
                    file, niente da scrivere) e «non c'era nei tuoi file» (niente da nessuna parte).
                  -->
                  <!--
                    ⚠️ **«Saltato» prima di «fermato».** Un livello che non ha eseguito perché il
                    file non c'era usciva in rosso con scritto «fermato»: chi non carica le tabelle
                    millesimali — che è una scelta, non un errore — si vedeva un allarme addosso.
                    La distinzione esiste dalla beta.5 su `PrerequisitoMancante::$bloccante`, ma
                    non arrivava fin qui.
                  -->
                  <BadgeStato v-if="l.per_scelta" stato="warn">non importati, per tua scelta</BadgeStato>
                  <BadgeStato v-else-if="l.saltato" stato="neutro">non fornito</BadgeStato>
                  <Badge v-else-if="!l.riuscito" variant="destructive">fermato</Badge>
                  <BadgeStato v-else-if="conCifreDiverse(l)" stato="warn">cifre diverse, da controllare</BadgeStato>
                  <BadgeStato v-else-if="l.gia_a_posto && !l.creati && !l.uniti && !l.saltati" stato="neutro">
                    non nei tuoi file
                  </BadgeStato>
                  <BadgeStato v-else-if="l.gia_a_posto" stato="neutro">era già a posto</BadgeStato>
                  <BadgeStato v-else stato="ok">completo</BadgeStato>
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>

          <!-- Quello che non è entrato perché il file non c'era o per scelta: che cosa manca e chi lo scrive, sotto la tabella. -->
          <div
            v-if="nonEntrati.length"
            class="mt-4 space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-900/60 dark:bg-amber-950/30"
            data-non-entrati
          >
            <div v-for="l in nonEntrati" :key="'ne' + l.livello" class="space-y-1">
              <p class="font-medium">{{ l.etichetta }}</p>
              <div v-for="(p, i) in l.prerequisiti_mancanti" :key="'ne' + l.livello + i">
                <p>{{ p.cosa_manca }}</p>
                <p class="text-muted-foreground">{{ p.rimedio }}</p>
              </div>
            </div>
          </div>

          <div
            v-if="senzaDati.length"
            class="mt-4 space-y-2 rounded-lg border bg-muted/40 p-4 text-sm text-muted-foreground"
          >
            <p v-if="capitoliNonImportati">
              <strong class="text-foreground">I capitoli di spesa non li ho importati, e non è un
              errore tuo.</strong>
              Nel modello compilabile a mano il preventivo non te lo chiedo: è l'unica cosa che
              stai per decidere tu, e chiedertela in un foglio Excel ti farebbe fare due volte un
              lavoro che il prodotto sa già ospitare. Lo crei dal menu del condominio,
              <strong class="text-foreground">Piani conti</strong>, aggiungendo i capitoli e sotto
              le loro voci.
            </p>
            <p v-if="capitoliNonImportati && props.lotto.url_piano_conti">
              <Link :href="props.lotto.url_piano_conti" class="font-medium text-foreground underline">
                Vai al piano dei conti di {{ props.lotto.condominio }}
              </Link>
            </p>
            <p v-if="senzaDati.some((l) => l.livello !== 'capitoli')">
              Le altre righe segnate «non nei tuoi file» sono dati che i file caricati non
              contenevano: puoi aggiungerli quando vuoi dalle schermate del condominio, oppure
              ricaricare un file che li porti.
            </p>
          </div>
        </CardContent>
      </Card>

      <Card v-if="avvisi.length">
        <CardHeader>
          <CardTitle class="flex items-center gap-2 text-base">
            <Info class="h-4 w-4" /> Cosa conviene controllare
          </CardTitle>
          <CardDescription>
            Non hanno impedito niente, ma è meglio saperle.
            <template v-if="props.lotto.url_controlli">
              Non serve annotarle: le ritrovi sempre in
              <a :href="props.lotto.url_controlli" class="underline">Da controllare</a>,
              dentro il condominio — e quelle che il sistema sa ricontrollare si chiudono da sole.
            </template>
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-2 text-sm">
          <div v-for="(a, i) in avvisi" :key="'a' + i" class="rounded-md bg-muted/50 p-3">
            <p><template v-if="a.riga">Riga {{ a.riga }} — </template>{{ a.messaggio }}</p>
            <p v-if="a.rimedio" class="mt-1 text-muted-foreground">{{ a.rimedio }}</p>
          </div>
        </CardContent>
      </Card>

      <!--
        L'annullamento non ha una scadenza: ha una condizione, e va spiegata.
        Il percorso che la valuta non esiste ancora, quindi qui si dice cosa sarà — senza un
        pulsante che finge di poterlo fare.
      -->
      <Card class="border-dashed">
        <CardContent class="space-y-1 pt-6">
          <h2 class="font-medium text-muted-foreground">Annullare questa importazione</h2>

          <!-- ✅ Si può: si dice cosa sparisce, con i numeri, e poi si chiede conferma. -->
          <template v-if="props.annullamento.possibile">
            <p class="text-sm text-muted-foreground">
              Questa importazione ha creato
              <strong class="text-foreground">{{ props.annullamento.condominio }}</strong>, e nessuno
              ci ha ancora lavorato sopra: si può disfare per intero.
            </p>
            <p v-if="cosaSparisce.length" class="text-sm text-muted-foreground">
              Spariranno il condominio e tutto quello che è entrato con lui —
              {{ cosaSparisce.join(', ') }}. Le persone restano in rubrica se appartengono anche a
              un altro condominio o se hanno un accesso al programma.
            </p>

            <p v-if="staAnnullando" class="pt-2 text-sm font-medium text-foreground">
              Sicuro? Non si torna indietro: per riaverli dovrai importare di nuovo i file.
            </p>

            <div class="flex flex-wrap gap-2 pt-2">
              <template v-if="staAnnullando">
                <!--
                  ⚠️ **`outline` e non `ghost`.** Con `ghost` era testo nudo accanto a un pulsante
                  rosso pieno: la via d'uscita sembrava un'etichetta e l'unica cosa che si leggeva
                  come premibile era quella distruttiva. È lo stesso difetto che questo percorso
                  aveva già corretto sul pulsante «Escludi» del riconoscimento, con la stessa
                  motivazione scritta lì accanto — e l'ho rifatto uguale. Il bordo la fa leggere
                  per quello che è, restando comunque più discreta della conferma.
                -->
                <Button variant="outline" size="sm" @click="staAnnullando = false">Lascia stare</Button>
                <Button
                  variant="destructive"
                  size="sm"
                  :disabled="annulla.processing"
                  @click="annulla.delete(route('import.annulla', { uuid: props.lotto.uuid }))"
                >
                  Sì, annulla l'importazione
                </Button>
              </template>
              <Button v-else variant="outline" size="sm" @click="staAnnullando = true">
                Annulla questa importazione
              </Button>
            </div>
          </template>

          <!--
            ⛔ Non si può: si dice **perché**, e cosa fare al posto suo. Mai un pulsante grigio
            senza spiegazione — una diagnosi senza cura lascia l'amministratore peggio di prima.
          -->
          <template v-else>
            <p class="text-sm text-muted-foreground">
              <strong class="text-foreground">{{ props.annullamento.motivo }}</strong>
              {{ props.annullamento.aiuto }}
            </p>
            <ul
              v-if="Object.keys(props.annullamento.impedimenti).length"
              class="list-inside list-disc pt-1 text-sm text-muted-foreground"
            >
              <li v-for="(quante, cosa) in props.annullamento.impedimenti" :key="cosa">
                {{ quante }} {{ cosa }}
              </li>
            </ul>
          </template>
        </CardContent>
      </Card>

      <div class="flex flex-wrap gap-2 border-t pt-4">
        <Link v-if="props.lotto.url_condominio" :href="props.lotto.url_condominio">
          <Button>Vai al condominio</Button>
        </Link>
        <a v-if="props.lotto.url_controlli && avvisi.length" :href="props.lotto.url_controlli">
          <Button variant="outline">Da controllare ({{ avvisi.length }})</Button>
        </a>
        <Link :href="route('import.index')">
          <Button variant="outline">Importa un altro condominio</Button>
        </Link>
      </div>
    </div>

    <ImportGuide v-model:open="mostraGuida" />
  </AppLayout>
</template>
