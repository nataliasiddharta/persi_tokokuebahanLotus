// Server sederhana tanpa dependensi: menyajikan frontend dan menyimpan data ke file JSON.
const http = require("http");
const fs = require("fs");
const path = require("path");

const PORT = process.env.PORT || 3000;
const FRONTEND = path.join(__dirname, "..", "frontend");
const DB = path.join(__dirname, "..", "database");
const COLLECTIONS = ["products", "stockLog", "expenses", "returns", "salesLog"];
const MIME = { ".html": "text/html; charset=utf-8", ".css": "text/css; charset=utf-8", ".js": "text/javascript; charset=utf-8", ".json": "application/json", ".png": "image/png", ".svg": "image/svg+xml", ".ico": "image/x-icon" };

const read = n => JSON.parse(fs.readFileSync(path.join(DB, n + ".json"), "utf8"));
const write = (n, v) => fs.writeFileSync(path.join(DB, n + ".json"), JSON.stringify(v, null, 2) + "\n");

// Menghasilkan deklarasi data yang dipakai app.js
function dataScript() {
  const j = v => JSON.stringify(v, null, 2);
  const s = read("state");
  return `const products = ${j(read("products"))};
let stockLog = ${j(read("stockLog"))};
let expenses = ${j(read("expenses"))};
let nextExpenseId = ${s.nextExpenseId};
let returns = ${j(read("returns"))};
let salesLog = ${j(read("salesLog"))};
let salesToday = ${s.salesToday}, txToday = ${s.txToday}, nextTrx = ${s.nextTrx}, recentActs = ${j(s.recentActs)};
`;
}

http.createServer((req, res) => {
  const url = req.url.split("?")[0];
  if (req.method === "GET" && url === "/api/data.js") {
    res.writeHead(200, { "Content-Type": MIME[".js"], "Cache-Control": "no-store" });
    return res.end(dataScript());
  }
  if (req.method === "POST" && url === "/api/save") {
    let body = "";
    req.on("data", c => { body += c; if (body.length > 5e6) req.destroy(); });
    req.on("end", () => {
      try {
        const d = JSON.parse(body);
        COLLECTIONS.forEach(n => Array.isArray(d[n]) && write(n, d[n]));
        if (d.state && typeof d.state === "object") write("state", d.state);
        res.writeHead(200, { "Content-Type": "application/json" });
        res.end('{"ok":true}');
      } catch {
        res.writeHead(400); res.end('{"ok":false}');
      }
    });
    return;
  }
  const file = path.normalize(path.join(FRONTEND, url === "/" ? "index.html" : url));
  if (!file.startsWith(FRONTEND) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
    res.writeHead(404); return res.end("Not found");
  }
  res.writeHead(200, { "Content-Type": MIME[path.extname(file)] || "application/octet-stream" });
  fs.createReadStream(file).pipe(res);
}).listen(PORT, () => console.log(`Lotus berjalan di http://localhost:${PORT}`));
