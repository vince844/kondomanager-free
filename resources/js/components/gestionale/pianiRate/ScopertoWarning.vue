<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, computed } from 'vue';
import BadgeRuolo from '@/components/gestionale/immobili/BadgeRuolo.vue';
import { AlertTriangle, ExternalLink } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { usePermission } from "@/composables/permissions";

/**
 * Uno scoperto ha tre forme, e prima della beta.48 questa schermata ne conosceva una sola.
 *
 * - `motivo` assente → **quota orfana**: l'unità c'è, ma nessun soggetto attivo a cui
 *   addebitarla. È il caso storico della v1.9.1, l'unico che questa tabella sapeva mostrare.
 * - `conto_senza_tabella` → il capitolo non ha nessuna tabella millesimale collegata.
 * - `tabella_senza_millesimi` → la tabella è collegata ma non ha immobili, o li ha tutti a zero.
 * - `ad_personam_senza_titolare` → una spesa di una sola unità senza nessun titolare di diritto
 *   reale a cui addebitarla (beta.29): prima si perdeva con un avviso nei log.
 * - `coefficienti_sotto_il_cento` → le tabelle collegate al capitolo dichiarano meno del 100%
 *   (beta.63). Non riguarda né un immobile né una tabella: **manca una tabella**, e quale sia lo
 *   sa solo l'amministratore. Senza un ramo suo cadeva nel caso storico e la riga consigliava di
 *   «censire le anagrafiche mancanti» — un consiglio che non c'entra niente e che manderebbe a
 *   cercare un difetto dove non c'è.
 *
 * Le ultime due **non riguardano un immobile**: `immobile_id` arriva `null`. Mostrandole con il
 * tracciato della prima si otteneva «Immobile #» seguito dal vuoto, un badge di ruolo vuoto e un
 * collegamento a `/immobili/null` — cioè un pulsante che non porta da nessuna parte, proprio
 * accanto a un messaggio che chiede di fare qualcosa.
 */
export interface ScopertoCents {
    immobile_id: number | null;
    immobile_nome: string | null;
    conto_id: number | null;
    conto_nome: string | null;
    riga_descrizione?: string | null;
    tabella_id?: number | null;
    tabella_nome?: string | null;
    importo: number; // in cents
    ruolo_richiesto: string | null;
    motivo?: string | null;
    /** `giorni_senza_titolare` (decisione 22): i giorni del periodo in cui nessuno del ruolo era in vigore. */
    giorni?: number | null;
    /** Un'opera si divide con i millesimi di un anno solo, quello della delibera: l'unità allora li aveva e oggi no (divisa in due dopo). */
    della_delibera?: { anno: string; millesimi: string } | null;
}

const props = defineProps<{
    scoperti: ScopertoCents[];
    processing?: boolean;
}>();

const emit = defineEmits<{
    (e: 'procedi', nota: string): void
}>();

const nota = ref('');
const { euro } = useCurrencyFormatter();
const { generatePath } = usePermission();

/**
 * ⚠️ **Due famiglie, in un avviso solo.** Le righe con `millesimo_non_compilato` non sono importi
 * non ripartibili: sono unità che hanno una riga in tabella e non hanno ancora un millesimo. Non
 * portano una cifra — quanto avrebbero dovuto pagare **non è calcolabile**, perché il numero che
 * serve è proprio quello che manca — e soprattutto la loro conseguenza è **opposta** a quella
 * degli scoperti veri.
 *
 * Scoperto vero: se procedi, quell'importo non entra nel piano e **le quote degli altri restano
 * corrette**. Millesimo non compilato: se procedi, quell'unità sparisce dal piano e **la sua
 * quota la pagano gli altri**. Dirlo con la stessa frase sarebbe una bugia, ed è la ragione per
 * cui l'intestazione qui sotto si sdoppia.
 */
const nonRipartibili = computed(() => props.scoperti.filter((s) => s.motivo !== 'millesimo_non_compilato'));
const senzaMillesimo = computed(() => props.scoperti.filter((s) => s.motivo === 'millesimo_non_compilato'));

const totaleScoperto = computed(() => nonRipartibili.value.reduce((acc, curr) => acc + curr.importo, 0));

/**
 * Cosa manca, in una riga, e cosa si deve fare per toglierlo di mezzo.
 *
 * La frase dell'azione è la parte che conta: la roadmap lo dice esplicitamente — *«il messaggio
 * deve nominare i capitoli e dire cosa fare, altrimenti la telefonata si sposta, non si toglie»*.
 */
