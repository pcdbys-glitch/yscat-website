const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");

const root = path.resolve(__dirname, "..");
const css = fs.readFileSync(path.join(root, "assets/css/style.css"), "utf8");
const page = fs.readFileSync(path.join(root, "detail.php"), "utf8");

assert.match(css, /Mobile detail: keep metadata single-line and actions beside each other/);
assert.match(css, /\.detail-page \.detail-fact strong\s*\{[^}]*white-space:\s*nowrap;[^}]*overflow:\s*hidden;[^}]*text-overflow:\s*ellipsis/s);
assert.match(css, /\.detail-page \.detail-fact\s*\{[^}]*white-space:\s*nowrap;[^}]*overflow:\s*hidden/s);
assert.match(css, /\.detail-page \.detail-actions\s*\{[^}]*flex-wrap:\s*nowrap/s);
assert.match(css, /\.detail-page \.detail-actions>a\s*\{[^}]*flex:\s*1 1 0;[^}]*min-width:\s*0/s);
assert.match(page, /assets\/css\/style\.css\?v=0\.1\.88/);
assert.match(page, /assets\/js\/app\.js\?v=0\.1\.90/);
console.log("Mobile detail single-line metadata regression checks passed.");

const detailPhp = fs.readFileSync(path.join(root, "detail.php"), "utf8");
const appJs = fs.readFileSync(path.join(root, "assets/js/app.js"), "utf8");
assert.match(detailPhp, /related_cache/);
assert.match(detailPhp, /foreach \(\$relatedItems as \$related\)/);
assert.match(detailPhp, /id="detail-related-items"/);
assert.doesNotMatch(appJs, /route=related/);
assert.doesNotMatch(appJs, /loadRelated/);
console.log("Server-rendered recommendations regression checks passed.");
