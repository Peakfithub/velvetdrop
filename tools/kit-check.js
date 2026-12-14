// Health check: which bundle packs can be filled from the current catalog. Run: node tools/kit-check.js products.json
const fs = require('fs');
const html = fs.readFileSync(__dirname + '/../index.html', 'utf8');
const a = html.indexOf('// ---------- Bundles'), b = html.indexOf("const side=$('#side')");
const products = JSON.parse(fs.readFileSync(process.argv[2] || 'products.json', 'utf8'));
const code = html.slice(a, b) + '\nmodule.exports={kits,KITS,PICK,pool,products};';
const m = {exports: {}};
new Function('module', 'products', 'cart', code)(m, products, {});
const {kits, KITS, PICK} = m.exports;
const made = kits();
const pickers = Object.keys(PICK).map(k => `${k}=${products.filter(p => p.stock !== 0 && PICK[k](p)).length}`);
console.log(`Bundle check: ${made.length} of ${KITS.length} bundles can be filled from ${products.length} products`);
console.log('Pickers: ' + pickers.join(' '));
const missing = KITS.filter(([t]) => !made.find(k => k.t === t)).map(([t, , , keys]) => `${t} [${keys.join(', ')}]`);
if (missing.length) console.log('Unfilled: ' + missing.join(' | '));
made.slice(0, 61).forEach(k => console.log(`  ${k.t}: ${k.items.map(p => p.name).join(' + ')}`));
