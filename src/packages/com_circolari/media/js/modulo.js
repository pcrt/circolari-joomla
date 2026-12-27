/**
 * Circolari Online: il modulo per inserire o modificare una circolare dal sito.
 *
 *  - aggiunge e toglie le righe degli allegati nuovi;
 *  - avvisa subito se un file non e' di un tipo ammesso o pesa troppo;
 *  - ferma l'invio se i file, tutti insieme, superano cio' che il server accetta;
 *  - mostra le risposte del tipo di firma scelto.
 *
 * Sono tutte comodita': senza questo script il modulo si compila e si invia lo stesso, e i
 * controlli veri li fa il server al salvataggio.
 *
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const modulo = document.getElementById('adminForm');

  if (!modulo) {
    return;
  }

  // ── Righe degli allegati ────────────────────────────────────────────────────
  const zona = document.getElementById('com-circolari-allegati');

  if (zona) {
    const righe = zona.querySelector('[data-righe]');
    const aggiungi = zona.querySelector('[data-aggiungi]');
    const modello = zona.querySelector('template[data-modello]');

    if (righe && aggiungi && modello) {
      // Il numero della prossima riga: non si riusa mai, cosi' due righe non hanno lo stesso nome.
      let prossimo = parseInt(aggiungi.dataset.prossimo, 10) || 0;

      aggiungi.addEventListener('click', () => {
        const contenitore = document.createElement('div');

        // La riga nuova va in fondo: dopo la posizione piu' alta fra quelle gia' scritte.
        const posizioni = Array.from(righe.querySelectorAll('input[type="number"]'), (campo) => parseInt(campo.value, 10) || 0);
        const posizione = Math.max(0, ...posizioni) + 1;

        // Il modello lo scrive il server: qui si mettono solo due numeri al posto dei segnaposto.
        contenitore.innerHTML = modello.innerHTML
          .replace(/__N__/g, String(prossimo))
          .replace(/__P__/g, String(posizione))
          .trim();

        prossimo += 1;

        const riga = contenitore.firstElementChild;

        if (!riga) {
          return;
        }

        righe.appendChild(riga);

        const primoCampo = riga.querySelector('input[type="file"]');

        if (primoCampo) {
          primoCampo.focus();
        }
      });

      righe.addEventListener('click', (evento) => {
        const pulsante = evento.target.closest('[data-togli-riga]');

        if (!pulsante) {
          return;
        }

        const riga = pulsante.closest('fieldset');

        if (riga) {
          riga.remove();
          aggiungi.focus();
        }
      });
    }
  }

  // ── Tipo e peso dei file ────────────────────────────────────────────────────
  // I limiti li scrive il server nella sezione dei file: zero vuol dire «nessun limite noto».
  const zonaFile = modulo.querySelector('[data-peso-massimo]');
  const pesoMassimo = zonaFile ? parseInt(zonaFile.dataset.pesoMassimo, 10) || 0 : 0;
  const invioMassimo = zonaFile ? parseInt(zonaFile.dataset.invioMassimo, 10) || 0 : 0;
  const testoDi = (chiave) => (window.Joomla && window.Joomla.Text ? window.Joomla.Text._(chiave) : '');

  const avvisoPer = (campo) => {
    let avviso = campo.parentElement.querySelector('[data-avviso-file]');

    if (!avviso) {
      avviso = document.createElement('div');
      avviso.dataset.avvisoFile = '';
      avviso.className = 'invalid-feedback d-block';
      avviso.setAttribute('role', 'alert');
      campo.insertAdjacentElement('afterend', avviso);
    }

    return avviso;
  };

  modulo.addEventListener('change', (evento) => {
    const campo = evento.target;

    if (!(campo instanceof HTMLInputElement) || campo.type !== 'file' || !campo.dataset.estensioni) {
      return;
    }

    const avviso = avvisoPer(campo);
    const file = campo.files && campo.files[0];

    avviso.textContent = '';

    if (!file) {
      return;
    }

    const ammesse = campo.dataset.estensioni.split(',');
    const punto = file.name.lastIndexOf('.');
    const estensione = punto >= 0 ? file.name.slice(punto + 1).toLowerCase() : '';

    let testo = '';

    if (!ammesse.includes(estensione)) {
      testo = testoDi('COM_CIRCOLARI_MODULO_TIPO_NON_AMMESSO')
        .replace('%1$s', file.name)
        .replace('%2$s', ammesse.join(', '));
    } else if (pesoMassimo > 0 && file.size > pesoMassimo) {
      testo = testoDi('COM_CIRCOLARI_MODULO_FILE_TROPPO_GRANDE')
        .replace('%1$s', file.name)
        .replace('%2$s', zonaFile.dataset.pesoLeggibile || '');
    }

    if (testo === '') {
      return;
    }

    // Il file scelto si scarta: resterebbe nel modulo e verrebbe rifiutato al salvataggio.
    campo.value = '';
    // textContent, non innerHTML: il nome del file lo sceglie chi compila.
    avviso.textContent = testo;
  });

  // Un invio piu' pesante di quanto il server accetta arriva vuoto: il server scarta tutto,
  // testo compreso, senza dire perche'. Meglio fermarsi qui e dirlo.
  if (zonaFile && invioMassimo > 0) {
    modulo.addEventListener('submit', (evento) => {
      if (evento.submitter && evento.submitter.value === 'circolare.cancel') {
        return;
      }

      let avviso = zonaFile.querySelector('[data-avviso-invio]');
      let totale = 0;

      modulo.querySelectorAll('input[type="file"]').forEach((campo) => {
        if (campo.files && campo.files[0]) {
          totale += campo.files[0].size;
        }
      });

      // Un margine per il resto del modulo: titolo, testo, righe degli allegati.
      if (totale + 65536 <= invioMassimo) {
        if (avviso) {
          avviso.textContent = '';
        }

        return;
      }

      evento.preventDefault();

      // Il calendario di Joomla mette le date nel formato giusto una volta sola, al primo
      // invio. Questo invio si ferma qui: al prossimo deve poterlo rifare, altrimenti una
      // data riscritta a mano nel frattempo partirebbe cosi' com'e' stata scritta.
      window.setTimeout(() => {
        if (window.Joomla) {
          window.Joomla.calendarProcessed = false;
        }
      }, 0);

      if (!avviso) {
        avviso = document.createElement('div');
        avviso.dataset.avvisoInvio = '';
        avviso.className = 'invalid-feedback d-block';
        avviso.setAttribute('role', 'alert');
        avviso.tabIndex = -1;
        zonaFile.appendChild(avviso);
      }

      const megabyte = (totale / 1048576).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 1 });

      avviso.textContent = testoDi('COM_CIRCOLARI_MODULO_INVIO_TROPPO_GRANDE')
        .replace('%1$s', `${megabyte} MB`)
        .replace('%2$s', zonaFile.dataset.invioLeggibile || '');
      avviso.focus();
    });
  }

  // ── Risposte del tipo di firma ──────────────────────────────────────────────
  const sezione = modulo.querySelector('[data-pulsanti]');

  if (sezione) {
    const anteprima = sezione.querySelector('[data-anteprima]');
    const elenco = sezione.querySelector('[data-anteprima-elenco]');
    let perTipo = {};

    try {
      perTipo = JSON.parse(sezione.dataset.pulsanti) || {};
    } catch (errore) {
      perTipo = {};
    }

    const aggiorna = () => {
      const obbligatoria = modulo.querySelector('[name="jform[firma_obbligatoria]"]:checked');
      const tipo = modulo.querySelector('[name="jform[tipologia_firma_id]"]');
      const testi = obbligatoria && obbligatoria.value === '1' && tipo ? (perTipo[tipo.value] || []) : [];

      elenco.textContent = '';

      testi.forEach((testo) => {
        const etichetta = document.createElement('span');

        etichetta.className = 'badge text-bg-secondary';
        etichetta.textContent = testo;
        elenco.appendChild(etichetta);
      });

      anteprima.hidden = testi.length === 0;
    };

    if (anteprima && elenco) {
      modulo.addEventListener('change', aggiorna);
      aggiorna();
    }
  }
})();