const descrizione = (s: ScopertoCents): { cosa: string; azione: string } => {
    if (s.della_delibera) {
        return {
            cosa: `${s.immobile_nome ?? 'Un\'unità'}: nel ${s.della_delibera.anno} aveva ${s.della_delibera.millesimi} millesimi, e oggi non ne ha`,
            azione: `L'opera si divide con i millesimi del ${s.della_delibera.anno}. Per dividerla con quelli di oggi apri la tabella e premi «Usa questi anche per il ${s.della_delibera.anno}»; `
                + 'se no scrivi nell\'unità chi paga la sua quota',
        };
    }

    if (s.motivo === 'millesimo_non_compilato') {
        return {
            cosa: s.tabella_nome
                ? `${s.immobile_nome ?? 'Un\'unità'} non ha ancora un millesimo nella tabella «${s.tabella_nome}»`
                : `${s.immobile_nome ?? 'Un\'unità'} non ha ancora un millesimo`,
            azione: 'Compila il millesimo, oppure togli la riga se questa unità non partecipa',
        };
    }

    if (s.motivo === 'conto_senza_tabella') {
        return {
            cosa: 'Nessuna tabella millesimale collegata al capitolo',
            azione: 'Collega una tabella millesimale a questa voce di spesa',
        };
    }

    if (s.motivo === 'coefficienti_sotto_il_cento') {
        return {
            cosa: 'Le tabelle collegate al capitolo non arrivano al 100%',
            azione: 'Collega la tabella che manca, o alza la percentuale di quelle collegate',
        };
    }

    if (s.motivo === 'tabella_senza_millesimi') {
        return {
            cosa: s.tabella_nome
                ? `La tabella «${s.tabella_nome}» non ha millesimi utilizzabili`
                : 'La tabella collegata non ha millesimi utilizzabili',
            azione: 'Assegna gli immobili alla tabella e inserisci i millesimi',
        };
    }

    // Una spesa di una sola unità (la riga di fattura con l'immobile) che non ha nessun titolare
    // di diritto reale a cui andare: fino alla 1.11.0-beta.28 il motore la perdeva con un
    // avviso nei log e il piano si generava senza. Ora si ferma qui, come gli altri (beta.29).
    if (s.motivo === 'ad_personam_senza_titolare') {
        return {
            cosa: `${s.immobile_nome ?? 'Un\'unità'} ha una spesa a suo carico ma nessun proprietario, nudo proprietario o usufruttuario attivo`,
            azione: 'Registra il titolare dell\'unità, oppure togli l\'immobile dalla riga di fattura se la spesa è di tutti',
        };
    }

    // Decisione 22 (B2): il proprietario è uscito e nessuno gli è succeduto per una parte del periodo — la
    // parte è di nessuno, e il programma non sceglie chi la paga.
    if (s.motivo === 'giorni_senza_titolare') {
        return {
            cosa: `${s.immobile_nome ?? 'Un\'unità'}: per ${s.giorni ?? '?'} giorni del periodo di competenza nessun titolare è in vigore (chi è uscito non ha un successore registrato)`,
            azione: 'Registra il passaggio a chi è entrato (Titolari → «Registra passaggio»); se il nuovo proprietario lo è dalla vendita, correggi la sua data di inizio; se l\'unità è davvero rimasta senza titolare, procedi con una nota: la parte resta scoperta',
        };
    }

    // I titolari ci sono, ma nessuno copre un giorno dei tratti di competenza della voce (B2, S4).
    if (s.motivo === 'titolari_fuori_competenza') {
        return {
            cosa: `${s.immobile_nome ?? 'Un\'unità'}: nessun titolare del ruolo richiesto è in vigore nei giorni di competenza di questa voce`,
            azione: 'Controlla le date dei titolari e i tratti di competenza della voce; se è così, procedi con una nota',
        };
    }

    return {
        cosa: s.immobile_nome ?? 'Unità senza soggetto',
        azione: 'Censisci le anagrafiche mancanti su questa unità',
    };
};

/**
 * Dove si va a sistemare. `null` quando non c'è una destinazione costruibile.
 *
 * ⚠️ **`conto_senza_tabella` non ha collegamento, ed è una scelta.** La pagina in cui si collega
 * una tabella a un capitolo è `.../esercizi/{esercizio}/piani-conti/{pianoConto}/conti`, e il
 * payload dello scoperto non porta né l'esercizio né il piano dei conti. Indovinarli
 * produrrebbe un pulsante che porta altrove — peggio di nessun pulsante, perché sembra una
 * strada. La riga dice comunque quale capitolo e cosa fare.
 *
 * Si chiude quando arriva l'avviso preventivo sui capitoli del piano (§7.4 di
 * `docs/validatore_coerenza_millesimi.md`): quella schermata quegli id ce li ha già.
 */
