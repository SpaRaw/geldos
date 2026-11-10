// Beispiel: Vorlage + Daten → fertige E-Mail (HTML) bzw. PDF.
//   npm i mustache@4.2.0 playwright
//   node rendern.mjs email email/beispiele/ausgleich.json ausgleich.html
//   node rendern.mjs pdf   pdf/beispiele/kontouebersicht.json kontouebersicht.pdf
import fs from 'node:fs';
import Mustache from 'mustache';

const [art, datenDatei, ziel] = process.argv.slice(2);
const vorlage = fs.readFileSync(art === 'pdf' ? 'pdf/geldos-dokument.html' : 'email/geldos-email.html', 'utf8');
const daten = JSON.parse(fs.readFileSync(datenDatei, 'utf8'));
const html = Mustache.render(vorlage, daten);

if (art !== 'pdf') {
  fs.writeFileSync(ziel, html); // als HTML-Teil der E-Mail versenden, dazu eine Text-Fassung
} else {
  const { chromium } = await import('playwright');
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.setContent(html, { waitUntil: 'networkidle' }); // wartet auf die Schrift
  await page.pdf({ path: ziel, preferCSSPageSize: true, printBackground: true });
  await browser.close();
}
console.log('fertig:', ziel);
