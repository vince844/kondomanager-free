// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole delle segnalazioni nel portale (compito 5, fase 1): `resources/js/lib/portale/segnalazioni.ts`. Funzioni pure,
 * più le quattro richieste, che partono solo da qui e solo verso gli indirizzi ricevuti nei dati.
 *
 * Le date:
 * - `giornoCorto(giorno, oggi)`: «03/11» nello stesso anno di `oggi`, «28/10/2025» in un altro anno;
 * - `aggiornataIl(giorno, oggi)`: `portale.segnalazioni.oggi` se è oggi, altrimenti `giornoCorto`;
 * - `oraBreve(ora)`: «9» da «09:00», «14:30» da «14:30», «9:05» da «09:05»; `''` da `null`.
 * Le parole:
 * - `doveBreve(dove)`: `portale.segnalazioni.dove_breve.<dove>`; `''` per `null` e per `altro` (non dice niente in più);
 * - `testoDelSommario(riga, oggi)`: «Dal 03/11», o con l'autore «Dal 03/11, di Lucia Bianchi», poi ` · ` e il luogo breve se c'è;
 * - `testoDelPunto(intervento, ultimaTappa, oggi)`: «A che punto è». Con l'intervento fissato, l'intervento (`punto.intervento`
 *   o `punto.intervento_chi`, con o senza l'ora; con chi interviene la prima lettera maiuscola); altrimenti l'ultima tappa
 *   (`punto.<tipo>`; la portata in assemblea con il giorno dell'assemblea; deliberata con il giorno e l'esito in parole);
 * - `testoDelProssimo(prossimo, oggi)`: «l'assemblea del 15/12», «l'intervento del 28/11, alle 9»;
 * - `siglaDi(nome)`: le iniziali delle prime due parole, maiuscole («LB»).
 * I filtri:
 * - `parametriDelFiltro(scelto, filtri)`: ciò che l'elenco manda a `route('user.segnalazioni.index')`: `condominio` (se c'è),
 *   `scheda`, `stato`, e `cerca` solo se non è vuota (senza spazi ai lati).
 * Le richieste (`router` di Inertia, con `preserveScroll`):
 * - `mandaLaSegnalazione(url, dati, opzioni)`: `router.post(url, …)`; senza foto la chiave `allegati` non si manda e
 *   `forceFormData` è falso;
 * - `mandaIlCommento(url, corpo, opzioni)`: `router.post(url, { corpo }, { only: ['segnalazione', 'flash'] … })`, il testo senza spazi ai lati;
 * - `eliminaIlCommento(url, opzioni)`: `router.delete(url, { only: ['segnalazione', 'flash'] … })`;
 * - `aggiungiLeFoto(url, file, opzioni)`: `router.post(url, { allegati: file }, { forceFormData: true, only: ['segnalazione', 'flash'] … })`;
 * - giro di correzioni 1 (decisioni 702 e 703): `modificaIlCommento(url, corpo, opzioni)`: `router.patch(url, { corpo }, { only:
 *   ['segnalazione', 'flash'] … })`, il testo senza spazi ai lati; `eliminaIlFile(url, opzioni)`: `router.delete(url, { only: ['segnalazione', 'flash'] … })`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/vue3';
import { segnalazioneNellElenco } from './casiDiProva';
import type { TappaDellaSegnalazione } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

const {
    aggiornataIl,
    aggiungiLeFoto,
    badgeDellaSegnalazione,
    doveBreve,
    eliminaIlCommento,
    eliminaIlFile,
    giornoCorto,
    mandaIlCommento,
    mandaLaSegnalazione,
    modificaIlCommento,
    numeriDellaSegnalazione,
    oraBreve,
    parametriDelFiltro,
    passiDellaSegnalazione,
    siglaDi,
    testoDellAssemblea,
    testoDelProssimo,
    testoDelPunto,
    testoDelSommario,
    tonoDellaPriorita,
} = await import('./segnalazioni');

const OGGI = '2026-11-22';
const tappa = (tipo: TappaDellaSegnalazione['tipo'], giorno: string, altro: Partial<TappaDellaSegnalazione> = {}): TappaDellaSegnalazione => ({
    tipo, giorno, mese: 'nov', foto: null, punto: null, assemblea: null, esito: null, nota: null, ...altro,
});

