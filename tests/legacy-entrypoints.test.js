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
assert(adminMovies.includes("../detail.php?id="), "admin movie preview must use the direct PHP detail URL");
assert(!detailPage.includes("detail-layout.css"), "current detail page must not load the retired sidebar layout");
assert(detailPage.includes("$canonical = 'https://yscat.cc/detail.php'"), "detail canonical must use the direct PHP URL");
assert(detailPage.includes("$id = $_GET['id'] ?? ''"), "detail page must read the ID from the query string");
assert(detailPage.includes("data-detail-id="), "detail page must expose its ID to the frontend");
assert(detailPage.includes('<base href="/"'), "nested detail URLs must resolve shared assets from the site root");
assert(detailPage.includes("/detail.php?id=<?= rawurlencode($relatedId) ?>"), "related cards must use direct PHP detail URLs");
assert(app.includes("`/detail.php?id=${encodeURIComponent(item.id)}`"), "frontend detail links must use direct PHP URLs");
assert(app.includes('root.dataset.detailId || getQueryParam("id")'), "detail JS must read IDs from clean paths");
assert(!read(".htaccess").includes("detail/([1-9][0-9]{0,15})"), "Apache rewrite for clean detail URLs must be removed");
assert(read("sitemap.php").includes("https://yscat.cc/detail.php?id="), "sitemap must publish direct PHP detail URLs");
for (const name of ["bindRecentTrack", "clearResults", "loadDetailRecommendations"]) {
  assert(!app.includes(name), name + " must not remain in the current frontend bundle");
}
assert(!app.includes("detail-sidebar") && !app.includes("detail-related-list"), "legacy detail sidebar/recommendation code must not remain");
console.log("Legacy entrypoint and dead-code regression tests passed.");
