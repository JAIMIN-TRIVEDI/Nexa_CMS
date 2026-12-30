// Run from the repository root after building frontend. All CMS traffic stays local.
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { once } from "node:events";
import { createServer } from "node:http";
import { setTimeout as delay } from "node:timers/promises";

const origin = "http://127.0.0.1:18087";
const marker = "internal-only-fixture";
const hero = { type: "hero", order: 0, id: "h", visible: true, data: { heading: "Public heading" } };
const cta = {
  type: "cta", order: 1, id: "cta", visible: true,
  data: { heading: "Next", description: "Description", buttonLabel: "Go", buttonUrl: "/about" },
};
const page = { id: 8, title: "Public", schemaVersion: 1, sections: [hero, cta] };
const message = {
  name: "Reporter", email: "fixture@example.test", subject: "other",
  message: "Unicode \u2603\nSecond line",
};
let publication = page;
let contactStatus = 201;
const contacts = [];
const cms = createServer(async (req, res) => {
  const route = new URL(req.url, origin).searchParams.get("rest_route");
  res.setHeader("Content-Type", "application/json");
  if (route === "/nexa/v1/contact") {
    let body = "";
    req.setEncoding("utf8");
    for await (const chunk of req) body += chunk;
    contacts.push(JSON.parse(body));
    res.statusCode = contactStatus;
    if (contactStatus === 307) res.setHeader("Location", "/other");
    res.end(JSON.stringify({ success: true, submissionId: marker, message: marker }));
  } else if (route?.startsWith("/nexa/v1/pages/") && publication) {
    res.end(JSON.stringify({ success: true, page: { slug: route.split("/").pop(), ...publication } }));
  } else {
    res.writeHead(404).end(JSON.stringify({ message: marker }));
  }
});
cms.listen(0, "127.0.0.1");
await once(cms, "listening");
const next = spawn(process.execPath, [
  "node_modules/next/dist/bin/next", "start", "--hostname", "127.0.0.1", "--port", "18087"
], {
  cwd: "frontend", windowsHide: true, stdio: "ignore",
  env: { ...process.env, NEXA_WORDPRESS_URL: "http://127.0.0.1:" + cms.address().port },
});
let passed = 0;
function check(name, actual, expected) {
  assert.deepEqual(actual, expected, name);
  ++passed;
}
async function post(body, type = "application/json") {
  return fetch(origin + "/api/contact", {
    method: "POST", headers: { "Content-Type": type }, body, duplex: "half",
  });
}
try {
  for (let i = 0; i < 80; i++) {
    if (next.exitCode !== null) throw Error("Next.js startup failed");
    if (await fetch(origin + "/favicon.ico").catch(() => false)) break;
    await delay(250);
  }
  for (const path of ["/", "/about", "/contact", "/services"]) {
    const r = await fetch(origin + path);
    check(path + " published content", [r.status, (await r.text()).includes("Public heading")], [200, true]);
    check(path + " security headers", [
      r.headers.get("x-content-type-options"), r.headers.get("referrer-policy"),
      r.headers.get("content-security-policy")?.includes("frame-ancestors 'none'"),
      r.headers.has("x-powered-by"), r.headers.get("cache-control")?.includes("no-store"),
    ], ["nosniff", "strict-origin-when-cross-origin", true, false, true]);
  }
  publication = { ...page, sections: [{ ...hero, data: { heading: "<b>render as text</b>" } }] };
  const escaped = await (await fetch(origin)).text();
  check("escaped plain text", escaped.includes("&lt;b&gt;render as text&lt;/b&gt;"), true);
  publication = { ...page, sections: [hero, { ...cta, data: { ...cta.data, buttonUrl: "https://example.test/hello" } }] };
  check("HTTPS destination", (await (await fetch(origin)).text()).includes("https://example.test/hello"), true);
  for (const [label, response] of [
    ["withdrawn", null],
    ["wrong slug", { ...page, slug: "other" }],
    ["unsupported schema", { ...page, schemaVersion: 2 }],
    ["private metadata", { ...page, workflow: marker }],
    ["hidden", { ...page, sections: [{ ...hero, visible: false }, hero] }],
    ...["//example.test", "/\\invalid", "file:///example", "https://user@example.test", "/bad%0a"].map(
      buttonUrl => [buttonUrl, { ...page, sections: [hero, { ...cta, data: { ...cta.data, buttonUrl } }] }]
    ),
  ]) {
    publication = response;
    const html = await (await fetch(origin)).text();
    check(label + " rejected", [html.includes("Public heading"), html.includes(marker)], [false, false]);
  }
  check("contact GET denied", (await fetch(origin + "/api/contact")).status, 405);
  check("contact type", (await post("{}", "text/plain")).status, 415);
  check("bad JSON", (await post("{")).status, 400);
  check("invalid UTF-8", (await post(new Uint8Array([255]))).status, 400);
  check("declared size", (await post("x".repeat(32769))).status, 413);
  async function* chunks() {
    yield Buffer.alloc(16384);
    yield Buffer.alloc(16385);
  }
  check("streamed size", (await post(chunks())).status, 413);
  for (const patch of [{ extra: 1 }, { message: {} }, { name: "x\u0000y" }, { message: "x".repeat(3001) }]) {
    check("bad contact field", (await post(JSON.stringify({ ...message, ...patch }))).status, 400);
  }
  check("invalid bodies stayed local", contacts, []);
  for (const [status, expected] of [[201, 201], [400, 400], [500, 502], [307, 502]]) {
    contactStatus = status;
    const response = await post(JSON.stringify(message), "application/json; charset=utf-8");
    check("contact response " + status, [
      response.status, (await response.text()).includes(marker), response.headers.get("cache-control")?.includes("no-store"),
    ], [expected, false, true]);
  }
  check("valid Unicode forwarded", contacts[0], message);
  console.log(passed, "frontend security checks passed");
} finally {
  next.kill();
  cms.close();
  cms.closeAllConnections();
}
