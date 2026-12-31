const fs = require("fs");
const assert = require("assert");

const read = (path) => fs.readFileSync(path, "utf8");
const indexAlias = read("index.html");
const detailAlias = read("xq.html");
const adminMovies = read("admin/movies.php");
const detailPage = read("detail.php");
const app = read("assets/js/app.js");

assert(indexAlias.includes('location.replace("index.php" + location.search + location.hash)'), "index.html must preserve query/hash when redirecting to index.php");
assert(detailAlias.includes('location.replace("detail.php" + location.search + location.hash)'), "xq.html must preserve query/hash when redirecting to detail.php");
assert(adminMovies.includes("../detail/") && adminMovies.includes(".html"), "admin movie preview must use the clean detail URL");
assert(!adminMovies.includes("../xq.html?id="), "admin movie preview must not point to the legacy detail page");
assert(!detailPage.includes("detail-layout.css"), "current detail page must not load the retired sidebar layout");
assert(detailPage.includes("$canonical = 'https://yscat.cc/detail/'"), "detail canonical must use the clean detail URL");
assert(detailPage.includes("data-detail-id="), "detail page must expose its ID for path-based JS routing");
assert(detailPage.includes("parse_url((string)(\$_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)"), "detail page must recover the ID from the original clean request path");
assert(detailPage.includes("preg_match('#^/detail/([1-9][0-9]{0,15})[.]html$#D'"), "detail page must validate clean-path IDs as a fallback");
assert(detailPage.includes('<base href="/"'), "nested detail URLs must resolve shared assets from the site root");
assert(detailPage.includes("/detail/<?= $escape($relatedId) ?>.html"), "related cards must use clean detail URLs");
assert(app.includes("`/detail/${encodeURIComponent(item.id)}.html`"), "frontend detail links must use clean URLs");
assert(app.includes('root.dataset.detailId || getQueryParam("id")'), "detail JS must read IDs from clean paths");
assert(read(".htaccess").includes("detail/([1-9][0-9]{0,15})"), "Apache must rewrite clean detail paths to detail.php");
assert(read("admin/update.php").includes("$path === 'VERSION' || $path === '.htaccess'"), "online updater must deploy the root rewrite configuration");
assert(read("sitemap.php").includes("https://yscat.cc/detail/"), "sitemap must publish clean detail URLs");
for (const name of ["bindRecentTrack", "clearResults", "loadDetailRecommendations"]) {
  assert(!app.includes(name), name + " must not remain in the current frontend bundle");
}
assert(!app.includes("detail-sidebar") && !app.includes("detail-related-list"), "legacy detail sidebar/recommendation code must not remain");
console.log("Legacy entrypoint and dead-code regression tests passed.");
