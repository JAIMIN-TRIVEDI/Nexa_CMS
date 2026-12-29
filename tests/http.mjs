// Run from the repository root with the dedicated test Compose project up.
import assert from "node:assert/strict";
import { execFileSync, spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import { readFileSync } from "node:fs";
import { createRequire, registerHooks } from "node:module";

// Load the actual frontend client, including its Zod response validation.
const origin = "http://127.0.0.1:18085";
process.env.NEXA_WORDPRESS_URL = origin;
const require = createRequire(new URL("../frontend/package.json", import.meta.url));
const ts = require("typescript");
const api = new URL("../frontend/src/lib/api/", import.meta.url).href;
const hooks = registerHooks({
  resolve(specifier, context, next) {
    if (context.parentURL === api + "pages.ts" && specifier === "./config") {
      return next("./config.ts", context);
    }
    return next(specifier, context);
  },
  load(url, context, next) {
    if (!url.startsWith(api) || !url.endsWith(".ts")) return next(url, context);
    const { outputText } = ts.transpileModule(readFileSync(new URL(url), "utf8"), {
      compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 },
    });
    return { format: "module", shortCircuit: true, source: outputText };
  },
});
const { getPageBySlug } = await import(api + "pages.ts");
hooks.deregister();

let passed = 0;
function check(label, actual, expected) {
  assert.deepEqual(actual, expected, label);
  console.log("PASS", label);
  passed++;
}
const runId = randomBytes(8).toString("hex");
const render = process.argv.includes("--render");
const slug = render ? "home" : "test-" + runId;
if (render) {
  const server = spawn(process.execPath, [
    "node_modules/next/dist/bin/next", "start", "--hostname", "127.0.0.1", "--port", "18086"
  ], { cwd: "frontend", windowsHide: true, stdio: "inherit" });
  server.unref();
  process.on("exit", () => server.kill());
  for (let i = 0; i < 60; i++) {
    if (server.exitCode !== null) throw Error("Next.js startup failed");
    if (await fetch("http://127.0.0.1:18086/favicon.ico").catch(() => false)) break;
    await new Promise(resolve => setTimeout(resolve, 250));
  }
}
async function home(label, visible) {
  if (!render) return;
  const res = await fetch("http://127.0.0.1:18086/");
  const html = await res.text();
  check("Next.js " + label, [html.includes(">Published only</h1>"), html.includes(">Secret<")], [visible, false]);
}
const users = ["author", "reviewer"].map(role => ({
  login: role + runId,
  password: randomBytes(32).toString("hex"),
}));
const page = Number(execFileSync("docker", [
  "compose", "-f", "tests/compose.yaml", "exec", "-T",
  "wordpress", "php", "/tests/http-fixture.php",
], { input: JSON.stringify({ slug, users }), encoding: "utf8" }));
check("fixture created", Number.isSafeInteger(page) && page > 0, true);

async function login({ login, password }) {
  const response = await fetch(origin + "/wp-login.php", {
    method: "POST",
    redirect: "manual",
    headers: { Cookie: "wordpress_test_cookie=WP%20Cookie%20check" },
    body: new URLSearchParams({ log: login, pwd: password, testcookie: "1" }),
  });
  check("WordPress login", response.status, 302);
  const cookies = response.headers.getSetCookie()
    .filter(cookie => cookie.startsWith("wordpress_") && !cookie.includes("=deleted;"))
    .map(cookie => cookie.split(";")[0]);
  const Cookie = cookies.filter(c => c.startsWith("wordpress_logged_in_")).join("; ");
  const nonce = await fetch(origin + "/wp-admin/admin-ajax.php?action=rest-nonce", {
    headers: { Cookie },
  });
  const token = await nonce.text();
  check("REST nonce received", /^[a-zA-Z0-9]{10}$/.test(token), true);
  return { rest: { Cookie, "X-WP-Nonce": token }, admin: { Cookie: [...new Set(cookies)].join("; ") } };
}

const [first, second] = await Promise.all(users.map(login));
const [author, reviewer] = [first.rest, second.rest];
async function adminScreen(path, headers, id, script) {
  const response = await fetch(origin + "/wp-admin/" + path, { headers, redirect: "manual" });
  check(id + " HTTP", response.status, 200);
  const html = await response.text();
  check(id + " markup and script", html.includes('id="' + id + '"') && html.includes(script), true);
}
await adminScreen("edit.php?post_type=page&page=nexa-page-builder&page_id=" + page, first.admin,
  "nexa-page-builder-app", "page-builder.js");
