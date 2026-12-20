/**
 * @file
 * Rotate recent actions locally, independently of the page's Views pagers.
 */

(function (Drupal, once) {
  'use strict';

  const selector = '.block-views-blockactions-block-1 .view-actions .view-content';
  const timers = new WeakMap();

  Drupal.behaviors.autoRotateMiniMissions = {
    attach(context) {
      once('auto-rotate-mini-missions', selector, context).forEach((list) => {
        const rows = list.querySelectorAll(':scope > .views-row');
        if (rows.length < 2) {
          return;
        }

        let index = 0;
        rows.forEach((row, i) => { row.hidden = i !== index; });
        list.classList.add('is-rotating');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const timer = window.setInterval(() => {
          if (!list.isConnected) {
            window.clearInterval(timer);
            return;
          }
          if (document.hidden || reducedMotion.matches || list.matches(':hover, :focus-within')) {
            return;
          }
          rows[index].hidden = true;
          index = (index + 1) % rows.length;
          rows[index].hidden = false;
        }, 4000);
        timers.set(list, timer);
      });
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once.remove('auto-rotate-mini-missions', selector, context).forEach((list) => {
          window.clearInterval(timers.get(list));
          timers.delete(list);
        });
      }
    },
  };
})(Drupal, once);
