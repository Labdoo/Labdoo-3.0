/**
 * @file
 * Filters the school directory in place without requesting new results.
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.schoolCountries = {
    attach(context) {
      once('school-countries', '.school-countries', context).forEach((root) => {
        const tools = root.querySelector('.school-countries__tools');
        const input = tools.querySelector('input');
        const total = tools.querySelector('.school-countries__total');
        const empty = tools.querySelector('.school-countries__empty');
        const normalize = (text) => text.trim().toLocaleLowerCase(document.documentElement.lang)
          .normalize('NFD').replace(/\p{M}/gu, '');
        const countries = Array.from(root.querySelectorAll('[data-country]'), (item) => ({
          item,
          name: normalize(item.querySelector('.school-countries__name').textContent),
        }));
        const filter = () => {
          const term = normalize(input.value);
          let count = 0;
          countries.forEach(({ item, name }) => {
            item.hidden = !name.includes(term);
            if (!item.hidden) {
              count += 1;
            }
          });
          total.querySelector('bdi').textContent = count;
          total.hidden = !count;
          empty.hidden = Boolean(count);
        };
        input.addEventListener('input', filter);
        tools.hidden = false;
        filter();
      });
    },
  };
})(Drupal, once);