const destinazione = (s: ScopertoCents): string | null => {
    if (s.motivo === 'millesimo_non_compilato' || s.motivo === 'tabella_senza_millesimi') {
        return s.tabella_id
            ? generatePath('gestionale/:condominio/tabelle/' + s.tabella_id + '/quote')
            : null;
    }

    if (s.motivo === 'conto_senza_tabella') {
        return null;
    }

    return s.immobile_id
        ? generatePath('gestionale/:condominio/immobili/' + s.immobile_id)
        : null;
};

const etichettaDestinazione = (s: ScopertoCents): string =>
    s.motivo === 'tabella_senza_millesimi' || s.motivo === 'millesimo_non_compilato'
        ? 'Millesimi'
        : 'Anagrafiche';

const canProceed = computed(() => nota.value.trim().length >= 10);

const handleProcedi = () => {
    if (canProceed.value) {
        emit('procedi', nota.value.trim());
    }
};
</script>

<template>
  <div class="rounded-lg border-2 border-amber-300 bg-amber-50 shadow-sm overflow-hidden mt-6 mb-6">
    <div class="p-4 border-b border-amber-200 bg-amber-100/50 flex items-start gap-3">
      <AlertTriangle class="w-6 h-6 text-amber-600 shrink-0 mt-0.5" />
      <div>
        <h3 class="font-bold text-amber-900 text-base">
          Attenzione: c'è qualcosa da sistemare prima di generare il piano
        </h3>

        <!--
          ⚠️ Due paragrafi e non uno, perché le due conseguenze sono **opposte** e una frase sola
          sarebbe falsa per metà delle righe. Vedi la nota su `nonRipartibili` / `senzaMillesimo`.
        -->
        <p v-if="nonRipartibili.length" class="text-sm text-amber-800 mt-1">
          <strong>{{ nonRipartibili.length }} {{ nonRipartibili.length === 1 ? 'importo non ripartibile' : 'importi non ripartibili' }}</strong>
          (totale {{ euro(totaleScoperto) }}): non sono addebitabili a nessuno perché manca il soggetto,
          la tabella millesimale o i millesimi. Se procedi, il piano rate <strong>non li conterrà</strong>
          — le quote degli altri condòmini restano corrette.
        </p>

        <p v-if="senzaMillesimo.length" class="text-sm text-amber-800 mt-1">
          <strong>{{ senzaMillesimo.length }} {{ senzaMillesimo.length === 1 ? 'unità senza millesimo' : 'unità senza millesimo' }}</strong>:
          {{ senzaMillesimo.length === 1 ? 'ha' : 'hanno' }} una riga nella tabella millesimale ma il valore
          è ancora vuoto. Se procedi, {{ senzaMillesimo.length === 1 ? 'quell\'unità sparisce' : 'quelle unità spariscono' }}
          dal piano — non {{ senzaMillesimo.length === 1 ? 'riceve' : 'ricevono' }} nemmeno una riga da € 0,00 —
          e <strong>la {{ senzaMillesimo.length === 1 ? 'sua quota la pagano' : 'loro quota la pagano' }} gli altri condòmini</strong>.
        </p>

        <!--
          ⚠️ **La finestra per rimediare si chiude, e va detto qui.** Segnalato da Vincenzo leggendo
          l'avviso: «se oggi non ho i millesimi e creo il piano rate, poi non posso ricrearlo se ho
          già degli incassi». È esatto — `PianoRateGenerationController` blocca il ricalcolo su due
          condizioni: rate con incassi registrati («Annulla prima gli incassi») e rate già emesse in
          contabilità («Annulla prima le emissioni»).
          Senza questa riga l'avviso descriveva la conseguenza ma non la sua **reversibilità**, che
          è l'informazione che serve per decidere: procedere è una scelta che si può disfare oggi e
          non più dopo il primo incasso.
        -->
        <p v-if="senzaMillesimo.length" class="text-sm text-amber-800 mt-2">
          <strong>Finché non emetti le rate e non arriva il primo incasso</strong>, puoi compilare i
          millesimi mancanti e rigenerare il piano. Dopo, il ricalcolo si blocca: per correggerlo
          dovresti prima annullare gli incassi o le emissioni.
        </p>
      </div>
    </div>

    <div class="p-0 overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-amber-100/30 text-amber-900 text-xs uppercase font-semibold">
          <tr>
            <th class="px-4 py-2">Cosa manca</th>
            <th class="px-4 py-2">Voce di spesa</th>
            <th class="px-4 py-2">Ruolo atteso</th>
            <th class="px-4 py-2 text-right">Importo</th>
            <th class="px-4 py-2 text-center">Azione</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-amber-100 bg-white/50">
          <tr v-for="(scoperto, index) in scoperti" :key="index" class="hover:bg-amber-50/50 align-top">
            <td class="px-4 py-2">
              <div class="font-medium text-slate-900">{{ descrizione(scoperto).cosa }}</div>
              <div class="text-[11px] text-slate-600 mt-0.5">{{ descrizione(scoperto).azione }}</div>
            </td>
            <td class="px-4 py-2 text-slate-700">{{ scoperto.conto_nome ?? scoperto.riga_descrizione ?? '—' }}</td>
            <td class="px-4 py-2">
              <!-- Il ruolo esiste solo per la quota orfana: sulle altre due forme il badge
                   sarebbe una cornice vuota, che si legge come un dato mancante. -->
              <!-- ⚠️ Qui i colori erano una terza copia della stessa mappa, e **in disaccordo con
                   le altre due**: l'inquilino era blu qui e verde nella scheda dell'unità, e
                   `nuda_proprietario` non c'era affatto. Un amministratore che legge lo stesso
                   ruolo in due colori diversi deve reimparare il vocabolario a ogni schermata.
                   Ora è lo stesso componente del resto del gestionale. -->
              <BadgeRuolo v-if="scoperto.ruolo_richiesto" :ruolo="scoperto.ruolo_richiesto" taglia="md" tema="chiaro" />
              <span v-else class="text-slate-400 text-xs">—</span>
            </td>
            <!-- `euro()` ha `fromCents: true` come default e la conversione la fa da sé: qui
                 c'era un `/ 100` che divideva una seconda volta, e € 24.741,60 di scoperto
                 comparivano come € 247,42. Preesistente, trovato dal primo test di questo
                 componente. Gli altri due chiamanti che pre-dividono — PianiRateNew ed
                 EstrattoContoAnagrafica — istanziano `fromCents: false` e sono corretti. -->
            <!--
              ⚠️ Un trattino e non «€ 0,00»: zero euro è un importo, e qui l'importo **non esiste**
              — dipende dal millesimo che manca. Scrivere una cifra darebbe per calcolato ciò che
              non lo è.
            -->
            <td class="px-4 py-2 text-right font-medium text-amber-700">
              <span v-if="scoperto.motivo === 'millesimo_non_compilato'" class="text-slate-400">—</span>
              <span v-else>{{ euro(scoperto.importo) }}</span>
            </td>
            <td class="px-4 py-2 text-center">
              <a v-if="destinazione(scoperto)" :href="destinazione(scoperto)!" target="_blank"
                 class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 transition-colors">
                {{ etichettaDestinazione(scoperto) }} <ExternalLink class="w-3 h-3" />
              </a>
              <span v-else class="text-slate-400 text-xs">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="p-4 bg-amber-50 border-t border-amber-200 space-y-4">
      <div class="space-y-2">
        <label for="nota_scoperti" class="block text-sm font-semibold text-amber-900">
          Cosa vuoi fare?
        </label>
        <p class="text-xs text-amber-700">Se vuoi procedere comunque addossando la differenza, specifica una motivazione (min. 10 caratteri) che verrà salvata nello storico.</p>
        <!-- Il testo diceva «correggi l'anagrafica»: vero per la quota orfana, falso per le
             altre due forme, dove il rimedio è la tabella millesimale. Ogni riga dice già il
             suo rimedio nella colonna «Cosa manca»: qui resta solo ciò che vale per tutte. -->
        <p class="text-xs font-semibold text-amber-800">
          Attenzione: una volta emesse le rate, Ricalcola non potrà più recuperare questi importi. Se vuoi includerli, correggi prima di emettere quanto indicato qui sopra.
        </p>
        <div class="flex flex-col sm:flex-row gap-3 items-start sm:items-center">
          <Input 
            id="nota_scoperti"
            v-model="nota"
            placeholder="Es: tabella millesimale in approvazione, la collego prima del consuntivo..."
            class="flex-1 bg-white border-amber-300 focus-visible:ring-amber-500"
            :disabled="processing"
            @keyup.enter="handleProcedi"
          />
          <Button 
            type="button" 
            @click="handleProcedi" 
            :disabled="!canProceed || processing"
            class="shrink-0 bg-amber-600 hover:bg-amber-700 text-white font-bold"
          >
            {{ processing ? 'Generazione in corso...' : 'Procedi comunque' }}
          </Button>
        </div>
        <p v-if="nota.length > 0 && !canProceed" class="text-xs text-amber-600 font-medium">
          La motivazione è troppo breve ({{ nota.length }}/10 caratteri).
        </p>
      </div>
    </div>
  </div>
</template>
