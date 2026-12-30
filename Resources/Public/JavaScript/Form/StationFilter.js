/*
 * Filtert die Gruppen und Ortsfeuerwehren im Feld „Eingesetzte Einheiten“.
 * Ohne import/define, damit TYPO3 11 (RequireJS) und TYPO3 12+ (ES-Module) dieselbe Datei laden.
 */
(function () {
  'use strict';

  const fold = (text) => text.toLowerCase()
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  // „Zörbig“ auch über „zorbig“ finden
  const plain = (text) => text.toLowerCase().replace(/ß/g, 'ss').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const searchable = (text) => fold(text) + '\n' + plain(text);

  class StationFilter {
    constructor(element) {
      this.element = element;
      this.input = document.createElement('input');
      this.input.type = 'search';
      this.input.className = 'form-control';
      this.input.autocomplete = 'off';
      this.input.placeholder = element.dataset.label;
      this.input.setAttribute('aria-label', element.dataset.label);
      this.status = document.createElement('div');
      this.status.setAttribute('role', 'status');
      element.replaceChildren(this.input, this.status);

      this.input.addEventListener('input', () => this.apply());
      this.input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
          event.preventDefault();
        } else if (event.key === 'Escape' && this.input.value !== '') {
          event.preventDefault();
          event.stopPropagation();
          this.input.value = '';
          this.apply();
        }
      });
      // Suchfeld nicht als Änderung am Datensatz melden
      this.input.addEventListener('change', (event) => event.stopPropagation());
    }

    collect() {
      const field = this.element.closest('.formengine-field-item');
      return Array.from(field.querySelectorAll('.panel')).map((panel) => ({
        panel: panel,
        body: panel.querySelector('.panel-collapse'),
        trigger: panel.querySelector('[data-bs-toggle="collapse"]'),
        head: panel.querySelector('thead'),
        text: searchable((panel.querySelector('.panel-heading') || panel).textContent),
        rows: Array.from(panel.querySelectorAll('tbody tr')).map((row) => ({
          row: row,
          text: searchable(row.textContent),
        })),
      }));
    }

    setOpen(group, open) {
      if (group.body) {
        group.body.classList.toggle('show', open);
      }
      if (group.trigger) {
        group.trigger.classList.toggle('collapsed', !open);
        group.trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
    }

    apply() {
      this.groups = this.groups || this.collect();
      const words = this.input.value.trim().split(/\s+/).filter(Boolean).map((word) => fold(word));
      const active = words.length > 0;

      if (active && !this.wasOpen) {
        this.wasOpen = this.groups.map((group) => !!group.body && group.body.classList.contains('show'));
      }

      let hits = 0;
      this.groups.forEach((group, index) => {
        const matches = (text) => words.every((word) => text.includes(word));
        const groupHit = matches(group.text);
        let rowHits = 0;
        group.rows.forEach((item) => {
          // Wörter dürfen sich auf Stadt und Ortsfeuerwehr verteilen
          const hit = !active || groupHit || matches(group.text + '\n' + item.text);
          item.row.hidden = !hit;
          rowHits += hit ? 1 : 0;
        });
        const visible = !active || groupHit || rowHits > 0;
        group.panel.hidden = !visible;
        hits += visible ? 1 : 0;
        // „Alle auswählen“ würde auch ausgeblendete Ortsfeuerwehren ankreuzen
        if (group.head) {
          group.head.hidden = active;
        }
        if (active) {
          this.setOpen(group, visible);
        } else if (this.wasOpen) {
          this.setOpen(group, this.wasOpen[index] || group.panel.querySelector('tbody input:checked') !== null);
        }
      });

      if (!active) {
        this.wasOpen = null;
      }
      this.status.textContent = active && hits === 0 ? this.element.dataset.empty : '';
    }
  }

  const start = () => document.querySelectorAll('.rescue-reports-station-filter:empty')
    .forEach((element) => new StationFilter(element));
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
