const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");

const root = path.resolve(__dirname, "..");
const css = fs.readFileSync(path.join(root, "assets/css/style.css"), "utf8");
const page = fs.readFileSync(path.join(root, "detail.php"), "utf8");

assert.match(css, /@media\s*\(max-width:\s*760px\)[\s\S]*?grid-template-areas:\s*"poster title"\s*"facts facts"\s*"actions actions"/);
assert.match(css, /\.detail-page \.detail-info\s*\{\s*display:\s*contents\s*\}/);
assert.match(css, /\.detail-page \.detail-facts\s*\{[\s\S]*?grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/);
assert.match(css, /\.detail-page \.detail-fact-cast\s*\{\s*grid-column:\s*1\/-1\s*\}/);
assert.match(css, /@media\s*\(max-width:\s*380px\)[\s\S]*?grid-template-columns:\s*92px minmax\(0,1fr\)/);
assert.match(page, /assets\/css\/style\.css\?v=0\.1\.83/);
assert.match(page, /assets\/js\/app\.js\?v=0\.1\.83/);
console.log("Mobile detail layout regression checks passed.");
