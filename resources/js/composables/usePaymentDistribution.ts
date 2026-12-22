// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref } from 'vue';
import type { Rata, BilancioFinale } from '@/types/gestionale/rata';

export function usePaymentDistribution() {
    const rawRateList = ref<Rata[]>([]);
    const loadingRate = ref(false);
    const mode = ref<'auto' | 'manual'>('auto');
    const priorityRataId = ref<number | null>(null);
    /**
     * Le rate del collegamento, tutte (id di `rate`, le rate padre, nell'ordine del collegamento): la segnalazione di più rate dal portale
     * (1.13.0-beta.6, Coda 1054) porta `prefill_rate_ids`. `priorityRataId` resta la prima, per chi legge solo quella. Con una rata sola la
     * lista ha quella e basta, e la pagina fa come prima.
     */
    const priorityRataIds = ref<number[]>([]);

    const parseMoney = (val: any) => { 
        if (typeof val === 'number') return val;
        if (!val) return 0;
        let str = String(val).replace('€', '').trim();
        if (str.includes(',')) {
            str = str.replace(/\./g, '');
            str = str.replace(',', '.');
        }
        return parseFloat(str.replace(/[^\d.-]/g, '')) || 0; 
    };
    
    /** Una rata sola (o nessuna): anche la lista torna a quella sola, così chi spegne il collegamento spegne tutte le rate. */
    const setPriorityRataId = (id: number | null) => { priorityRataId.value = id; priorityRataIds.value = id === null ? [] : [id]; };

    /** Le rate del collegamento: la prima diventa anche `priorityRataId`. Una lista vuota spegne il collegamento. */
    const setPriorityRataIds = (ids: number[]) => {
        const pulite = [...new Set(ids.filter(id => Number.isInteger(id) && id > 0))];
        priorityRataIds.value = pulite;
        priorityRataId.value = pulite[0] ?? null;
    };

    /**
     * Le righe da mostrare e da riempire, copiate, nell'ordine in cui le manda il server: l'ordine che il programma propone (decisione 218,
     * `OrdineImputazione`: per scadenza, emesse o no; a pari scadenza la rata 0, poi le emesse, poi le bozze). Il browser non riordina: il
     * riparto automatico paga dalla prima riga, e il salvataggio rifà lo stesso calcolo. Il filtro per gestione toglie righe e lascia l'ordine.
     */
    const getRateListByGestione = (gestioneId: number | null) => {
        if (!rawRateList.value) return [];
        
        let list = [...rawRateList.value].map(r => ({...r}));
        
        if (gestioneId) {
            list = list.filter(r => r.gestione_id === gestioneId);
        }

        return list;
    };

    const getTotalAllocato = (rateList: Rata[]) => rateList.reduce((sum, r) => sum + parseMoney(r.da_pagare), 0);
    const getTotaleDebito = (rateList: Rata[]) => rateList.reduce((sum, r) => sum + parseMoney(r.residuo), 0);
    
    const getBilancioFinale = (totaleDebito: number, importoTotale: number): BilancioFinale => {
        const differenza = totaleDebito - importoTotale;
        if (differenza > 0.01) return { label: 'Residuo:', value: differenza, class: 'text-red-600 bg-red-50 border-red-200 dark:text-red-400 dark:bg-red-950/30 dark:border-red-900/60' };
        else if (differenza < -0.01) return { label: 'Credito:', value: Math.abs(differenza), class: 'text-emerald-600 bg-emerald-50 border-emerald-200 dark:text-emerald-400 dark:bg-emerald-950/30 dark:border-emerald-900/60' };
        else return { label: 'Saldo:', value: 0, class: 'text-gray-600 bg-gray-50 border-gray-200 dark:text-slate-300 dark:bg-slate-800/40 dark:border-slate-700' };
    };

    const distributeGreedy = (rateList: Rata[], importoTotaleEuro: number) => {
        let budgetCents = Math.round(importoTotaleEuro * 100);

        rateList.forEach(r => {
            const residuoCents = Math.round(parseMoney(r.residuo) * 100);

            // Le righe di credito (residuo negativo) sono gestite a parte
            // dalla distribuzione: non vanno azzerate né deselezionate qui.
            if (residuoCents < 0) return;

            r.da_pagare = 0;
            r.selezionata = false;

            if (residuoCents <= 0) return;

            const allocabileCents = Math.min(budgetCents, residuoCents);
            
            r.da_pagare = allocabileCents / 100;
            r.selezionata = r.da_pagare > 0;

            budgetCents -= allocabileCents;
            if (budgetCents < 0) budgetCents = 0;
        });

        return budgetCents / 100;
    };

    /**
     * L'anticipo che resta dopo aver applicato l'incasso ai debiti.
     *
     * ⚠️ `importoTotale` è il **CONTANTE**, mai contante + credito. La somma degli allocati è
     * algebrica — le righe di credito portano un `da_pagare` negativo — quindi il credito è
     * già dentro `alloc` e sommarlo di nuovo qui lo conta due volte. Il conto sbagliato era
     * `contante + 2·credito − allocato`, e non restava a schermo: il server ricontrolla
     * `importo_totale === somma_algebrica + eccedenza` e su discordanza rifiuta.
     *
     * Il contratto è fissato da `usePaymentDistribution.test.ts`, perché la firma da sola non
     * lo dice e la prima volta è già costata una pagina 500.
     */
    const calculateExcess = (rateList: Rata[], contanteEuro: number) => {
        const tot = parseFloat(String(contanteEuro)) || 0;
        const alloc = rateList.reduce((s, r) => s + parseMoney(r.da_pagare), 0);
        return Math.max(0, parseFloat((tot - alloc).toFixed(2)));
    };

    /**
     * Quanto credito impiegare davvero: quello che il contante lascia scoperto, mai di più.
     *
     * Serve **prima** di distribuire, non dopo. Il ramo automatico costruiva il budget con
     * tutto il credito disponibile (`contante + creditoDisponibile`) e prendeva per eccedenza
     * l'avanzo del greedy: con 300 di credito, zero contante e 100 di debito l'avanzo era 200,
     * che finivano nel campo eccedenza come **anticipo**. Ma quei 200 non sono entrati da
     * nessuna parte — sono credito che resta dov'è. Impegnando prima il solo credito
     * necessario, il budget è esatto e l'avanzo torna a essere ciò che dice di essere: il
     * contante che sopravanza i debiti.
     */
    const creditoNecessario = (rateList: Rata[], contanteEuro: number, creditoDisponibileEuro: number) => {
        const debiti = rateList.reduce((s, r) => {
            const residuo = parseMoney(r.residuo);
            return residuo > 0 ? s + residuo : s;
        }, 0);

        const scoperto = Math.max(0, debiti - (parseFloat(String(contanteEuro)) || 0));

        return parseFloat(Math.min(creditoDisponibileEuro, scoperto).toFixed(2));
    };

    const onManualChange = (rata: Rata, val: string) => {
        if (mode.value === 'auto') return;
        let amount = parseMoney(val);
        const res = parseMoney(rata.residuo);
        if (amount > res) amount = res;
        rata.da_pagare = amount; 
        rata.selezionata = amount > 0;
    };

    const resetAllocation = (rateList: Rata[]) => { 
        mode.value = 'manual'; 
        rateList.forEach(r => { r.da_pagare = 0; r.selezionata = false; }); 
    };

    const pagaTutto = (rateList: Rata[]) => { 
        mode.value = 'manual'; let somma = 0; 
        rateList.forEach(r => { 
            const res = parseMoney(r.residuo);
            if (res > 0) { r.da_pagare = res; r.selezionata = true; somma += res; } 
            else { r.da_pagare = 0; r.selezionata = false; } 
        }); return parseFloat(somma.toFixed(2)); 
    };

    /**
     * Le righe che il server dice scadute (`scaduta`: la data, emesse o no) e gli interessi e le spese addebitati alla persona che
     * l'ordine proposto mette prima del capitale (`in_testa`: scaduti o del giorno). Sono la testa dell'ordine: pagarle non lascia
     * aperta davanti a loro una riga che l'ordine mette prima. Un accessorio che scade più avanti sta fra le rate da scadere.
     */
    const pagaScadute = (rateList: Rata[], versamentoAccordo = false) => { 
        mode.value = 'manual'; 
        let somma = 0; 
        rateList.forEach(r => { 
            // Con un accordo di rientro in corso la parte coperta esce dall'ordine: «Paga scadute» paga la parte fuori; con «Versamento
            // dell'accordo» paga la parte dentro.
            const inAccordo = Math.min(Math.max(0, parseMoney(r.residuo)), r.in_accordo ?? 0);
            const res = parseFloat((versamentoAccordo ? inAccordo : parseMoney(r.residuo) - inAccordo).toFixed(2));
            if ((r.scaduta === true || r.in_testa === true || (versamentoAccordo && inAccordo > 0)) && res > 0) { 
                r.da_pagare = res; 
                r.selezionata = true; 
                somma += res; 
            } else { 
                r.da_pagare = 0; 
                r.selezionata = false; 
            } 
        }); 
        return parseFloat(somma.toFixed(2)); 
    };

    const syncFormData = (rateList: Rata[]) => [...rateList]
        .filter(r => r.selezionata && parseMoney(r.da_pagare) !== 0) // 🟢 FIX: Include i negativi
        .map(r => ({ rata_id: r.id, importo: parseMoney(r.da_pagare) }));

    return { 
        rawRateList, 
        loadingRate, 
        mode, 
        priorityRataId, // 🟢 FIX: Esportato correttamente
        setPriorityRataId, 
        priorityRataIds,
        setPriorityRataIds,
        getRateListByGestione, 
        getTotalAllocato, 
        getTotaleDebito, 
        getBilancioFinale, 
        distributeGreedy,
        calculateExcess,
        creditoNecessario,
        onManualChange, 
        resetAllocation, 
        pagaTutto, 
        pagaScadute, 
        syncFormData 
    };
}