await adminScreen("admin.php?page=nexa-workflow", second.admin, "nexa-workflow", "workflow.js");
async function request(path, headers = {}, body, method = body ? "POST" : "GET") {
  const result = await fetch(origin + "/?rest_route=/nexa/v1/" + path, {
    method,
    redirect: "error",
    headers: { ...headers, "Content-Type": "application/json" },
    body: JSON.stringify(body),
  });
  return { status: result.status, data: await result.json(), cache: result.headers.get("cache-control") };
}
const base = "pages/" + page + "/";
const draft = base + "draft";
const sections = [
  { type: "hero", id: "hello", visible: true, order: 0, data: { heading: "Published only" } },
  { type: "story", id: "hidden", visible: false, order: 1, data: { heading: "Secret", body: "Hidden" } },
  { type: "services", id: "services", visible: true, order: 2, data: { items: [
    { title: "Compact", description: "Text" },
    { title: "Expanded", description: "Text", subtitle: "More", capabilities: ["One", "Two"] },
  ] } },
  { type: "intro", id: "intro", visible: true, order: 3, data: { heading: "Intro", body: "Welcome" } },
  { type: "story", id: "story", visible: true, order: 4, data: { heading: "Story", body: "Our history" } },
  { type: "values", id: "values", visible: true, order: 5, data: { items: [
    { title: "Value", description: "Description" },
  ] } },
  { type: "cta", id: "cta", visible: true, order: 6, data: {
    heading: "Contact", description: "Talk to us", buttonLabel: "Contact", buttonUrl: "/contact",
  } },
  { type: "contact_details", id: "contact", visible: true, order: 7, data: {
    email: "fixture@example.test", location: "Office", phone: "12345",
  } },
];
const input = { expectedDraftVersion: 0, expectedWorkflowVersion: 1, sections };
check("anonymous write denied", [401,403].includes((await request(draft, {}, input, "PUT")).status), true);
check("missing nonce denied", [401,403].includes((await request(draft, { Cookie: author.Cookie }, input, "PUT")).status), true);
check("invalid nonce denied", (await request(draft, { ...author, "X-WP-Nonce": "bad" }, input, "PUT")).status, 403);

const saves = await Promise.all([author, reviewer].map(auth => request(draft, auth, input, "PUT")));
check("simultaneous draft writes", saves.map(s => s.status).sort(), [200,409]);
const saved = saves.find(s => s.status === 200).data.page;
check("one draft version", saved.draftVersion, 1);
check("draft private", await getPageBySlug(slug), null);
const submit = await request(base + "submit", author, {
  expectedDraftVersion: saved.draftVersion,
  expectedWorkflowVersion: saved.workflowVersion,
});
check("submit", submit.status, 200);
const { revisionId, contentHash } = submit.data;
const revision = "workflow/revisions/" + revisionId + "/";
const action = (name, auth, previous) => request(revision + name, auth, {
  contentHash, expectedWorkflowVersion: previous.data.workflowVersion,
});
const claim = await action("claim", reviewer, submit);
check("claim", claim.status, 200);
const approvals = await Promise.all([1, 2].map(() => action("approve", reviewer, claim)));
check("simultaneous approvals", approvals.map(a => a.status).sort(), [200, 409]);
const approve = approvals.find(a => a.status === 200);
check("approve", approve.status, 200);
check("approval private", await getPageBySlug(slug), null);
await home("approval private", false);
const publishes = await Promise.all([author, reviewer].map(auth => action("publish", auth, approve)));
check("simultaneous publications", publishes.map(s => s.status).sort(), [200,409]);
check("public frontend schema, visibility and service formats", await getPageBySlug(slug), {
  id: page, slug, title: "HTTP integration fixture", schemaVersion: 1,
  sections: sections.filter(s => s.visible),
});
check("publication cache policy", (await request("pages/" + slug)).cache?.includes("no-store"), true);
const history = await request(base + "workflow-history", author);
check("history authorized", history.status, 200);
check("single publication event", history.data.events.filter(e => e.action === "publish").length, 1);
await home("published", true);
const withdrawal = await request(base + "withdraw", author, {
  revisionId, contentHash, reason: "Fixture withdrawal",
  expectedWorkflowVersion: publishes.find(p => p.status === 200).data.workflowVersion,
});
check("withdraw", withdrawal.status, 200);
check("withdrawal immediately reflected by frontend", await getPageBySlug(slug), null);
await home("withdrawn", false);
const restoration = await request(base + "restore", reviewer, {
  revisionId, contentHash, reason: "Fixture restoration", expectedWorkflowVersion: withdrawal.data.workflowVersion,
});
check("restore", restoration.status, 200);
check("restoration immediately reflected by frontend", (await getPageBySlug(slug))?.id, page);
await home("restored", true);
console.log(passed, "HTTP/Next.js client checks passed");
