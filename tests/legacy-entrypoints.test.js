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
assert(adminMovies.includes("../detail.php?id="), "admin movie preview must use the current detail page");
assert(!adminMovies.includes("../xq.html?id="), "admin movie preview must not point to the legacy detail page");
assert(!detailPage.includes("detail-layout.css"), "current detail page must not load the retired sidebar layout");
for (const name of ["bindRecentTrack", "clearResults", "loadDetailRecommendations"]) {
  assert(!app.includes(name), name + " must not remain in the current frontend bundle");
}
assert(!app.includes("detail-sidebar") && !app.includes("detail-related-list"), "legacy detail sidebar/recommendation code must not remain");
console.log("Legacy entrypoint and dead-code regression tests passed.");