describe('le date', () => {
    test('il giorno corto: senza l\'anno nell\'anno di oggi, con l\'anno negli altri', () => {
        expect(giornoCorto('2026-11-03', OGGI)).toBe('03/11');
        expect(giornoCorto('2026-02-10', OGGI)).toBe('10/02');
        expect(giornoCorto('2025-10-28', OGGI)).toBe('28/10/2025');
    });

    test('«Aggiornata»: «oggi», o il giorno corto', () => {
        expect(aggiornataIl('2026-11-22', OGGI)).toBe('portale.segnalazioni.oggi');
        expect(aggiornataIl('2026-11-21', OGGI)).toBe('21/11');
        expect(aggiornataIl('2025-12-30', OGGI)).toBe('30/12/2025');
    });

    test('l\'ora breve, come la direbbe il condòmino', () => {
        expect(oraBreve('09:00')).toBe('9');
        expect(oraBreve('14:30')).toBe('14:30');
        expect(oraBreve('09:05')).toBe('9:05');
        expect(oraBreve('00:00')).toBe('0');
        expect(oraBreve(null)).toBe('');
    });
});

describe('le parole della riga', () => {
    test('il luogo breve; niente per «altro» e senza il luogo', () => {
        expect(doveBreve('ingresso')).toBe('portale.segnalazioni.dove_breve.ingresso');
        expect(doveBreve('casa_mia')).toBe('portale.segnalazioni.dove_breve.casa_mia');
        expect(doveBreve('altro')).toBe('');
        expect(doveBreve(null)).toBe('');
    });

    test('il sommario: da quando, di chi (solo per gli altri) e dove', () => {
        expect(testoDelSommario(segnalazioneNellElenco(990933), OGGI)).toBe(
            'portale.segnalazioni.dal {"giorno":"03/11"} · portale.segnalazioni.dove_breve.ingresso',
        );
        expect(testoDelSommario(segnalazioneNellElenco(990938), OGGI)).toBe(
            'portale.casa.invio.da_giorni_fa#3 {"nome":"Lucia Bianchi","count":3} · portale.segnalazioni.dove_breve.ingresso',
        );
        expect(testoDelSommario(segnalazioneNellElenco(990931), OGGI)).toBe('portale.segnalazioni.dal {"giorno":"10/11"}');
        // Degli altri, senza il nome quando lo studio non lo mostra.
        expect(testoDelSommario(segnalazioneNellElenco(990941), OGGI)).toBe(
            'portale.segnalazioni.dal {"giorno":"21/11"} · portale.segnalazioni.dove_breve.ascensore',
        );
    });

    test('la sigla di chi scrive: le iniziali delle prime due parole', () => {
        expect(siglaDi('Lucia Bianchi')).toBe('LB');
        expect(siglaDi('mario rossi bianchi')).toBe('MR');
        expect(siglaDi('Anna')).toBe('A');
        expect(siglaDi('  ')).toBe('');
    });
});

