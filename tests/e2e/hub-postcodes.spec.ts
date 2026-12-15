import { test, expect, goto } from './helpers';

test('German branches use ascending postcodes including leading zeroes @responsive', async ({ page }, info) => {
  await goto(page, '/en/content/labdooorg-deutschland', info);
  const links = page.locator('main .branches a');
  const codes = (await links.allTextContents()).flatMap(text => text.match(/\b\d{5}\b/) || []);
  expect(codes.length).toBeGreaterThan(50);
  expect(codes[0]).toMatch(/^0/);
  expect(codes).toEqual([...codes].sort());
});
