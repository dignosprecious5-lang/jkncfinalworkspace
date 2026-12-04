const http = require("node:http"),
  fs = require("node:fs"),
  path = require("node:path");

const root = path.resolve(__dirname, "..");
const port = Number(process.env.PORT || 8083);

const mimeTypes = {
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".json": "application/json",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".ico": "image/x-icon",
};

http
  .createServer((req, res) => {
    let pathname;
    try {
      pathname = decodeURIComponent(
        new URL(req.url, "http://localhost").pathname,
      );
    } catch {
      res.writeHead(400).end();
      return;
    }

    if (pathname === "/") {
      res.writeHead(302, { Location: "/project/index.html" }).end();
      return;
    }

    if (pathname === "/project" || pathname === "/regular") {
      res.writeHead(302, { Location: `${pathname}/index.html` }).end();
      return;
    }

    const file = path.resolve(
      root,
      "." + pathname + (pathname.endsWith("/") ? "index.html" : ""),
    );
    const ext = path.extname(file).toLowerCase();

    if (
      !file.startsWith(root + path.sep) ||
      !Object.prototype.hasOwnProperty.call(mimeTypes, ext)
    ) {
      res.writeHead(403).end();
      return;
    }

    fs.readFile(file, (error, body) => {
      if (error) {
        res.writeHead(404).end("Not found");
        return;
      }
      res.setHeader("Content-Type", mimeTypes[ext]);
      res.end(body);
    });
  })
  .listen(port, "127.0.0.1", () =>
    console.log(`ORDO Merged V4 Modular: http://127.0.0.1:${port}`),
  );