describe('«A che punto è»', () => {
    test('l\'ultima tappa, in parole', () => {
        expect(testoDelPunto(null, tappa('segnalata', '2026-11-22', { foto: 0 }), OGGI)).toBe('portale.segnalazioni.punto.segnalata');
        expect(testoDelPunto(null, tappa('presa_in_carico', '2026-11-11'), OGGI)).toBe('portale.segnalazioni.punto.presa_in_carico');
        expect(testoDelPunto(null, tappa('lavori_ordinati', '2026-10-10'), OGGI)).toBe('portale.segnalazioni.punto.lavori_ordinati {"giorno":"10/10"}');
        expect(testoDelPunto(null, tappa('chiusa', '2026-11-21'), OGGI)).toBe('portale.segnalazioni.punto.chiusa {"giorno":"21/11"}');
    });

    test('portata in assemblea: il punto e il giorno dell\'assemblea, non quello della tappa', () => {
        expect(testoDelPunto(null, segnalazioneNellElenco(990933).ultima_tappa, OGGI)).toBe(
            'portale.segnalazioni.punto.portata_in_assemblea {"punto":4,"giorno":"15/12"}',
        );
        // Senza l'assemblea (non dovrebbe succedere): la frase della strada, con il solo punto.
        expect(testoDelPunto(null, tappa('portata_in_assemblea', '2026-11-20', { punto: 4 }), OGGI)).toBe(
            'portale.com_e_andata.tappe.portata_in_assemblea {"punto":4}',
        );
    });

    test('deliberata: il giorno e l\'esito in parole', () => {
        expect(testoDelPunto(null, tappa('deliberata', '2026-03-20', { punto: 3, esito: 'approvata' }), OGGI)).toBe(
            'portale.segnalazioni.punto.deliberata {"giorno":"20/03","esito":"portale.assemblee.esiti_testo.approvata"}',
        );
    });

    test('con l\'intervento fissato vale l\'intervento, con chi interviene e l\'ora se ci sono', () => {
        // La maiuscola va sulla prima lettera della frase già tradotta («L'idraulico passa…»): con il `trans` finto di questo
        // test la frase comincia con la chiave, e la maiuscola cade lì.
        const riga = segnalazioneNellElenco(990935);
        const testo = testoDelPunto(riga.intervento, riga.ultima_tappa, OGGI);
        expect(testo).toBe('Portale.segnalazioni.punto.intervento_chi {"chi":"l\'idraulico","giorno":"28/11","ora":"9"}');
        const ascensore = segnalazioneNellElenco(990941);
        expect(testoDelPunto(ascensore.intervento, ascensore.ultima_tappa, OGGI)).toBe(
            'Portale.segnalazioni.punto.intervento_chi_senza_ora {"chi":"il tecnico dell\'ascensore","giorno":"23/11"}',
        );
        expect(testoDelPunto({ giorno: '2026-11-26', ora: '14:30', chi: null }, riga.ultima_tappa, OGGI)).toBe(
            'portale.segnalazioni.punto.intervento {"giorno":"26/11","ora":"14:30"}',
        );
        expect(testoDelPunto({ giorno: '2026-11-26', ora: null, chi: null }, riga.ultima_tappa, OGGI)).toBe(
            'portale.segnalazioni.punto.intervento_senza_ora {"giorno":"26/11"}',
        );
    });

    test('il prossimo passo della scheda', () => {
        expect(testoDelProssimo({ tipo: 'assemblea', giorno: '2026-12-15', ora: null }, OGGI)).toBe(
            'portale.segnalazioni.scheda.prossimo_assemblea {"giorno":"15/12"}',
        );
        expect(testoDelProssimo({ tipo: 'intervento', giorno: '2026-11-28', ora: '09:00' }, OGGI)).toBe(
            'portale.segnalazioni.scheda.prossimo_intervento {"giorno":"28/11","ora":"9"}',
        );
        expect(testoDelProssimo({ tipo: 'intervento', giorno: '2027-01-08', ora: null }, OGGI)).toBe(
            'portale.segnalazioni.scheda.prossimo_intervento_senza_ora {"giorno":"08/01/2027"}',
        );
    });
});

describe('la priorità dello studio (decisione 706)', () => {
    test('il tono di ogni livello: grigio, azzurro, ambra, rosso', () => {
        expect(tonoDellaPriorita('bassa')).toBe('neutro');
        expect(tonoDellaPriorita('media')).toBe('informazione');
        expect(tonoDellaPriorita('alta')).toBe('attenzione');
        expect(tonoDellaPriorita('urgente')).toBe('critico');
    });
});

describe('i filtri dell\'elenco', () => {
    test('il palazzo, la scheda, lo stato; la ricerca solo se c\'è', () => {
        expect(parametriDelFiltro(6, { scheda: 'tue', stato: 'aperte', cerca: '' })).toEqual({ condominio: 6, scheda: 'tue', stato: 'aperte' });
        expect(parametriDelFiltro(6, { scheda: 'palazzo', stato: 'tutte', cerca: '  cancello ' })).toEqual({
            condominio: 6, scheda: 'palazzo', stato: 'tutte', cerca: 'cancello',
        });
        expect(parametriDelFiltro(null, { scheda: 'tue', stato: 'risolte', cerca: '   ' })).toEqual({ scheda: 'tue', stato: 'risolte' });
        // Tappa 14: l'ordine solo se non è «Più recenti»; la casella «In lavorazione».
        expect(parametriDelFiltro(6, { scheda: 'tue', stato: 'in_lavorazione', cerca: '', ordine: 'vecchie' })).toEqual({
            condominio: 6, scheda: 'tue', stato: 'in_lavorazione', ordine: 'vecchie',
        });
        expect(parametriDelFiltro(6, { scheda: 'tue', stato: 'tutte', cerca: '', ordine: 'recenti' })).toEqual({ condominio: 6, scheda: 'tue', stato: 'tutte' });
    });
});

describe('la scheda nell\'elenco (tappa 14)', () => {
    test('i badge: lo stato con il pallino, la priorità con i colori dello studio, il luogo grigio', () => {
        const badge = badgeDellaSegnalazione({ stato: 'in_lavorazione', priorita: 'urgente', dove: 'scale' });
        expect(badge.map((b) => [b.chiave, b.testo])).toEqual([
            ['stato', 'portale.segnalazioni.stati.in_lavorazione'],
            ['priorita', 'portale.segnalazioni.priorita.urgente'],
            ['dove', 'portale.segnalazioni.dove.scale'],
        ]);
        expect(badge[0].pallino).toBe('bg-amber-500');
        expect(badge[1].classi).toContain('bg-red-50');
        expect(badge[2].classi).toContain('bg-slate-100');
        expect(badgeDellaSegnalazione({ stato: 'aperta', priorita: 'media', dove: null }).map((b) => b.classi.split(' ')[1])).toEqual(['bg-emerald-50', 'bg-sky-50']);
    });

    test('una tua segnalazione che aspetta lo studio: «Da approvare» in ambra prima dello stato; approvata e non pubblicata lo dice', () => {
        const segni = (non_uscita: 'da_approvare' | 'bozza' | null) =>
            badgeDellaSegnalazione({ stato: 'aperta', priorita: 'media', dove: null, non_uscita }).map((b) => [b.testo, b.classi.split(' ')[1]]);
        expect(segni('da_approvare')[0]).toEqual(['portale.elenco.da_approvare', 'bg-amber-50']);
        expect(segni('da_approvare')[1][0]).toBe('portale.segnalazioni.stati.aperta');
        expect(segni('bozza')[0]).toEqual(['portale.elenco.non_pubblicata', 'bg-amber-50']);
        expect(segni(null)[0][0]).toBe('portale.segnalazioni.stati.aperta');
    });

    test('i tre passi: inviata sempre fatta; presa in carico dal giorno o dallo stato; risolta solo se chiusa, con il giorno', () => {
        const aperta = passiDellaSegnalazione({ giorno: '2026-12-17', stato: 'aperta', autore: null, passi: { presa_in_carico: null, chiusa: null, assemblea: null } }, '2026-12-18');
        expect(aperta.map((p) => [p.chiave, p.fatto])).toEqual([['inviata', true], ['presa_in_carico', false], ['risolta', false]]);
        expect(aperta[0].testo).toBe('portale.segnalazioni.passi.inviata {"giorno":"17/12"}');

        const delVicino = passiDellaSegnalazione({ giorno: '2026-12-17', stato: 'chiusa', autore: 'Luigi Verdi', passi: { presa_in_carico: '2026-12-17', chiusa: '2026-12-18', assemblea: null } }, '2026-12-18');
        expect(delVicino[0]).toMatchObject({ testo: 'portale.segnalazioni.passi.inviata_da {"nome":"Luigi Verdi","giorno":"17/12"}', nome: 'Luigi Verdi' });
        expect(delVicino[1].testo).toBe('portale.segnalazioni.passi.presa_in_carico_il {"giorno":"17/12"}');
        expect(delVicino[2]).toMatchObject({ testo: 'portale.segnalazioni.passi.risolta_il {"giorno":"18/12"}', fatto: true });

        // Decisione 1488: presa in carico prima delle colonne nuove, senza giorno ma fatta.
        const diPrima = passiDellaSegnalazione({ giorno: '2025-03-01', stato: 'in_lavorazione', autore: null }, '2026-12-18');
        expect(diPrima[0].testo).toBe('portale.segnalazioni.passi.inviata {"giorno":"01/03/2025"}');
        expect(diPrima[1]).toMatchObject({ testo: 'portale.segnalazioni.passi.presa_in_carico', fatto: true });
    });

    test('sotto il titolo «Approvata, punto 4», o «In assemblea, punto 4» prima del voto; i numeri del piede', () => {
        expect(testoDellAssemblea({ passi: { presa_in_carico: null, chiusa: null, assemblea: { punto: 4, esito: 'approvata' } } })).toBe(
            'portale.segnalazioni.esito_punto {"esito":"portale.assemblee.esiti.approvata","punto":4}',
        );
        expect(testoDellAssemblea({ passi: { presa_in_carico: null, chiusa: null, assemblea: { punto: 4, esito: null } } })).toBe('portale.segnalazioni.in_assemblea {"punto":4}');
        expect(testoDellAssemblea({ passi: undefined })).toBeNull();
        expect(numeriDellaSegnalazione({ foto: 2, commenti: 1 })).toEqual(['portale.segnalazioni.commenti#1', 'portale.segnalazioni.foto#2']);
        expect(numeriDellaSegnalazione({ foto: 0, commenti: 0 })).toEqual(['portale.elenco.nessun_commento']);
    });
});

describe('le richieste', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
    });

    test('«Manda la segnalazione»: con le foto un modulo con i file; senza, niente chiave «allegati»', () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const onSuccess = vi.fn();
        const foto = new File(['x'], 'portone.jpg', { type: 'image/jpeg' });
        const dati = { titolo: 'Il portone', descrizione: 'Non chiude', dove: 'ingresso' as const, urgente: false, pubblica: true };

        mandaLaSegnalazione('/user/segnalazioni?condominio=6', { ...dati, allegati: [foto] }, { onSuccess });
        expect(post).toHaveBeenLastCalledWith('/user/segnalazioni?condominio=6', { ...dati, allegati: [foto] }, expect.objectContaining({
            preserveScroll: true, forceFormData: true, onSuccess,
        }));

        mandaLaSegnalazione('/user/segnalazioni?condominio=6', { ...dati, allegati: [] });
        expect(post.mock.lastCall?.[1]).toEqual(dati);
        expect(post.mock.lastCall?.[2]).toEqual(expect.objectContaining({ preserveScroll: true, forceFormData: false }));
    });

    test('un commento: il testo senza spazi ai lati, e la pagina rimanda solo la segnalazione', () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const onFinish = vi.fn();
        mandaIlCommento('/user/segnalazioni/990933/commenti', '  Confermo.  ', { onFinish });
        expect(post).toHaveBeenCalledWith('/user/segnalazioni/990933/commenti', { corpo: 'Confermo.' }, expect.objectContaining({
            preserveScroll: true, only: ['segnalazione', 'flash'], onFinish,
        }));
    });

    test('«Elimina» un tuo commento', () => {
        const elimina = vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
        eliminaIlCommento('/user/commenti/991004');
        expect(elimina).toHaveBeenCalledWith('/user/commenti/991004', expect.objectContaining({ preserveScroll: true, only: ['segnalazione', 'flash'] }));
    });

    test('«Modifica» un tuo commento: il testo nuovo senza spazi ai lati, con la richiesta del commento di oggi', () => {
        const modifica = vi.spyOn(router, 'patch').mockImplementation(() => undefined as never);
        const onSuccess = vi.fn();
        modificaIlCommento('/user/commenti/991004', '  Il box è libero dalle 8.  ', { onSuccess });
        expect(modifica).toHaveBeenCalledWith('/user/commenti/991004', { corpo: 'Il box è libero dalle 8.' }, expect.objectContaining({
            preserveScroll: true, only: ['segnalazione', 'flash'], onSuccess,
        }));
    });

    test('«Elimina» un tuo file', () => {
        const elimina = vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
        eliminaIlFile('/user/allegati/991212');
        expect(elimina).toHaveBeenCalledWith('/user/allegati/991212', expect.objectContaining({ preserveScroll: true, only: ['segnalazione', 'flash'] }));
    });

    test('«Aggiungi una foto»: i file come allegati, in un modulo', () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const foto = new File(['x'], 'macchia.jpg', { type: 'image/jpeg' });
        aggiungiLeFoto('/user/segnalazioni/990935/allegati', [foto]);
        expect(post).toHaveBeenCalledWith('/user/segnalazioni/990935/allegati', { allegati: [foto] }, expect.objectContaining({
            preserveScroll: true, forceFormData: true, only: ['segnalazione', 'flash'],
        }));
    });
});
